<?php

use Illuminate\Support\Facades\Route;
use Modules\Administration\Http\Controllers\CoffreController;
use Modules\Administration\Http\Controllers\ConnexionsController;
use Modules\Administration\Http\Controllers\DrivesController;
use Modules\Administration\Http\Controllers\FonctionnalitesController;
use Modules\Administration\Http\Controllers\JournalController;
use Modules\Administration\Http\Controllers\JournalTechniqueController;
use Modules\Administration\Http\Controllers\MaintenanceController;
use Modules\Administration\Http\Controllers\MemoireController;
use Modules\Administration\Http\Controllers\PerformancesController;
use Modules\Administration\Http\Controllers\TableauDeBordController;
use Modules\Administration\Http\Controllers\UtilisateursController;

/*
| Espace super administrateur, sous un chemin non standard (core.chemins) :
| invisible (404) pour tout autre visiteur, puis confirmation du mot de passe
| (et du code de double authentification s’il est activé) de moins de 30 minutes.
*/
Route::middleware(['reserve-admin', 'confirmation:30'])
    ->prefix(config('core.chemins.administration', 'console-dck'))->name('admin.')->group(function () {
        Route::get('/', TableauDeBordController::class)->name('index');

        Route::get('/connexions', [ConnexionsController::class, 'index'])->name('connexions.index');
        Route::post('/connexions/reveler', [ConnexionsController::class, 'reveler'])->middleware('throttle:30,1')->name('connexions.reveler');
        Route::put('/connexions/{service}', [ConnexionsController::class, 'update'])->middleware('throttle:20,1')->name('connexions.update');
        Route::post('/connexions/{service}/delier', [ConnexionsController::class, 'delier'])->middleware('throttle:20,1')->name('connexions.delier');

        Route::get('/drives', [DrivesController::class, 'index'])->name('drives.index');
        Route::post('/drives', [DrivesController::class, 'store'])->name('drives.store');
        Route::post('/drives/{drive}/basculer', [DrivesController::class, 'basculer'])->name('drives.basculer');
        Route::delete('/drives/{drive}', [DrivesController::class, 'destroy'])->name('drives.destroy');

        Route::get('/coffre', [CoffreController::class, 'index'])->name('coffre.index');
        Route::post('/coffre', [CoffreController::class, 'store'])->middleware('throttle:20,1')->name('coffre.store');
        Route::delete('/coffre/{cle}', [CoffreController::class, 'destroy'])->name('coffre.destroy');

        Route::get('/memoire', [MemoireController::class, 'index'])->name('memoire.index');
        Route::post('/memoire', [MemoireController::class, 'storeCategorie'])->name('memoire.categories.store');
        Route::post('/memoire/charger-base', [MemoireController::class, 'chargerBase'])->middleware('throttle:6,1')->name('memoire.charger-base');
        Route::get('/memoire/{categorie}', [MemoireController::class, 'show'])->name('memoire.show');
        Route::delete('/memoire/{categorie}', [MemoireController::class, 'destroyCategorie'])->name('memoire.categories.destroy');
        Route::post('/memoire/{categorie}/entrees', [MemoireController::class, 'storeEntree'])->name('memoire.entrees.store');
        Route::get('/memoire/{categorie}/entrees/{entree}', [MemoireController::class, 'entree'])->name('memoire.entrees.show');
        Route::put('/memoire/{categorie}/entrees/{entree}', [MemoireController::class, 'updateEntree'])->name('memoire.entrees.update');
        Route::get('/memoire/{categorie}/entrees/{entree}/telecharger', [MemoireController::class, 'telechargerEntree'])->name('memoire.entrees.telecharger');
        Route::delete('/memoire/{categorie}/entrees/{entree}', [MemoireController::class, 'destroyEntree'])->name('memoire.entrees.destroy');

        Route::get('/utilisateurs', [UtilisateursController::class, 'index'])->name('utilisateurs.index');
        Route::post('/utilisateurs', [UtilisateursController::class, 'store'])->name('utilisateurs.store');
        Route::put('/utilisateurs/{utilisateur}', [UtilisateursController::class, 'update'])->name('utilisateurs.update');
        Route::delete('/utilisateurs/{utilisateur}/double-auth', [UtilisateursController::class, 'reinitialiserDoubleAuth'])->name('utilisateurs.double-auth');

        Route::get('/fonctionnalites', [FonctionnalitesController::class, 'index'])->name('fonctionnalites.index');
        Route::post('/fonctionnalites/{nom}', [FonctionnalitesController::class, 'basculer'])->middleware('throttle:20,1')->name('fonctionnalites.basculer');

        Route::get('/temps-de-reponse', PerformancesController::class)->name('performances.index');
        Route::get('/journal-technique', JournalTechniqueController::class)->name('logs.index');

        Route::get('/journal', [JournalController::class, 'index'])->name('journal.index');
        Route::post('/journal/verifier', [JournalController::class, 'verifier'])->name('journal.verifier');

        Route::get('/maintenance', [MaintenanceController::class, 'index'])->name('maintenance.index');
        Route::post('/maintenance/vider', [MaintenanceController::class, 'vider'])->middleware('throttle:5,1')->name('maintenance.vider');
    });

/*
| Accès Mémoire IA également ouvert au Propriétaire (« Administrateur »)
| dans l'espace principal de l'application.
*/
Route::middleware(['auth', 'can:gerer-memoire'])
    ->prefix('memoire')->name('memoire.')->group(function () {
        Route::get('/', [MemoireController::class, 'index'])->name('index');
        Route::post('/', [MemoireController::class, 'storeCategorie'])->name('categories.store');
        Route::post('/charger-base', [MemoireController::class, 'chargerBase'])->middleware('throttle:6,1')->name('charger-base');
        Route::get('/{categorie}', [MemoireController::class, 'show'])->name('show');
        Route::delete('/{categorie}', [MemoireController::class, 'destroyCategorie'])->name('categories.destroy');
        Route::post('/{categorie}/entrees', [MemoireController::class, 'storeEntree'])->name('entrees.store');
        Route::get('/{categorie}/entrees/{entree}', [MemoireController::class, 'entree'])->name('entrees.show');
        Route::put('/{categorie}/entrees/{entree}', [MemoireController::class, 'updateEntree'])->name('entrees.update');
        Route::get('/{categorie}/entrees/{entree}/telecharger', [MemoireController::class, 'telechargerEntree'])->name('entrees.telecharger');
        Route::delete('/{categorie}/entrees/{entree}', [MemoireController::class, 'destroyEntree'])->name('entrees.destroy');
    });
