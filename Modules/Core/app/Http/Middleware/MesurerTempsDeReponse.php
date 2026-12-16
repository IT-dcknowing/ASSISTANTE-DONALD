<?php

namespace Modules\Core\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Core\Models\Mesure;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mesure le temps de réponse de chaque page nommée de l'application
 * après l'envoi de la réponse au navigateur (sans ralentir l'affichage).
 */
class MesurerTempsDeReponse
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! defined('LARAVEL_START')) {
            $request->attributes->set('_donald_debut', microtime(true));
        }

        return $next($request);
    }

    public function terminate(Request $request, Response $reponse): void
    {
        $nom = $request->route()?->getName();
        if ($nom === null || str_ends_with($nom, '.etat')) {
            return;
        }

        $debut = defined('LARAVEL_START')
            ? LARAVEL_START
            : (float) $request->attributes->get('_donald_debut', microtime(true));

        Mesure::noter('page', $request->method().' '.$nom, $debut, $reponse->getStatusCode() < 500, $reponse->getStatusCode());
    }
}
