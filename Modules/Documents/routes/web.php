<?php

use Illuminate\Support\Facades\Route;
use Modules\Documents\Http\Controllers\DocumentsController;
use Modules\Documents\Http\Controllers\DriveController;

/*
| Gestion des documents, dans la Mémoire (menu et onglets). Les adresses des
| fichiers sont connues de resources/js/lecteur.js, qui les ouvre à droite.
*/
Route::middleware(['auth', 'can:gerer-documents'])->prefix('gestion-des-documents')->name('memoire.documents.')->group(function () {
    Route::get('/', [DocumentsController::class, 'index'])->name('index');
    Route::post('/deplacer', [DocumentsController::class, 'deplacer'])->name('deplacer');
    Route::patch('/dossiers/{dossier}', [DocumentsController::class, 'renommer'])->whereNumber('dossier')->name('dossiers.renommer');
    Route::get('/{document}/fichier', [DocumentsController::class, 'fichier'])->whereNumber('document')->name('fichier');
    Route::delete('/{document}', [DocumentsController::class, 'supprimer'])->whereNumber('document')->name('supprimer');

    Route::get('/drive', [DriveController::class, 'index'])->name('drive');
    Route::get('/drive/{drive}/{fichier}', [DriveController::class, 'fichier'])->whereNumber('drive')->where('fichier', '[\w-]+')->middleware('throttle:60,1,drive')->name('drive.fichier');
});
