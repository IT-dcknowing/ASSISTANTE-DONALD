<?php

use Illuminate\Support\Facades\Route;
use Modules\Courriels\Http\Controllers\BoitesMailController;
use Modules\Courriels\Http\Controllers\CourrielsController;
use Modules\Courriels\Http\Controllers\EffacementController;
use Modules\Courriels\Http\Controllers\MicrosoftOAuthController;

Route::middleware(['auth', 'can:lire-courriels'])->prefix('courriels')->name('courriels.')->group(function () {
    Route::get('/', [CourrielsController::class, 'index'])->name('index');
    Route::get('/{courriel}', [CourrielsController::class, 'show'])->whereNumber('courriel')->name('show');
    Route::post('/{courriel}/suivi', [CourrielsController::class, 'suivre'])->whereNumber('courriel')->name('suivi');
    Route::post('/{courriel}/documents', [CourrielsController::class, 'lireDocuments'])->whereNumber('courriel')->middleware('throttle:10,1')->name('documents');
    Route::post('/propositions/{proposition}', [CourrielsController::class, 'decider'])->whereNumber('proposition')->name('proposition');
    Route::get('/{courriel}/pieces/{index}', [CourrielsController::class, 'telechargerPiece'])->whereNumber(['courriel', 'index'])->name('piece');
    Route::post('/relever', [CourrielsController::class, 'relever'])->middleware('throttle:6,1')->name('relever');
    Route::post('/remonter', [CourrielsController::class, 'remonter'])->middleware('throttle:6,1')->name('remonter');
    Route::post('/synthese', [CourrielsController::class, 'synthetiser'])->middleware('throttle:20,1')->name('synthese');
});

Route::middleware(['auth', 'can:gerer-boites-mail'])->prefix('courriels/boites')->name('courriels.boites.')->group(function () {
    Route::get('/', [BoitesMailController::class, 'index'])->name('index');
    Route::post('/', [BoitesMailController::class, 'store'])->name('store');
    Route::post('/dossiers', [BoitesMailController::class, 'dossiers'])->middleware('throttle:20,1')->name('dossiers');
    Route::post('/{boite}/basculer', [BoitesMailController::class, 'basculer'])->name('basculer');
    Route::post('/{boite}/attente', [BoitesMailController::class, 'attente'])->whereNumber('boite')->name('attente');
    Route::post('/{boite}/lever', [BoitesMailController::class, 'lever'])->whereNumber('boite')->name('lever');
});

// Le propriétaire et le super administrateur peuvent effacer une boîte ; la page ne montre que des nombres.
Route::middleware(['auth', 'can:effacer-boite-mail', 'confirmation'])->prefix('courriels/boites')->name('courriels.boites.')->group(function () {
    Route::get('/{boite}/effacer', [EffacementController::class, 'confirmer'])->whereNumber('boite')->name('effacer');
    Route::delete('/{boite}', [EffacementController::class, 'destroy'])->whereNumber('boite')->name('destroy');
});

Route::middleware('auth')->group(function () {
    Route::get('/microsoft/oauth/rediriger/{boite}', [MicrosoftOAuthController::class, 'rediriger'])->whereNumber('boite')->name('microsoft.oauth.rediriger');
    Route::get('/microsoft/oauth/callback', [MicrosoftOAuthController::class, 'callback'])->name('microsoft.oauth.callback');
});
