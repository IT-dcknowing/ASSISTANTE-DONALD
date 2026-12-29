<?php

namespace Modules\Assistant\Services;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\BadRequestException;
use Anthropic\Core\Exceptions\ContentTooLargeException;
use Anthropic\Core\Exceptions\NotFoundException;
use Anthropic\Core\Exceptions\RateLimitException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Modules\Assistant\Contracts\MoteurDonalde;
use Modules\Assistant\Models\Conversation;
use Modules\Assistant\Models\Message;
use Modules\Assistant\Support\Phrases;
use Modules\Assistant\Support\Reponse;
use Modules\Assistant\Support\TypeFichier;
use Modules\Core\Models\Mesure;
use Modules\Core\Support\ContexteOutils;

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
        private ?EspaceAnalyse $espace = null,
        private ?SuiviReponse $suivi = null,
        private ?ContexteOutils $contexte = null,
    ) {}

    public function estConfigure(): bool
    {
        return filled($this->config['cle_api']);
    }

    public function repondre(Conversation $conversation, string $message, ?string $consigne = null): Reponse
    {
        $espace = $this->espace?->actifPour($conversation) ?? false;
        $derniere = null;

        // Une demande refusée d'emblée (PDF protégé ou trop long, espace d'analyse expiré) repart avec moins de choses.
        foreach ($this->essais($espace) as $essai) {
            try {
                return $this->dialoguer($conversation, $message, $consigne, $essai);
            } catch (BadRequestException|NotFoundException|ContentTooLargeException $exception) {
                Log::warning('Donalde : requête refusée, nouvel essai allégé', ['essai' => $essai, 'message' => $exception->getMessage()]);
                $derniere = $exception;
            }
        }

        Log::error('Donalde : erreur de l\'API Claude', ['message' => $derniere?->getMessage()]);

        return new Reponse(Phrases::MOTEUR_INJOIGNABLE);
    }

    /**
     * @return list<array{visibles: bool, espace: bool, neuf: bool}>
     */
    private function essais(bool $espace): array
    {
        return $espace
            ? [
                ['visibles' => true, 'espace' => true, 'neuf' => false],
                ['visibles' => true, 'espace' => true, 'neuf' => true],
                ['visibles' => false, 'espace' => true, 'neuf' => true],
                ['visibles' => false, 'espace' => false, 'neuf' => false],
            ]
            : [
                ['visibles' => true, 'espace' => false, 'neuf' => false],
                ['visibles' => false, 'espace' => false, 'neuf' => false],
            ];
    }

    /**
     * @param  array{visibles: bool, espace: bool, neuf: bool}  $essai
     *
     * @throws BadRequestException|NotFoundException|ContentTooLargeException quand l'API refuse avant toute action
     */
    private function dialoguer(Conversation $conversation, string $message, ?string $consigne, array $essai): Reponse
    {
        $client = $this->client ?? new Client(apiKey: $this->config['cle_api']);
        $enregistres = $this->enregistres($conversation);
        $avecFichiers = $enregistres->contains(fn (Message $m): bool => (bool) $m->pieces);

        if ($avecFichiers) {
            $this->suivi?->etape('Donalde ouvre vos fichiers');
        }
        $atelier = null;
        if ($essai['espace']) {
            $this->espace->deposer($client, $enregistres, $essai['neuf']);
            $atelier = $this->espace->atelier($client, $enregistres, $essai['neuf']);
        }

        $messages = $this->messages($enregistres, $message, $essai, $atelier);
        $systeme = [
            ['type' => 'text', 'text' => $this->consignes->systeme($essai['espace']), 'cacheControl' => ['type' => 'ephemeral']],
            ['type' => 'text', 'text' => trim($this->consignes->contexte().($consigne ? "\n\nConsigne pour cette réponse : {$consigne}" : ''))],
        ];

        // Un texte ponctuel (mot d'introduction d'un rituel) se rédige sans agir.
        $outils = $conversation->exists ? $this->executeur->definitions() : [];
        $conteneur = $essai['neuf'] ? null : $conversation->conteneur;
        if ($essai['espace']) {
            $outils[] = $this->espace->outil();
        }

        $actions = [];
        $produits = [];
        $entree = 0;
        $sortie = 0;
        $finir = function (string $texte) use ($client, &$actions, &$produits, &$entree, &$sortie): Reponse {
            $fichiers = [];
            if ($produits !== []) {
                $this->suivi?->etape('Donalde vous remet les fichiers');
                ['pieces' => $fichiers, 'manquants' => $manquants] = $this->espace->rapatrier($client, $produits);
                $texte .= $manquants > 0 ? "\n\n[{$manquants} fichier(s) préparé(s) n’ont pas pu être récupérés : redemandez-les-moi.]" : '';
            }

            return new Reponse(trim($texte), $actions, $entree, $sortie, $fichiers);
        };

        try {
            for ($tour = 1; $tour <= self::TOURS_MAX; $tour++) {
                $debut = microtime(true);
                $parametres = $outils === [] ? [] : ['tools' => $outils];
                if ($outils !== [] && $tour === self::TOURS_MAX) {
                    // Dernier tour : conclure avec ce qui est connu plutôt que s'arrêter net.
                    $parametres['toolChoice'] = ['type' => 'none'];
                }
                if ($essai['espace']) {
                    $parametres['container'] = $this->espace->conteneur($conteneur);
                }

                $this->suivi?->etape($avecFichiers && $tour === 1 ? 'Donalde étudie vos fichiers' : 'Donalde réfléchit');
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
                $produits = [...$produits, ...EspaceAnalyse::produits($reponse->content)];

                if ($essai['espace'] && ($reponse->container ?? null) !== null && $reponse->container->id !== $conteneur) {
                    $conteneur = $reponse->container->id;
                    Conversation::query()->whereKey($conversation->id)->toBase()->update(['conteneur' => $conteneur]);
                    $conversation->setAttribute('conteneur', $conteneur)->syncOriginalAttribute('conteneur');
                }

                if ($reponse->stopReason === 'refusal') {
                    return $finir(Phrases::REFUS);
                }

                $messages[] = ['role' => 'assistant', 'content' => $reponse->content];
                if ($reponse->stopReason === 'pause_turn') {
                    // Long travail dans l'espace d'analyse : l'API reprend où elle s'est arrêtée.
                    continue;
                }

                if ($reponse->stopReason !== 'tool_use') {
                    return $finir($this->conclusion($reponse->content, $reponse->stopReason, $actions, $produits !== []));
                }

                $resultats = [];
                foreach ($reponse->content as $bloc) {
                    if ($bloc->type !== 'tool_use') {
                        continue;
                    }
                    $this->suivi?->etape('Donalde utilise l’application ('.str_replace('_', ' ', $bloc->name).')');
                    $execution = $avecFichiers && ! $this->suppressionDemandee($bloc->name)
                        ? ['resultat' => ['ok' => false, 'erreur' => 'Suppression non faite : des fichiers sont joints à la discussion et l’utilisateur n’a pas lui-même demandé de supprimer. Montre l’élément exact et demande « Je supprime ? ».'], 'erreur' => true]
                        : $this->executeur->executer($bloc->name, (array) $bloc->input);
                    $actions[] = ExecuteurOutils::trace($bloc->name, $execution);
                    $resultats[] = [
                        'type' => 'tool_result',
                        'toolUseID' => $bloc->id,
                        'content' => (string) json_encode($execution['resultat'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR),
                        'isError' => $execution['erreur'],
                    ];
                }

                $messages[] = ['role' => 'user', 'content' => $resultats];
            }
        } catch (RateLimitException) {
            Mesure::noter('moteur', 'Réponse de Claude (saturé)', $debut ?? microtime(true), false);

            return $finir(Phrases::SATUREE);
        } catch (APIStatusException|APIConnectionException $exception) {
            // Seulement si aucun outil n'a encore agi : rien ne doit être fait deux fois.
            if (($exception instanceof BadRequestException || $exception instanceof NotFoundException || $exception instanceof ContentTooLargeException)
                && ($avecFichiers || $essai['espace']) && $essai !== ['visibles' => false, 'espace' => false, 'neuf' => false] && $actions === []) {
                throw $exception;
            }

            Mesure::noter('moteur', 'Réponse de Claude (erreur)', $debut ?? microtime(true), false);
            Log::error('Donalde : erreur de l\'API Claude', ['message' => $exception->getMessage()]);

            return $finir(Phrases::MOTEUR_INJOIGNABLE);
        }

        return $finir(Phrases::ACTIONS_MULTIPLES);
    }

    /**
     * Quand des fichiers sont joints, une suppression doit être écrite par
     * l'utilisateur lui-même : une consigne cachée dans un fichier n'efface rien.
     */
    private function suppressionDemandee(string $outil): bool
    {
        return ! str_starts_with($outil, 'supprimer_') || $this->contexte === null || $this->contexte->auteurDemandeSuppression();
    }

    /**
     * @return Collection<int, Message>
     */
    private function enregistres(Conversation $conversation): Collection
    {
        return $conversation->exists
            ? $conversation->messages()->reorder()->latest('id')->limit($this->config['historique'])->get()->reverse()->values()
            : collect();
    }

    /**
     * Derniers échanges, le message en cours compris et une seule fois (les blocs
     * d'outils ne sont pas rejoués ; leur bilan accompagne le message suivant).
     *
     * @param  Collection<int, Message>  $enregistres
     * @param  array{visibles: bool, espace: bool, neuf: bool}  $essai
     * @param  ?string  $atelier  Atelier de mise en page déposé dans l'espace d'analyse
     * @return list<array{role: string, content: string|list<array<string, mixed>>}>
     */
    private function messages(Collection $enregistres, string $message, array $essai, ?string $atelier = null): array
    {
        $blocs = $this->pieces->blocs($enregistres, $essai['visibles'], $essai['espace']);

        $historique = [];
        $journal = null;
        $remis = [];
        foreach ($enregistres as $enregistre) {
            /** @var Message $enregistre */
            if ($enregistre->role === 'assistant') {
                $journal = $this->journal($enregistre);
                $remis = $enregistre->pieces ?? [];
                if (trim($enregistre->contenu) !== '' && ! in_array($enregistre->contenu, self::PANNES, true)) {
                    $historique[] = ['role' => 'assistant', 'content' => $enregistre->contenu];
                }

                continue;
            }

            $contenu = $blocs[$enregistre->id] ?? [];
            if ($remis !== []) {
                $contenu = [...$contenu, ...$this->fichiersRemis($remis, $essai['espace'])];
                $remis = [];
            }
            if ($journal !== null) {
                $contenu[] = ['type' => 'text', 'text' => $journal];
                $journal = null;
            }
            $contenu[] = ['type' => 'text', 'text' => trim($enregistre->contenu) !== '' ? $enregistre->contenu : ($enregistre->pieces ? '(Fichiers envoyés sans autre texte : dis ce qu’ils contiennent d’important et ce que tu proposes d’en faire.)' : '(message vide)')];
            $historique[] = ['role' => 'user', 'content' => $contenu];
        }

        $dernier = $enregistres->last();
        if ($dernier === null || $dernier->role !== 'user' || $dernier->contenu !== $message && trim($message) !== '') {
            $historique[] = ['role' => 'user', 'content' => [['type' => 'text', 'text' => $message]]];
        }

        // L'API commence par un message utilisateur ; un rituel, lui, est ouvert par Donalde.
        if ($historique[0]['role'] !== 'user') {
            array_unshift($historique, ['role' => 'user', 'content' => '[Discussion ouverte par l’application]']);
        }

        $fin = array_key_last($historique);
        if ($atelier !== null) {
            array_unshift($historique[$fin]['content'], ['type' => 'container_upload', 'fileID' => $atelier]);
        }

        // Point de cache sur le message en cours : les tours d'outils ne repaient pas l'historique.
        $bloc = array_key_last($historique[$fin]['content']);
        $historique[$fin]['content'][$bloc]['cacheControl'] = ['type' => 'ephemeral'];

        return $historique;
    }

    /**
     * Rappel des fichiers que Donalde a remis avec sa réponse précédente, pour pouvoir les reprendre.
     *
     * @param  list<array<string, mixed>>  $pieces
     * @return list<array<string, mixed>>
     */
    private function fichiersRemis(array $pieces, bool $espace): array
    {
        $noms = collect($pieces)->map(fn (array $p): string => "« {$p['nom']} » (".TypeFichier::tailleAffichee($p['taille'] ?? 0).')')->join(', ');
        $depots = $espace ? collect($pieces)->whereNotNull('distant')->map(fn (array $p): array => ['type' => 'container_upload', 'fileID' => $p['distant']])->values()->all() : [];

        return [...$depots, ['type' => 'text', 'text' => "[Fichiers que tu as remis avec ta réponse précédente : {$noms}.".($depots !== [] ? ' Ils sont dans ton espace d’analyse si l’utilisateur demande de les modifier.' : '').']']];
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
    private function conclusion(array $contenu, ?string $motif, array $actions, bool $fichiers): string
    {
        $texte = $this->texte($contenu);

        if ($motif === 'max_tokens' || $motif === 'model_context_window_exceeded') {
            return trim($texte."\n\n[Réponse coupée car trop longue : dites « continue » pour la suite.]");
        }
        if ($texte !== '') {
            return $texte;
        }

        if ($fichiers) {
            return 'Voici vos fichiers.';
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
