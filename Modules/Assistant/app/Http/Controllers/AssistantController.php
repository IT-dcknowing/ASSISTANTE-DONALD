<?php

namespace Modules\Assistant\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Modules\Assistant\Contracts\MoteurDonalde;
use Modules\Assistant\Contracts\SyntheseVocale;
use Modules\Assistant\Models\Conversation;
use Modules\Assistant\Services\Donald;
use Modules\Core\Models\AuditLog;
use Throwable;

class AssistantController extends Controller
{
    public function index(Request $request, MoteurDonalde $moteur, SyntheseVocale $synthese): View
    {
        $conversation = $request->query('conversation')
            ? Conversation::query()->find($request->query('conversation'))
            : null;

        return view('assistant::pages.discussion', [
            'conversation' => $conversation,
            'messages' => $conversation?->messages->map(fn ($m) => ['role' => $m->role, 'contenu' => $m->contenu, 'actions' => $m->actions ?? []])->values() ?? collect(),
            'conversations' => Conversation::query()->latest('updated_at')->limit(12)->get(),
            'moteurPret' => $moteur->estConfigure(),
            'voixClonee' => $synthese->estConfiguree(),
        ]);
    }

    public function envoyer(Request $request, Donald $donalde): JsonResponse|RedirectResponse
    {
        $donnees = $request->validate([
            'message' => ['required_without:fichiers', 'nullable', 'string', 'max:4000'],
            'conversation' => ['nullable', 'integer', 'exists:conversations,id'],
            'fichiers' => ['nullable', 'array', 'max:10'],
            'fichiers.*' => ['file', 'max:25600'],
        ]);

        $texte = trim((string) ($donnees['message'] ?? ''));
        $descriptions = [];
        foreach ($request->file('fichiers', []) as $fichier) {
            $chemin = $fichier->store('pieces-jointes', 'local');
            $nom = $fichier->getClientOriginalName();
            $mime = (string) $fichier->getMimeType();
            $tailleKo = max(1, (int) round($fichier->getSize() / 1024));
            $ext = strtolower((string) $fichier->getClientOriginalExtension());
            $extrait = '';
            if (in_array($ext, ['txt', 'csv', 'json', 'md', 'log', 'xml'], true) && $fichier->getSize() <= 200_000) {
                $extrait = "\nContenu de « {$nom} » :\n".mb_substr((string) file_get_contents($fichier->getRealPath()), 0, 8000);
            }
            $descriptions[] = "- {$nom} ({$mime}, {$tailleKo} Ko, enregistré dans {$chemin}){$extrait}";
        }

        if ($descriptions !== []) {
            $bloc = "Pièces jointes envoyées :\n".implode("\n", $descriptions);
            $texte = $texte !== '' ? "{$texte}\n\n{$bloc}" : $bloc;
        }

        $conversation = isset($donnees['conversation']) ? Conversation::query()->find($donnees['conversation']) : null;
        $reponse = $donalde->demander($texte, $conversation);

        if (! $request->expectsJson()) {
            return redirect()->route('assistant.index', ['conversation' => $reponse->conversation_id]);
        }

        return response()->json([
            'conversation' => $reponse->conversation_id,
            'reponse' => $reponse->contenu,
            'actions' => $reponse->actions ?? [],
        ]);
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
     * Supprime une discussion et tous ses messages.
     */
    public function supprimer(Request $request, Conversation $conversation): RedirectResponse
    {
        AuditLog::noter('conversation.supprimee', $conversation, ['titre' => $conversation->titre, 'messages' => $conversation->messages()->count()]);
        $conversation->delete();

        // Retour sur la discussion ouverte, sauf si c'est celle qui vient d'être supprimée.
        $ouverte = $request->integer('ouverte') ?: null;
        $parametres = $ouverte && $ouverte !== $conversation->id ? ['conversation' => $ouverte] : [];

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
            Log::warning('Donald : synthèse vocale indisponible', ['message' => $exception->getMessage()]);

            return response()->noContent();
        }
    }
}
