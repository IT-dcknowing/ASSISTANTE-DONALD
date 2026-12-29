<?php

use Illuminate\Support\Facades\Route;
use Modules\Mobile\Http\Controllers\Api\AlertesController;
use Modules\Mobile\Http\Controllers\Api\AppareilsController;
use Modules\Mobile\Http\Controllers\Api\AssistantController;
use Modules\Mobile\Http\Controllers\Api\AuthentificationController;
use Modules\Mobile\Http\Controllers\Api\DonneesController;
use Modules\Mobile\Http\Controllers\Api\TachesController;
use Modules\Mobile\Http\Middleware\AuthentifierAppareilAlerte;

/*
| API de l'application mobile, version 1 (préfixe core.chemins.api, nom api.v1.*).
| Authentification par jeton d'appareil : Authorization: Bearer dnd_…
*/
Route::prefix('v1')->name('v1.')->group(function () {
    Route::middleware('throttle:10,1')->group(function () {
        Route::post('/connexion', [AuthentificationController::class, 'connexion'])->name('connexion');
        Route::post('/connexion/double-auth', [AuthentificationController::class, 'doubleAuth'])->name('double-auth');
    });
    Route::get('/version', [AppareilsController::class, 'version'])->middleware('throttle:30,1')->name('version');
    Route::get('/voix/bienvenue', [AssistantController::class, 'bienvenue'])->middleware('throttle:30,1')->name('voix.bienvenue');

    // Relève des alertes : jeton d'appareil dédié, sans accès au reste du compte.
    Route::get('/alertes', AlertesController::class)->middleware(['throttle:30,1', AuthentifierAppareilAlerte::class])->name('alertes');

    Route::middleware(['jeton-mobile', 'throttle:120,1'])->group(function () {
        Route::get('/moi', [AuthentificationController::class, 'moi'])->name('moi');
        Route::post('/deconnexion', [AuthentificationController::class, 'deconnexion'])->name('deconnexion');
        Route::get('/appareils', [AppareilsController::class, 'index'])->name('appareils.index');
        Route::delete('/appareils/{appareil}', [AppareilsController::class, 'destroy'])->whereNumber('appareil')->name('appareils.destroy');

        Route::get('/aujourdhui', [DonneesController::class, 'aujourdhui'])->name('aujourdhui');
        Route::get('/agenda', [DonneesController::class, 'agenda'])->name('agenda');
        Route::get('/tresorerie', [DonneesController::class, 'tresorerie'])->name('tresorerie');
        Route::get('/tiers', [DonneesController::class, 'tiers'])->name('tiers.index');
        Route::get('/tiers/{tiers}', [DonneesController::class, 'fiche'])->name('tiers.show');
        Route::get('/missions', [DonneesController::class, 'missions'])->name('missions');
        Route::get('/rapports', [DonneesController::class, 'rapports'])->name('rapports');
        Route::get('/notifications', [DonneesController::class, 'notifications'])->name('notifications');
        Route::post('/notifications/tout-lu', [DonneesController::class, 'toutLu'])->name('notifications.tout-lu');

        Route::get('/taches', [TachesController::class, 'index'])->name('taches.index');
        Route::post('/taches', [TachesController::class, 'store'])->name('taches.store');
        Route::get('/taches/{tache}', [TachesController::class, 'show'])->name('taches.show');
        Route::put('/taches/{tache}', [TachesController::class, 'update'])->name('taches.update');
        Route::post('/taches/{tache}/basculer', [TachesController::class, 'basculer'])->name('taches.basculer');
        Route::post('/taches/{tache}/reporter', [TachesController::class, 'reporter'])->name('taches.reporter');
        Route::delete('/taches/{tache}', [TachesController::class, 'destroy'])->name('taches.destroy');

        Route::post('/donalde', [AssistantController::class, 'message'])->middleware('throttle:20,1')->name('donalde');
    });
});
