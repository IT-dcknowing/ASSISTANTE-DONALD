<?php

namespace Modules\Core\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Core\Enums\Role;
use Symfony\Component\HttpFoundation\Response;

/**
 * Le super administrateur gère la plateforme (clés, configuration,
 * surveillance) : il n'entre pas dans l'application de l'administrateur
 * (tâches, agenda, finances, discussion avec Donalde…). Toute page de
 * l'application le renvoie vers la console.
 */
class SeparerLesEspaces
{
    /**
     * Routes accessibles au super administrateur hors de la console.
     *
     * @var list<string>
     */
    public const ROUTES_SUPER_ADMIN = [
        'admin.*',
        'mobile.versions.*',
        'mobile.telecharger*',
        'integrations.connexions',
        'courriels.boites.*',
        'google.oauth.*',
        'microsoft.oauth.*',
        'core.profil*',
        'core.securite*',
        'core.confirmation*',
        'core.double-auth*',
        'core.deconnexion',
        'core.connexion',
        'core.mot-de-passe.*',
        'core.hors-ligne',
        'core.presentation',
        'core.confidentialite',
        'login',
        'password.reset',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();

        if ($request->user()?->role !== Role::SuperAdmin || $route === null || $route->getName() === null) {
            return $next($request);
        }

        if ($request->routeIs(...self::ROUTES_SUPER_ADMIN)) {
            return $next($request);
        }

        if ($request->isMethod('GET') && ! $request->expectsJson()) {
            return redirect()->route('admin.index');
        }

        abort(403, 'Espace réservé à l’administrateur de l’application.');
    }
}
