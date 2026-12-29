<?php

use Illuminate\Support\Facades\Route;
use Modules\Integrations\Http\Controllers\ApplicationsRelieesController;
use Modules\Integrations\Http\Controllers\ConnexionsController;
use Modules\Integrations\Http\Controllers\EquipeController;
use Modules\Integrations\Http\Controllers\RemplissagesController;
use Modules\Integrations\Http\Controllers\SmsController;
use Modules\Integrations\Http\Controllers\VerifierTaskFlowController;
use Modules\Integrations\Http\Controllers\WhatsAppInterfaceController;

Route::middleware('reserve-admin')->get('/connexions', ConnexionsController::class)->name('integrations.connexions');
Route::middleware(['reserve-admin', 'confirmation:30', 'throttle:6,1'])
    ->post(config('core.chemins.administration', 'console-dck').'/connexions/taskflow/verifier', VerifierTaskFlowController::class)->name('admin.connexions.taskflow');
Route::middleware('reserve-admin')->prefix(config('core.chemins.administration', 'console-dck').'/applications-reliees')->group(function () {
    Route::get('/', [ApplicationsRelieesController::class, 'index'])->name('admin.applications');
    Route::post('/{application}/verifier', [ApplicationsRelieesController::class, 'verifier'])
        ->whereIn('application', ['taskflow', 'cellflow', 'contaflow', 'rhflow', 'gpflow'])
        ->middleware(['confirmation:30', 'throttle:12,1'])->name('admin.applications.verifier');
});
Route::middleware(['auth', 'can:suivre'])->prefix('equipe')->name('integrations.equipe')->group(function () {
    Route::get('/', [EquipeController::class, 'index']);
    Route::post('/relever', [EquipeController::class, 'relever'])->middleware('throttle:6,1')->name('.relever');
    Route::post('/{employe}/relancer', [EquipeController::class, 'relancer'])->whereNumber('employe')->middleware('throttle:20,1')->name('.relancer');
});
Route::middleware(['auth', 'can:gerer-envois'])->post('/sms/envoyer', [SmsController::class, 'envoyer'])->name('integrations.sms.envoyer');
Route::middleware(['auth', 'can:lire-courriels'])->prefix('whatsapp')->name('integrations.whatsapp.')->group(function () {
    Route::get('/', [WhatsAppInterfaceController::class, 'index'])->name('index');
    Route::post('/envoyer', [WhatsAppInterfaceController::class, 'envoyer'])->middleware('throttle:30,1')->name('envoyer');
    Route::post('/contacts', [WhatsAppInterfaceController::class, 'creerContact'])->middleware('throttle:30,1')->name('contact');
});
Route::middleware('auth')->prefix('fichiers-remplis')->name('integrations.remplissages.')->group(function () {
    Route::get('/', [RemplissagesController::class, 'index'])->name('index');
    Route::get('/{remplissage}', [RemplissagesController::class, 'show'])->whereNumber('remplissage')->name('show');
    Route::get('/{remplissage}/{version}', [RemplissagesController::class, 'telecharger'])->whereNumber('remplissage')->whereIn('version', ['avant', 'apres'])->name('telecharger');
    Route::post('/{remplissage}/annuler', [RemplissagesController::class, 'annuler'])->whereNumber('remplissage')->middleware('throttle:10,1')->name('annuler');
});
