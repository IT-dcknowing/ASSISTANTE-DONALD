<?php

namespace Modules\Assistant\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Assistant\Models\Conversation;
use Modules\Assistant\Models\GroupeDiscussions;
use Modules\Assistant\Support\ListeDiscussions;
use Modules\Core\Models\AuditLog;

/**
 * Groupes de discussions (à gauche de l'écran). Chaque réponse JSON renvoie la
 * liste à jour : la discussion ouverte et le message en cours ne bougent pas.
 */
class GroupesController extends Controller
{
    public function liste(Request $request): JsonResponse
    {
        return response()->json(['html' => $this->rendre($request)]);
    }

    public function creer(Request $request): JsonResponse|RedirectResponse
    {
        $donnees = $request->validate([
            'nom' => ['required', 'string', 'max:60'],
            'conversation' => ['nullable', 'integer'],
        ], ['nom.required' => 'Donnez un nom au groupe.', 'nom.max' => 'Soixante caractères au plus pour le nom du groupe.']);

        $groupe = GroupeDiscussions::nomme($request->user()->id, $donnees['nom']);
        if ($groupe->wasRecentlyCreated) {
            AuditLog::noter('groupe.cree', $groupe, ['nom' => $groupe->nom]);
        }

        if (isset($donnees['conversation'])) {
            $this->deplacer($request, (int) $donnees['conversation'], $groupe->id);
        }

        return $this->repondre($request, "Groupe « {$groupe->nom} » prêt.");
    }

    public function renommer(Request $request, int $groupe): JsonResponse|RedirectResponse
    {
        $cible = $this->trouver($request, $groupe);
        $nom = $request->validate([
            'nom' => ['required', 'string', 'max:60', Rule::unique('groupes_discussions', 'nom')->where('user_id', $request->user()->id)->ignore($cible->id)],
        ], ['nom.required' => 'Donnez un nom au groupe.', 'nom.max' => 'Soixante caractères au plus pour le nom du groupe.', 'nom.unique' => 'Un groupe porte déjà ce nom.'])['nom'];

        $avant = $cible->nom;
        $cible->update(['nom' => trim($nom)]);
        AuditLog::noter('groupe.renomme', $cible, ['avant' => $avant, 'apres' => $cible->nom]);

        return $this->repondre($request, 'Groupe renommé.');
    }

    /**
     * Le groupe disparaît, ses discussions restent.
     */
    public function supprimer(Request $request, int $groupe): JsonResponse|RedirectResponse
    {
        $cible = $this->trouver($request, $groupe);
        AuditLog::noter('groupe.supprime', $cible, ['nom' => $cible->nom, 'discussions' => $cible->conversations()->count()]);
        // Sans toucher à updated_at : l'ordre des récentes ne change pas.
        Conversation::query()->where('groupe_id', $cible->id)->toBase()->update(['groupe_id' => null]);
        $cible->delete();

        return $this->repondre($request, 'Groupe supprimé, ses discussions sont dans les récentes.');
    }

    public function ranger(Request $request, int $conversation): JsonResponse|RedirectResponse
    {
        $groupe = $request->validate(['groupe' => ['present', 'nullable', 'integer']])['groupe'];
        $cible = $groupe === null ? null : $this->trouver($request, (int) $groupe);
        $this->deplacer($request, $conversation, $cible?->id);

        return $this->repondre($request, $cible === null ? 'Discussion sortie du groupe.' : "Discussion rangée dans « {$cible->nom} ».");
    }

    private function trouver(Request $request, int $groupe): GroupeDiscussions
    {
        return GroupeDiscussions::query()->where('user_id', $request->user()->id)->findOrFail($groupe);
    }

    private function deplacer(Request $request, int $conversation, ?int $groupe): void
    {
        $cible = Conversation::query()->visiblesPar($request->user())->findOrFail($conversation);
        Conversation::query()->whereKey($cible->id)->toBase()->update(['groupe_id' => $groupe]);
    }

    private function repondre(Request $request, string $message): JsonResponse|RedirectResponse
    {
        $ouverte = $request->integer('ouverte') ?: null;

        return $request->expectsJson()
            ? response()->json(['ok' => true, 'message' => $message, 'html' => $this->rendre($request)])
            : redirect()->route('assistant.index', $ouverte ? ['conversation' => $ouverte] : [])->with('succes', $message);
    }

    private function rendre(Request $request): string
    {
        return view('assistant::partials.liste', ListeDiscussions::pour($request->user(), $request->integer('ouverte') ?: null))->render();
    }
}
