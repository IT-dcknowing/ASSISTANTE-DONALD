<?php

namespace Modules\Mobile\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Modules\Core\Models\AppareilAlerte;
use Modules\Core\Services\Alertes;
use Modules\Mobile\Http\Middleware\AuthentifierAppareilAlerte;

/**
 * Relève périodique de l'application Android : nouvelles alertes, et rappels à
 * heure fixe qu'elle programme elle-même.
 */
class AlertesController extends Controller
{
    public function __invoke(Request $request, Alertes $alertes): JsonResponse
    {
        /** @var AppareilAlerte $appareil */
        $appareil = $request->attributes->get(AuthentifierAppareilAlerte::ATTRIBUT);
        $depuis = $request->validate(['depuis' => ['nullable', 'date']])['depuis'] ?? null;
        $depuis = $depuis !== null ? Carbon::parse($depuis)->timezone(config('app.timezone')) : $appareil->created_at;
        $maintenant = now();

        return response()->json([
            'maintenant' => $maintenant->toIso8601String(),
            'alertes' => $alertes->aRelever($appareil->utilisateur, $depuis),
            'a_programmer' => $alertes->aProgrammer(),
        ])->header('Cache-Control', 'no-store');
    }
}
