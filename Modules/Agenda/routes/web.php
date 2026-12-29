<?php

use Illuminate\Support\Facades\Route;
use Modules\Agenda\Http\Controllers\AgendaController;

Route::middleware('auth')->prefix('agenda')->name('agenda.')->group(function () {
    Route::get('/', [AgendaController::class, 'index'])->name('index');
    Route::post('/', [AgendaController::class, 'store'])->name('store');
    Route::get('/jour/{jour}', [AgendaController::class, 'jour'])->where('jour', '\d{4}-\d{2}-\d{2}')->name('jour');
    Route::get('/{evenement}', [AgendaController::class, 'show'])->whereNumber('evenement')->name('show');
    Route::put('/{evenement}', [AgendaController::class, 'update'])->name('update');
    Route::delete('/{evenement}', [AgendaController::class, 'destroy'])->name('destroy');
});
