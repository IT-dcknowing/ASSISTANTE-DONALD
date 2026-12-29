<?php

use Illuminate\Support\Facades\Route;
use Modules\Assistant\Http\Controllers\AssistantController;
use Modules\Assistant\Http\Controllers\GroupesController;
use Modules\Assistant\Http\Controllers\VoletController;

// Le troisième paramètre de « throttle » donne à chaque route son propre compteur : sans lui, la page qui relit
// l'avancement toutes les quelques secondes épuise aussi le droit d'envoyer un message ou de lancer un agent.
Route::middleware('auth')->prefix('donalde')->name('assistant.')->group(function () {
    Route::get('/', [AssistantController::class, 'index'])->name('index');
    Route::post('/messages', [AssistantController::class, 'envoyer'])->middleware('throttle:30,1,messages')->name('envoyer');
    Route::get('/messages/{message}/suite', [AssistantController::class, 'suite'])->middleware('throttle:120,1,suite')->name('suite');
    Route::get('/messages/{message}/fichiers/{indice}', [AssistantController::class, 'fichier'])->whereNumber('indice')->name('fichier');
    Route::post('/voix', [AssistantController::class, 'voix'])->middleware('throttle:60,1,voix')->name('voix');
    Route::patch('/conversations/{conversation}', [AssistantController::class, 'renommer'])->middleware('can:gerer-conversations')->name('conversations.renommer');
    Route::delete('/conversations/{conversation}', [AssistantController::class, 'supprimer'])->middleware('can:gerer-conversations')->name('conversations.supprimer');
    Route::post('/conversations/{conversation}/supprimer', [AssistantController::class, 'supprimer'])->middleware('can:gerer-conversations')->name('conversations.supprimer.post');

    Route::get('/discussions', [GroupesController::class, 'liste'])->name('liste');
    Route::get('/volet', VoletController::class)->middleware('throttle:120,1,volet')->name('volet');

    Route::middleware('can:gerer-conversations')->name('groupes.')->group(function () {
        Route::post('/groupes', [GroupesController::class, 'creer'])->name('creer');
        Route::patch('/groupes/{groupe}', [GroupesController::class, 'renommer'])->whereNumber('groupe')->name('renommer');
        Route::delete('/groupes/{groupe}', [GroupesController::class, 'supprimer'])->whereNumber('groupe')->name('supprimer');
        Route::patch('/conversations/{conversation}/groupe', [GroupesController::class, 'ranger'])->whereNumber('conversation')->name('ranger');
    });
});
