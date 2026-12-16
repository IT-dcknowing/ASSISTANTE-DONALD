<?php

use Illuminate\Support\Facades\Route;
use Modules\Reunions\Http\Controllers\ReunionsController;

Route::middleware(['auth'])->prefix('reunions')->name('reunions.')->group(function () {
    Route::get('/', [ReunionsController::class, 'index'])->name('index');
    Route::post('/', [ReunionsController::class, 'store'])->name('store');
    Route::get('/{reunion}', [ReunionsController::class, 'show'])->name('show');
    Route::get('/{reunion}/etat', [ReunionsController::class, 'etat'])->name('etat');
    Route::get('/{reunion}/transcription', [ReunionsController::class, 'transcription'])->name('transcription');
    Route::get('/{reunion}/telecharger-texte', [ReunionsController::class, 'telechargerTexte'])->name('telecharger-texte');
    Route::get('/{reunion}/telecharger-audio', [ReunionsController::class, 'telechargerAudio'])->name('telecharger-audio');
    Route::post('/{reunion}/segments', [ReunionsController::class, 'segments'])->middleware('throttle:120,1')->name('segments');
    Route::post('/{reunion}/audio', [ReunionsController::class, 'audio'])->middleware('throttle:30,1')->name('audio');
    Route::post('/{reunion}/terminer', [ReunionsController::class, 'terminer'])->name('terminer');
    Route::post('/{reunion}/regenerer', [ReunionsController::class, 'regenerer'])->middleware('throttle:6,1')->name('regenerer');
    Route::post('/{reunion}/demander', [ReunionsController::class, 'demander'])->middleware('throttle:20,1')->name('demander');
    Route::post('/{reunion}/taches', [ReunionsController::class, 'creerTaches'])->name('taches');
    Route::delete('/{reunion}', [ReunionsController::class, 'destroy'])->name('destroy');
});
