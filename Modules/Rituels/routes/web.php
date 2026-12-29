<?php

use Illuminate\Support\Facades\Route;
use Modules\Rituels\Http\Controllers\BilanController;
use Modules\Rituels\Http\Controllers\RapportController;

Route::middleware('auth')->prefix('rapports')->name('rituels.')->group(function () {
    Route::get('/', [RapportController::class, 'index'])->name('index');
    Route::post('/', [RapportController::class, 'lancer'])->name('lancer');
    Route::get('/{rapport}', [RapportController::class, 'show'])->name('show');
});

Route::middleware(['auth', 'can:lire-courriels'])->prefix('bilans')->name('bilans.')->group(function () {
    Route::get('/', [BilanController::class, 'index'])->name('index');
    Route::post('/', [BilanController::class, 'faire'])->middleware('throttle:10,60')->name('faire');
    Route::put('/adresse', [BilanController::class, 'adresse'])->name('adresse');
    Route::get('/{bilan}/pdf', [BilanController::class, 'pdf'])->name('pdf');
    Route::post('/{bilan}/planning', [BilanController::class, 'planning'])->name('planning');
    Route::post('/{bilan}/envoyer', [BilanController::class, 'envoyer'])->middleware('throttle:10,60')->name('envoyer');
});
