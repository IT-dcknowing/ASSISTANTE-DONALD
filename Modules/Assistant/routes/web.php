<?php

use Illuminate\Support\Facades\Route;
use Modules\Assistant\Http\Controllers\AssistantController;

Route::middleware('auth')->prefix('donalde')->name('assistant.')->group(function () {
    Route::get('/', [AssistantController::class, 'index'])->name('index');
    Route::post('/messages', [AssistantController::class, 'envoyer'])->middleware('throttle:30,1')->name('envoyer');
    Route::get('/messages/{message}/suite', [AssistantController::class, 'suite'])->middleware('throttle:120,1')->name('suite');
    Route::get('/messages/{message}/fichiers/{indice}', [AssistantController::class, 'fichier'])->whereNumber('indice')->name('fichier');
    Route::post('/voix', [AssistantController::class, 'voix'])->middleware('throttle:60,1')->name('voix');
    Route::patch('/conversations/{conversation}', [AssistantController::class, 'renommer'])->middleware('can:gerer-conversations')->name('conversations.renommer');
    Route::delete('/conversations/{conversation}', [AssistantController::class, 'supprimer'])->middleware('can:gerer-conversations')->name('conversations.supprimer');
    Route::post('/conversations/{conversation}/supprimer', [AssistantController::class, 'supprimer'])->middleware('can:gerer-conversations')->name('conversations.supprimer.post');
});
