<?php

namespace Modules\Assistant\Services;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\BadRequestException;
use Anthropic\Core\Exceptions\RateLimitException;
use Illuminate\Support\Facades\Log;
use Modules\Assistant\Contracts\MoteurDonalde;
use Modules\Assistant\Models\Conversation;
use Modules\Assistant\Models\Message;
use Modules\Assistant\Support\Phrases;
use Modules\Assistant\Support\Reponse;
use Modules\Core\Models\Mesure;

/**
 * Moteur Claude (API Messages + outils), boucle d'outils gérée ici : Claude
 * choisit l'outil, Laravel l'exécute et lui renvoie le résultat.
 */
class MoteurClaude implements MoteurDonalde
{
    /** Garde-fou : nombre maximal d'allers-retours d'outils par message. */
    private const TOURS_MAX = 20;

    /** Réponses de panne : inutiles, voire trompeuses, dans l'historique. */
    private const PANNES = [Phrases::MOTEUR_INJOIGNABLE, Phrases::MOTEUR_NON_BRANCHE, Phrases::SATUREE, Phrases::SANS_REPONSE];

    /**
     * @param  array{cle_api: ?string, modele: string, effort: string, max_tokens: int, historique: int}  $config
     */
    public function __construct(
        private array $config,
        private ExecuteurOutils $executeur,
        private Consignes $consignes,
        private PiecesJointes $pieces,
        private ?Client $client = null,
    ) {}

    public function estConfigure(): bool
    {
        return filled($this->config['cle_api']);
    }

    public function repondre(Conversation $conversation, string $message, ?string $consigne = null): Reponse
    {
        try {
            return $this->dialoguer($conversation, $message, $consigne, avecPieces: true);
        } catch (BadRequestException $exception) {
            // Un PDF protégé ou abîmé ferait échouer toute la discussion : repartir sans les fichiers.
            Log::warning('Donalde : requête refusée, nouvel essai sans les fichiers joints', ['message' => $exception->getMessage()]);

            return $this->dialoguer($conversation, $message, $consigne, avecPieces: false);
        }
    }

    /**
     * @throws BadRequestException quand l'API refuse dès le départ une demande contenant des fichiers
     */
    private function dialoguer(Conversation $conversation, string $message, ?string $consigne, bool $avecPieces): Reponse
    {
        $client = $this->client ?? new Client(apiKey: $this->config['cle_api']);
        ['messages' => $messages, 'pieces' => $pieces] = $this->messages($conversation, $message, $avecPieces);

        $systeme = [
            ['type' => 'text', 'text' => $this->consignes->systeme(), 'cacheControl' => ['type' => 'ephemeral']],
            ['type' => 'text', 'text' => trim($this->consignes->contexte().($consigne ? "\n\nConsigne pour cette réponse : {$consigne}" : ''))],
        ];

        // Un texte ponctuel (mot d'introduction d'un rituel) se rédige sans agir.
        $outils = $conversation->exists ? $this->executeur->definitions() : [];

        $actions = [];
        $entree = 0;
        $sortie = 0;

        try {
            for ($tour = 1; $tour <= self::TOURS_MAX; $tour++) {
                $debut = microtime(true);
                $parametres = $outils === [] ? [] : ['tools' => $outils];
                if ($outils !== [] && $tour === self::TOURS_MAX) {
                    // Dernier tour : conclure avec ce qui est connu plutôt que s'arrêter net.
                    $parametres['toolChoice'] = ['type' => 'none'];
                }

                $reponse = $client->beta->messages->create(
                    ...$parametres,
                    maxTokens: $this->config['max_tokens'],
                    messages: $messages,
                    model: $this->config['modele'],
                    system: $systeme,
                    outputConfig: ['effort' => $this->config['effort']],
                    betas: ['server-side-fallback-2026-07-01'],
                    fallbacks: 'default',
                );

                Mesure::noter('moteur', 'Réponse de Claude', $debut);
                $entree += $reponse->usage->inputTokens ?? 0;
                $sortie += $reponse->usage->outputTokens ?? 0;

                if ($reponse->stopReason === 'refusal') {
                    return new Reponse(Phrases::REFUS, $actions, $entree, $sortie);
                }

                if ($reponse->stopReason !== 'tool_use') {
                    return new Reponse($this->conclusion($reponse->content, $reponse->stopReason, $actions), $actions, $entree, $sortie);
                }

                $resultats = [];
                foreach ($reponse->content as $bloc) {
                    if ($bloc->type !== 'tool_use') {
                        continue;
                    }
                    $execution = $this->executeur->executer($bloc->name, (array) $bloc->input);
                    $actions[] = ExecuteurOutils::trace($bloc->name, $execution);
                    $resultats[] = [
                        'type' => 'tool_result',
                        'toolUseID' => $bloc->id,
                        'content' => (string) json_encode($execution['resultat'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR),
                        'isError' => $execution['erreur'],
                    ];
                }

                $messages[] = ['role' => 'assistant', 'content' => $reponse->content];
                $messages[] = ['role' => 'user', 'content' => $resultats];
            }
        } catch (RateLimitException) {
            Mesure::noter('moteur', 'Réponse de Claude (saturé)', $debut ?? microtime(true), false);

            return new Reponse(Phrases::SATUREE, $actions);
        } catch (APIStatusException|APIConnectionException $exception) {
            // Seulement si aucun outil n'a encore agi : rien ne doit être fait deux fois.
            if ($exception instanceof BadRequestException && $pieces && $actions === []) {
                throw $exception;
            }

            Mesure::noter('moteur', 'Réponse de Claude (erreur)', $debut ?? microtime(true), false);
            Log::error('Donalde : erreur de l\'API Claude', ['message' => $exception->getMessage()]);

            return new Reponse(Phrases::MOTEUR_INJOIGNABLE, $actions);
        }

        return new Reponse(Phrases::ACTIONS_MULTIPLES, $actions, $entree, $sortie);
    }

    /**
     * Derniers échanges, le message en cours compris et une seule fois (les blocs
     * d'outils ne sont pas rejoués ; leur bilan accompagne le message suivant).
     *
     * @return array{messages: list<array{role: string, content: string|list<array<string, mixed>>}>, pieces: bool}
     */
    private function messages(Conversation $conversation, string $message, bool $avecPieces): array
    {
        $enregistres = $conversation->exists
            ? $conversation->messages()->reorder()->latest('id')->limit($this->config['historique'])->get()->reverse()->values()
            : collect();
        $blocs = $avecPieces ? $this->pieces->blocs($enregistres) : [];

        $historique = [];
        $journal = null;
        foreach ($enregistres as $enregistre) {
            /** @var Message $enregistre */
            if ($enregistre->role === 'assistant') {
                $journal = $this->journal($enregistre);
                if (trim($enregistre->contenu) !== '' && ! in_array($enregistre->contenu, self::PANNES, true)) {
                    $historique[] = ['role' => 'assistant', 'content' => $enregistre->contenu];
                }

                continue;
            }

            $contenu = $blocs[$enregistre->id] ?? [];
            if (! $avecPieces && $enregistre->pieces) {
                $contenu[] = ['type' => 'text', 'text' => '[Fichiers joints illisibles (protégés, abîmés ou trop longs) : '.collect($enregistre->pieces)->pluck('nom')->join(', ').'. Dis-le à l’utilisateur.]'];
            }
            if ($journal !== null) {
                $contenu[] = ['type' => 'text', 'text' => $journal];
                $journal = null;
            }
            $contenu[] = ['type' => 'text', 'text' => trim($enregistre->contenu) !== '' ? $enregistre->contenu : '(message vide)'];
            $historique[] = ['role' => 'user', 'content' => $contenu];
        }

        $dernier = $enregistres->last();
        if ($dernier === null || $dernier->role !== 'user' || $dernier->contenu !== $message) {
            $historique[] = ['role' => 'user', 'content' => [['type' => 'text', 'text' => $message]]];
        }

        // L'API commence par un message utilisateur ; un rituel, lui, est ouvert par Donalde.
        if ($historique[0]['role'] !== 'user') {
            array_unshift($historique, ['role' => 'user', 'content' => '[Discussion ouverte par l’application]']);
        }

        // Point de cache sur le message en cours : les tours d'outils ne repaient pas l'historique.
        $fin = array_key_last($historique);
        $bloc = array_key_last($historique[$fin]['content']);
        $historique[$fin]['content'][$bloc]['cacheControl'] = ['type' => 'ephemeral'];

        return ['messages' => $historique, 'pieces' => $avecPieces && $enregistres->contains(fn (Message $m): bool => (bool) $m->pieces)];
    }

    /**
     * Ce que les outils ont réellement fait lors de la réponse précédente.
     */
    private function journal(Message $message): ?string
    {
        $lignes = collect($message->actions ?? [])
            ->filter(fn (array $action): bool => filled($action['resume'] ?? null))
            ->map(fn (array $action): string => '- '.$action['outil'].(($action['reference'] ?? null) ? " (envoi_id {$action['reference']})" : '').' : '.($action['ok'] ?? true ? '' : '[non fait] ').$action['resume']);

        return $lignes->isEmpty() ? null : "[Journal des outils de ta réponse précédente, fourni par l’application :\n".$lignes->join("\n").']';
    }

    /**
     * @param  array<int, object>  $contenu
     * @param  list<array<string, mixed>>  $actions
     */
    private function conclusion(array $contenu, ?string $motif, array $actions): string
    {
        $texte = $this->texte($contenu);

        if ($motif === 'max_tokens' || $motif === 'model_context_window_exceeded') {
            return trim($texte."\n\n[Réponse coupée car trop longue : dites « continue » pour la suite.]");
        }
        if ($texte !== '') {
            return $texte;
        }

        return collect($actions)->contains('ok', true) ? Phrases::NOTE : Phrases::SANS_REPONSE;
    }

    /**
     * @param  array<int, object>  $contenu
     */
    private function texte(array $contenu): string
    {
        $morceaux = [];
        foreach ($contenu as $bloc) {
            if ($bloc->type === 'text') {
                $morceaux[] = $bloc->text;
            }
        }

        return trim(implode("\n\n", $morceaux));
    }
}
