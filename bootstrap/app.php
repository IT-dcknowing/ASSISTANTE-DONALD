<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Modules\Core\Http\Middleware\BloquerSondes;
use Modules\Core\Http\Middleware\CompteActif;
use Modules\Core\Http\Middleware\EnTetesSecurite;
use Modules\Core\Http\Middleware\MesurerTempsDeReponse;
use Modules\Core\Http\Middleware\SeparerLesEspaces;

require __DIR__.'/modules.php';
require __DIR__.'/cache_perime.php';

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Sécurité : en-têtes (CSP, HSTS…), coupure des comptes désactivés, séparation
        // console / application, mesure des temps de réponse.
        $middleware->prepend(BloquerSondes::class);
        $middleware->web(append: [EnTetesSecurite::class, CompteActif::class, SeparerLesEspaces::class, MesurerTempsDeReponse::class]);
        $middleware->api(append: [EnTetesSecurite::class]);
        $middleware->encryptCookies();
        $middleware->trustProxies(at: env('TRUSTED_PROXIES') ? explode(',', (string) env('TRUSTED_PROXIES')) : null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is(config('core.chemins.api', 'passerelle').'/*') || $request->expectsJson(),
        );
    })->create();
