<?php

use Illuminate\Support\Facades\Route;
use Modules\Integrations\Http\Controllers\ConnexionsController;
use Modules\Integrations\Http\Controllers\SmsController;

Route::middleware('reserve-admin')->get('/connexions', ConnexionsController::class)->name('integrations.connexions');
Route::middleware('auth')->post('/sms/envoyer', [SmsController::class, 'envoyer'])->name('integrations.sms.envoyer');
