<?php

namespace Modules\Assistant\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Modules\Agenda\Models\Evenement;
use Modules\Assistant\Contracts\MoteurDonalde;
use Modules\Assistant\Contracts\SyntheseVocale;
use Modules\Assistant\Models\Conversation;
use Modules\Assistant\Models\Message;
use Modules\Assistant\Services\Consignes;
use Modules\Assistant\Services\Donald;
use Modules\Assistant\Services\PiecesJointes;
use Modules\Assistant\Services\SuiviReponse;
use Modules\Assistant\Support\ListeDiscussions;
use Modules\Assistant\Support\Phrases;
use Modules\Assistant\Support\Presentation;
use Modules\Assistant\Support\TypeFichier;
use Modules\Core\Http\Middleware\EnTetesSecurite;
use Modules\Core\Models\AuditLog;
use Modules\Courriels\Models\Courriel;
use Modules\Taches\Models\Tache;
use Modules\Travaux\Contracts\MoteurAgent;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class AssistantController extends Controller
{
    /** Au-delà, une page web se télécharge sans aperçu. */
    private const PAGE_MAX = 15_000_000;

    public function index(Request $request, MoteurDonalde $moteur, SyntheseVocale $synthese, SuiviReponse $suivi): View
    {
        $conversation = $request->query('conversation')
            ? Conversation::query()->visiblesPar($request->user())->find($request->query('conversation'))
            : null;
        $dernier = $conversation?->messages->last();

        $heure = now()->hour;
        $salutation = match (true) {
            $heure < 12 => 'Bonjour Constant, que faisons-nous ce matin ?',
            $heure < 18 => 'Bon après-midi Constant, que faisons-nous aujourd’hui ?',
            default => 'Bonsoir Constant, faisons le point sur votre journée.',
        };

        $suggestions = [];
        try {
            $nbTaches = Tache::query()->whereNull('terminee_at')->where('echeance_at', '<=', today()->endOfDay())->count();
            if ($nbTaches > 0) {
                $suggestions[] = "Point sur mes {$nbTaches} tâche(s) du jour";
            }
            $nbRdv = Evenement::query()->whereBetween('debut_at', [today()->startOfDay(), today()->endOfDay()])->count();
            if ($nbRdv > 0) {
                $suggestions[] = "Voir mes {$nbRdv} rendez-vous d’aujourd’hui";
            }
            $nbMails = Courriel::query()->where('recu_le', '>=', today()->subDays(2))->count();
            if ($nbMails > 0) {
                $suggestions[] = "Résumer mes {$nbMails} courriel(s) récents";
            }
        } catch (Throwable) {
        }

        if ($suggestions === []) {
            $suggestions = ['Qu’avons-nous de prévu aujourd’hui ?'];
        }

        return view('assistant::pages.discussion', [
            'conversation' => $conversation,
            'messages' => $conversation?->messages->map(Presentation::message(...))->values() ?? collect(),
            // Réponse encore en préparation (page rechargée ou rouverte entre-temps).
            'attente' => $dernier?->role === 'user' && $suivi->lire($dernier->id) !== null ? $dernier->id : null,
            'limites' => $this->limites(),
            'liste' => ListeDiscussions::pour($request->user(), $conversation?->id),
            'agentDisponible' => app(MoteurAgent::class)->estDisponible(),
            'moteurPret' => $moteur->estConfigure(),
            'voixClonee' => $synthese->estConfiguree(),
            'salutation' => $salutation,
            'suggestions' => $suggestions,
        ]);
    }

    public function envoyer(Request $request, Donald $donalde, PiecesJointes $piecesJointes, SuiviReponse $suivi): JsonResponse|RedirectResponse
    {
        $limites = $this->limites();
        $donnees = $request->validate([
            'message' => ['required_without:fichiers', 'nullable', 'string', 'max:4000'],
            'conversation' => ['nullable', 'integer', 'exists:conversations,id'],
            'fichiers' => ['nullable', 'array', 'max:'.$limites['nombre']],
            'fichiers.*' => ['file', 'max:'.$limites['fichier_ko'], $this->sansProgramme(...)],
            'suivi' => ['nullable', 'boolean'],
        ], [
            'fichiers.max' => 'Dix fichiers au plus par message.',
            'fichiers.*.max' => 'Un fichier dépasse la taille permise ('.TypeFichier::tailleAffichee($limites['fichier_ko'] * 1024).' au plus).',
            'fichiers.*.uploaded' => 'Un fichier n’est pas arrivé : il dépasse sans doute la taille permise ('.TypeFichier::tailleAffichee($limites['fichier_ko'] * 1024).' au plus).',
        ]);

        $conversation = isset($donnees['conversation'])
            ? Conversation::query()->visiblesPar($request->user())->findOrFail($donnees['conversation'])
            : null;
        $texte = trim((string) ($donnees['message'] ?? ''));
        $pieces = array_map($piecesJointes->ranger(...), array_values($request->file('fichiers', [])));
        $message = $donalde->recevoir($texte, $conversation, auteur: $request->user(), pieces: $pieces);

        // L'écran de discussion suit la réponse : elle se prépare après l'envoi, sans limite de temps du serveur web.
        if ($request->expectsJson() && $request->boolean('suivi')) {
            $suivi->demarrer($message->id);
            defer(fn () => $this->repondreEnFond($donalde, $suivi, $message, $request->user(), $texte))->always();

            return response()->json(['conversation' => $message->conversation_id, 'attente' => $message->id, 'message' => Presentation::message($message)], 202);
        }

        $reponse = $donalde->repondre($message, $request->expectsJson() ? null : Consignes::AFFICHAGE_RICHE, $request->user(), $texte);

        if (! $request->expectsJson()) {
            return redirect()->route('assistant.index', ['conversation' => $reponse->conversation_id]);
        }

        return response()->json([
            'conversation' => $reponse->conversation_id,
            'reponse' => $reponse->contenu,
            'actions' => $reponse->actions ?? [],
            'fichiers' => Presentation::message($reponse)['fichiers'],
        ]);
    }

    /**
     * Où en est la réponse à ce message : étape en cours, réponse arrivée, ou réponse interrompue.
     */
    public function suite(Request $request, Message $message, SuiviReponse $suivi): JsonResponse
    {
        $this->verifierAcces($request, $message);

        $etat = $suivi->lire($message->id);
        $reponse = $message->conversation->messages()->where('role', 'assistant')->where('id', '>', $message->id)->first();

        return response()->json(match (true) {
            $reponse !== null => ['fini' => true, 'message' => Presentation::message($reponse)],
            $etat !== null => ['fini' => false, 'etape' => $etat['etape'], 'secondes' => max(0, time() - $etat['debut']), 'fil' => $etat['fil']],
            default => ['fini' => true, 'message' => null],
        });
    }

    /**
     * Fichier envoyé ou reçu dans une discussion, servi au seul compte qui y a accès.
     */
    public function fichier(Request $request, Message $message, int $indice): Response|StreamedResponse
    {
        $this->verifierAcces($request, $message);

        $piece = $message->pieces[$indice] ?? null;
        $apercu = $request->boolean('apercu');
        $chemin = $apercu ? ($piece['lecture'] ?? $piece['chemin'] ?? '') : ($piece['chemin'] ?? '');
        abort_if($piece === null || ! Storage::disk('local')->exists($chemin), 404);

        $mime = isset($piece['lecture']) && $apercu ? 'image/jpeg' : $piece['mime'];
        $entetes = ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=86400'];

        if ($apercu && TypeFichier::estPage($piece['nom']) && Storage::disk('local')->size($chemin) <= self::PAGE_MAX) {
            // Page web : affichée à part, sans accès à la session, sans programme ni réseau (voir EnTetesSecurite).
            $request->attributes->set(EnTetesSecurite::PAGE_ISOLEE, true);
            $page = (string) Storage::disk('local')->get($chemin);

            return response($page, 200, ['Content-Type' => 'text/html'.(mb_check_encoding($page, 'UTF-8') ? '; charset=UTF-8' : '')] + $entetes);
        }

        // Seules les images courantes s'affichent dans la page ; tout le reste se télécharge.
        return $apercu && in_array($mime, Presentation::IMAGES, true)
            ? Storage::disk('local')->response($chemin, 'apercu', ['Content-Type' => $mime] + $entetes)
            : Storage::disk('local')->download($chemin, $piece['nom'], ['Content-Type' => in_array($mime, ['text/html', 'image/svg+xml', 'text/xml', 'application/xml'], true) ? 'application/octet-stream' : $mime] + $entetes);
    }

    public function renommer(Request $request, Conversation $conversation): RedirectResponse
    {
        $titre = $request->validate(['titre' => ['required', 'string', 'max:120']])['titre'];

        $ancien = $conversation->titre;
        $conversation->update(['titre' => trim($titre)]);
        AuditLog::noter('conversation.renommee', $conversation, ['avant' => $ancien, 'apres' => $conversation->titre]);

        $ouverte = $request->integer('ouverte') ?: null;

        return redirect()->route('assistant.index', $ouverte ? ['conversation' => $ouverte] : [])->with('succes', 'Discussion renommée.');
    }

    /**
     * Supprime une discussion, tous ses messages et leurs fichiers.
     */
    public function supprimer(Request $request, int $conversation, PiecesJointes $piecesJointes): RedirectResponse
    {
        $cible = Conversation::query()->find($conversation);
        if (! $cible) {
            return redirect()->route('assistant.index')->with('succes', 'Discussion déjà supprimée.');
        }

        AuditLog::noter('conversation.supprimee', $cible, ['titre' => $cible->titre, 'messages' => $cible->messages()->count()]);
        $messages = $cible->messages()->whereNotNull('pieces')->get();
        $cible->delete();
        $piecesJointes->effacer($messages);

        // Retour sur la discussion ouverte, sauf si c'est celle qui vient d'être supprimée.
        $ouverte = $request->integer('ouverte') ?: null;
        $parametres = $ouverte && $ouverte !== $cible->id ? ['conversation' => $ouverte] : [];

        return redirect()->route('assistant.index', $parametres)->with('succes', 'Discussion supprimée.');
    }

    public function voix(Request $request, SyntheseVocale $synthese): Response
    {
        $texte = $request->validate(['texte' => ['required', 'string', 'max:2500']])['texte'];

        if (! $synthese->estConfiguree()) {
            return response()->noContent();
        }

        try {
            return response($synthese->synthetiser($texte), 200, ['Content-Type' => 'audio/mpeg', 'Cache-Control' => 'private, max-age=86400']);
        } catch (Throwable $exception) {
            Log::warning('Donalde : synthèse vocale indisponible', ['message' => $exception->getMessage()]);

            return response()->noContent();
        }
    }

    private function repondreEnFond(Donald $donalde, SuiviReponse $suivi, Message $message, User $auteur, string $ordre): void
    {
        ignore_user_abort(true);
        set_time_limit(0);
        // Un fichier lourd est encodé puis transmis : la limite habituelle de 128 Mo n'y suffit pas.
        $memoire = ini_parse_quantity((string) ini_get('memory_limit'));
        if ($memoire > 0 && $memoire < 512 * 1048576) {
            @ini_set('memory_limit', '512M');
        }
        // Un arrêt brutal (mémoire, serveur) ne laisse pas la page attendre pour rien.
        register_shutdown_function(fn () => $suivi->terminer());

        try {
            $donalde->repondre($message, Consignes::AFFICHAGE_RICHE, $auteur, $ordre);
        } catch (Throwable $exception) {
            // Discussion supprimée entre-temps : il n'y a plus personne à prévenir.
            if (! $message->conversation()->exists()) {
                return;
            }
            report($exception);
            $message->conversation->ajouter('assistant', Phrases::MOTEUR_INJOIGNABLE);
        } finally {
            $suivi->terminer();
        }
    }

    private function verifierAcces(Request $request, Message $message): void
    {
        abort_unless(Conversation::query()->visiblesPar($request->user())->whereKey($message->conversation_id)->exists(), 404);
    }

    private function sansProgramme(string $attribut, mixed $fichier, Closure $refuser): void
    {
        if ($fichier instanceof UploadedFile && TypeFichier::estRefuse($fichier->getClientOriginalName())) {
            $refuser('« '.TypeFichier::nomSur($fichier->getClientOriginalName()).' » est un programme : ce type de fichier n’est pas accepté.');
        }
    }

    /**
     * Limites réelles d'envoi : celles de l'application, ramenées à ce que le serveur accepte.
     *
     * @return array{nombre: int, fichier_ko: int, total_ko: int}
     */
    private function limites(): array
    {
        $serveur = fn (string $cle): int => ini_parse_quantity((string) ini_get($cle)) ?: PHP_INT_MAX;

        return [
            'nombre' => (int) config('assistant.fichiers.nombre_max', 10),
            'fichier_ko' => (int) min(config('assistant.fichiers.taille_max_ko', 51200), $serveur('upload_max_filesize') / 1024),
            'total_ko' => (int) min(262144, $serveur('post_max_size') / 1024 * 0.98),
        ];
    }
}
