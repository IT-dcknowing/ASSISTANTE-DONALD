<?php

use Illuminate\Support\Facades\Route;
use Modules\Core\Http\Controllers\AlertesController;
use Modules\Core\Http\Controllers\AujourdhuiController;
use Modules\Core\Http\Controllers\AuthController;
use Modules\Core\Http\Controllers\ConfirmationController;
use Modules\Core\Http\Controllers\DoubleAuthController;
use Modules\Core\Http\Controllers\GoogleOAuthController;
use Modules\Core\Http\Controllers\MesConnexionsController;
use Modules\Core\Http\Controllers\MotDePasseController;
use Modules\Core\Http\Controllers\NotificationsController;
use Modules\Core\Http\Controllers\ProfilController;
use Modules\Core\Http\Controllers\ReglagesController;
use Modules\Core\Http\Controllers\SecuriteController;
use Modules\Core\Http\Controllers\SuiviController;

Route::middleware('guest')->group(function () {
    Route::get('/connexion', [AuthController::class, 'formulaire'])->name('login');
    Route::post('/connexion', [AuthController::class, 'connexion'])->middleware('throttle:10,1')->name('core.connexion');
    Route::get('/connexion/verification', [DoubleAuthController::class, 'formulaire'])->name('core.double-auth');
    Route::post('/connexion/verification', [DoubleAuthController::class, 'verifier'])->middleware('throttle:10,1')->name('core.double-auth.verifier');
    Route::post('/connexion/verification/code', [DoubleAuthController::class, 'renvoyer'])->middleware('throttle:4,1')->name('core.double-auth.renvoyer');
    Route::get('/mot-de-passe-oublie', [MotDePasseController::class, 'demande'])->name('core.mot-de-passe.demande');
    Route::post('/mot-de-passe-oublie', [MotDePasseController::class, 'envoyerLien'])->middleware('throttle:3,10')->name('core.mot-de-passe.envoyer');
    Route::get('/reinitialiser/{token}', [MotDePasseController::class, 'formulaire'])->name('password.reset');
    Route::post('/reinitialiser', [MotDePasseController::class, 'reinitialiser'])->middleware('throttle:5,10')->name('core.mot-de-passe.reinitialiser');
});

// Pages publiques demandées par Google et Microsoft pour l'application qui relie les comptes.
Route::view('/presentation', 'core::pages.presentation')->name('core.presentation');
Route::view('/confidentialite', 'core::pages.confidentialite')->name('core.confidentialite');
Route::view('/hors-ligne', 'core::pages.hors-ligne')->name('core.hors-ligne');

Route::middleware('auth')->group(function () {
    Route::get('/google/oauth/rediriger/{cible}', [GoogleOAuthController::class, 'rediriger'])->name('google.oauth.rediriger');
    Route::get('/google/oauth/callback', [GoogleOAuthController::class, 'callback'])->name('google.oauth.callback');
    Route::middleware('can:lire-courriels')->prefix('mes-connexions')->name('core.mes-connexions')->group(function () {
        Route::get('/', [MesConnexionsController::class, 'index']);
        Route::post('/verifier', [MesConnexionsController::class, 'verifier'])->middleware('throttle:6,1')->name('.verifier');
        // Peu d'essais : le serveur de messagerie bloquerait l'adresse de Donalde.
        Route::post('/{boite}/mot-de-passe', [MesConnexionsController::class, 'motDePasse'])->whereNumber('boite')->middleware('throttle:6,1')->name('.mot-de-passe');
        // Un clic depuis une alerte ou la discussion ouvre la page de Google (ou de Microsoft) pour le bon compte.
        Route::get('/reconnecter/{type}/{id}', [MesConnexionsController::class, 'reconnecter'])->whereNumber('id')->name('.reconnecter');
        Route::post('/delier/{type}/{id}', [MesConnexionsController::class, 'delier'])->whereNumber('id')->name('.delier');
    });
    Route::get('/', fn () => redirect()->route('taches.index'))->name('core.accueil');
    Route::get('/aujourd-hui', AujourdhuiController::class)->name('core.aujourdhui');
    Route::middleware('can:suivre')->prefix('a-suivre')->name('core.suivi')->group(function () {
        Route::get('/', [SuiviController::class, 'index']);
        Route::post('/agir', [SuiviController::class, 'agir'])->name('.agir');
        Route::post('/reporter', [SuiviController::class, 'reporter'])->name('.reporter');
        Route::post('/ecarter', [SuiviController::class, 'ecarter'])->name('.ecarter');
    });
    Route::middleware('can:suivre')->prefix('alertes')->name('core.alertes')->group(function () {
        Route::get('/', [AlertesController::class, 'index']);
        Route::post('/navigateur', [AlertesController::class, 'navigateur'])->middleware('throttle:10,1')->name('.navigateur');
        Route::post('/android', [AlertesController::class, 'android'])->middleware('throttle:10,1')->name('.android');
        Route::post('/essai', [AlertesController::class, 'essai'])->middleware('throttle:5,1')->name('.essai');
        Route::put('/detail', [AlertesController::class, 'detail'])->name('.detail');
        Route::delete('/{appareil}', [AlertesController::class, 'destroy'])->whereNumber('appareil')->name('.destroy');
    });
    Route::post('/deconnexion', [AuthController::class, 'deconnexion'])->name('core.deconnexion');
    Route::get('/reglages', [ReglagesController::class, 'index'])->name('core.reglages');
    Route::put('/reglages', [ReglagesController::class, 'update'])->name('core.reglages.update');
    Route::get('/notifications', [NotificationsController::class, 'index'])->name('core.notifications');
    Route::post('/notifications/lues', [NotificationsController::class, 'toutLu'])->name('core.notifications.lues');

    Route::get('/profil', [ProfilController::class, 'index'])->name('core.profil');
    Route::put('/profil/utilisateur', [ProfilController::class, 'updateUtilisateur'])->name('core.profil.utilisateur');
    Route::put('/profil/donald', [ProfilController::class, 'updateDonald'])->name('core.profil.donald');
    Route::get('/profil/photo/{qui}', [ProfilController::class, 'photo'])->name('core.profil.photo');

    Route::get('/confirmation', [ConfirmationController::class, 'formulaire'])->name('core.confirmation');
    Route::post('/confirmation', [ConfirmationController::class, 'confirmer'])->middleware('throttle:6,1')->name('core.confirmation.confirmer');
    Route::post('/confirmation/code', [ConfirmationController::class, 'envoyerCode'])->middleware('throttle:4,1')->name('core.confirmation.code');

    Route::prefix('securite')->name('core.securite')->group(function () {
        Route::get('/', [SecuriteController::class, 'index']);
        Route::put('/mot-de-passe', [SecuriteController::class, 'changerMotDePasse'])->middleware('throttle:6,1')->name('.mot-de-passe');
        Route::post('/double-auth/confirmer', [SecuriteController::class, 'confirmer'])->middleware('throttle:10,1')->name('.confirmer');

        Route::middleware('confirmation')->group(function () {
            Route::post('/double-auth', [SecuriteController::class, 'preparer'])->name('.preparer');
            Route::delete('/double-auth', [SecuriteController::class, 'desactiver'])->name('.desactiver');
            Route::post('/code-mail/essai', [SecuriteController::class, 'essayerCodeMail'])->middleware('throttle:4,1')->name('.code-mail.essai');
            Route::post('/code-mail', [SecuriteController::class, 'activerCodeMail'])->middleware('throttle:10,1')->name('.code-mail.activer');
            Route::delete('/code-mail', [SecuriteController::class, 'desactiverCodeMail'])->name('.code-mail.desactiver');
            Route::post('/double-auth/codes', [SecuriteController::class, 'regenererCodes'])->name('.codes');
            Route::delete('/sessions', [SecuriteController::class, 'deconnecterAutres'])->name('.sessions');
        });
    });
});
