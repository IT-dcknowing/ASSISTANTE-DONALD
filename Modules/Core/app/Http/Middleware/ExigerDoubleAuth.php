<?php

namespace Modules\Core\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Réserve un espace aux comptes protégés par la double authentification (application ou code par mail).
 */
class ExigerDoubleAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->doubleAuthActive()) {
            return redirect()->route('core.securite')
                ->with('alerte', 'Activez la double authentification pour accéder à cet espace.');
        }

        return $next($request);
    }
}
