<?php

use Illuminate\Support\Facades\Route;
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
