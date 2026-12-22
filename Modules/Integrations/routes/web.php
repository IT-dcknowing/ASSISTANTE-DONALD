<?php

use Illuminate\Support\Facades\Route;
use Modules\Integrations\Http\Controllers\ConnexionsController;
use Modules\Integrations\Http\Controllers\SmsController;
use Modules\Integrations\Http\Controllers\WhatsAppInterfaceController;

Route::middleware('reserve-admin')->get('/connexions', ConnexionsController::class)->name('integrations.connexions');
Route::middleware(['auth', 'can:gerer-envois'])->post('/sms/envoyer', [SmsController::class, 'envoyer'])->name('integrations.sms.envoyer');
Route::middleware(['auth', 'can:lire-courriels'])->prefix('whatsapp')->name('integrations.whatsapp.')->group(function () {
    Route::get('/', [WhatsAppInterfaceController::class, 'index'])->name('index');
    Route::post('/envoyer', [WhatsAppInterfaceController::class, 'envoyer'])->middleware('throttle:30,1')->name('envoyer');
    Route::post('/contacts', [WhatsAppInterfaceController::class, 'creerContact'])->middleware('throttle:30,1')->name('contact');
});
