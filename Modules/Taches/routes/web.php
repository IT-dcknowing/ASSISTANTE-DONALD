<?php

use Illuminate\Support\Facades\Route;
use Modules\Taches\Http\Controllers\TacheController;

Route::middleware('auth')->prefix('taches')->name('taches.')->group(function () {
    Route::get('/', [TacheController::class, 'index'])->name('index');
    Route::post('/', [TacheController::class, 'store'])->name('store');
    Route::get('/jour/{jour}', [TacheController::class, 'jour'])->where('jour', '\d{4}-\d{2}-\d{2}|en-retard|sans-date')->name('jour');
    Route::get('/{tache}', [TacheController::class, 'show'])->whereNumber('tache')->name('show');
    Route::get('/{tache}/modifier', [TacheController::class, 'edit'])->name('edit');
    Route::put('/{tache}', [TacheController::class, 'update'])->name('update');
    Route::post('/{tache}/basculer', [TacheController::class, 'basculer'])->name('basculer');
    Route::post('/{tache}/reporter', [TacheController::class, 'reporter'])->name('reporter');
    Route::delete('/{tache}', [TacheController::class, 'destroy'])->name('destroy');
});
