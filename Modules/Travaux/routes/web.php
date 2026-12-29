<?php

use Illuminate\Support\Facades\Route;
use Modules\Travaux\Http\Controllers\RecherchesController;
use Modules\Travaux\Http\Controllers\TravauxController;

Route::middleware(['auth'])->prefix('travaux')->name('travaux.')->group(function () {
    Route::get('/', [TravauxController::class, 'index'])->name('index');
    Route::post('/', [TravauxController::class, 'store'])->middleware('throttle:20,1,travaux')->name('store');
    Route::get('/{travail}', [TravauxController::class, 'show'])->name('show');
    Route::get('/{travail}/etat', [TravauxController::class, 'etat'])->name('etat');
    Route::get('/{travail}/fichiers/{fichier}', [TravauxController::class, 'telecharger'])->scopeBindings()->name('fichier');
    Route::post('/{travail}/annuler', [TravauxController::class, 'annuler'])->name('annuler');
    Route::delete('/{travail}', [TravauxController::class, 'destroy'])->name('destroy');
});

Route::middleware(['auth'])->prefix('recherches')->name('travaux.recherches.')->group(function () {
    Route::get('/', [RecherchesController::class, 'index'])->name('index');
    Route::post('/', [RecherchesController::class, 'store'])->middleware(['can:suivre', 'throttle:10,1,recherches'])->name('store');
    Route::post('/regulieres/{reguliere}', [RecherchesController::class, 'basculer'])->name('basculer');
    Route::get('/{recherche}', [RecherchesController::class, 'show'])->whereNumber('recherche')->name('show');
    Route::post('/{recherche}/garder', [RecherchesController::class, 'garder'])->middleware('can:gerer-memoire')->whereNumber('recherche')->name('garder');
});
