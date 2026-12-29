<?php

namespace Modules\Mobile\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Core\Enums\Role;
use Modules\Core\Models\AppareilAlerte;
use Symfony\Component\HttpFoundation\Response;

/**
 * Jeton d'alertes de l'application Android. Il n'ouvre pas de session : il ne
 * sert qu'à relever les alertes du propriétaire. Retiré, trop ancien ou compte
 * désactivé : 401, l'application l'oublie.
 */
class AuthentifierAppareilAlerte
{
    public const ATTRIBUT = 'appareil_alerte';

    public function handle(Request $request, Closure $next): Response
    {
        $appareil = ($jeton = $request->bearerToken()) ? AppareilAlerte::trouverParJeton($jeton) : null;
        $utilisateur = $appareil?->utilisateur;

        if ($appareil === null || ! $utilisateur?->actif || $utilisateur->role !== Role::Proprietaire) {
            return response()->json(['message' => 'Alertes désactivées sur cet appareil.'], 401, ['WWW-Authenticate' => 'Bearer']);
        }

        if ($appareil->actif_le === null || $appareil->actif_le->lt(now()->subMinutes(10))) {
            $appareil->update(['actif_le' => now()]);
        }
        $request->attributes->set(self::ATTRIBUT, $appareil);

        return $next($request);
    }
}
