<?php

namespace Modules\Assistant\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Modules\Core\Services\Suivi;
use Modules\Core\Support\Panneaux;
use Modules\Core\Support\Previsions;
use Modules\Travaux\Enums\StatutTravail;
use Modules\Travaux\Models\Travail;

/**
 * Volet « Tâches et agents » de la discussion : en cours, suggérées et
 * planifiées. Relu régulièrement par la page, sans quitter la conversation.
 */
class VoletController extends Controller
{
    private const JOURS_PLANIFIES = 7;

    /** Nombre gardé une minute : lire tous les modules à chaque relevé serait trop lourd. */
    private const NOMBRE_SUGGESTIONS = 'volet.suggerees';

    public function __invoke(Request $request, Panneaux $panneaux, Suivi $suivi, Previsions $previsions): JsonResponse
    {
        $utilisateur = $request->user();
        // Suggestions et planning réunissent courriels, finances et agenda : propriétaire seulement.
        $complet = $utilisateur->can('suivre');
        $onglet = $complet && in_array($request->query('onglet'), ['suggerees', 'planifiees'], true) ? $request->query('onglet') : 'cours';

        $points = $onglet === 'suggerees' ? $suivi->points() : null;
        if ($points !== null) {
            Cache::put(self::NOMBRE_SUGGESTIONS, $points->count(), 60);
        }

        $html = match (true) {
            // Volet fermé : seuls les compteurs servent.
            $request->boolean('compteurs') => null,
            $onglet === 'suggerees' => view('assistant::volet.suggerees', ['points' => $points])->render(),
            $onglet === 'planifiees' => view('assistant::volet.planifiees', [
                'jours' => $previsions->entre(now(), today()->addDays(self::JOURS_PLANIFIES)->endOfDay())->groupBy(fn ($prevu): string => $prevu->quand->toDateString()),
            ])->render(),
            default => view('assistant::volet.cours', ['panneaux' => $panneaux->rendre('volet')])->render(),
        };

        return response()->json([
            'onglet' => $onglet,
            'html' => $html,
            'compteurs' => $this->compteurs($utilisateur, $suivi, $complet),
        ]);
    }

    /**
     * @return array{agents: int, attente: int, suggerees: int}
     */
    private function compteurs(User $utilisateur, Suivi $suivi, bool $complet): array
    {
        $parStatut = Travail::query()->visiblesPar($utilisateur)->whereIn('statut', [StatutTravail::EnCours, StatutTravail::EnAttente])
            ->toBase()->selectRaw('statut, count(*) as nombre')->groupBy('statut')->pluck('nombre', 'statut');

        return [
            'agents' => (int) ($parStatut[StatutTravail::EnCours->value] ?? 0),
            'attente' => (int) ($parStatut[StatutTravail::EnAttente->value] ?? 0),
            'suggerees' => $complet ? (int) Cache::remember(self::NOMBRE_SUGGESTIONS, 60, fn (): int => $suivi->points()->count()) : 0,
        ];
    }
}
