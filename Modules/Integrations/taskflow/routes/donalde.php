<?php

/*
| Adresses réservées à Donalde (/api/donald/…), appelées par routes/api.php.
| Chacune exige le jeton et le droit indiqué (config/donalde.php).
*/

use App\Http\Controllers\Api\DonaldeController;
use App\Http\Middleware\AccesDonalde;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

// Sans session : le jeton de Donalde ne peut pas ouvrir les écrans de TaskFlow.
Route::prefix('donald')->middleware('throttle:120,1')->withoutMiddleware(EnsureFrontendRequestsAreStateful::class)->group(function () {
    Route::middleware(AccesDonalde::class.':lire')->group(function () {
        Route::get('/capabilities', [DonaldeController::class, 'capabilities']);
        Route::get('/employees', [DonaldeController::class, 'employees']);
        Route::get('/tasks', [DonaldeController::class, 'tasks']);
        Route::get('/tasks/{id}', [DonaldeController::class, 'show'])->whereNumber('id');
    });
    Route::middleware(AccesDonalde::class.':ecrire')->group(function () {
        Route::post('/tasks', [DonaldeController::class, 'store']);
        Route::put('/tasks/{id}', [DonaldeController::class, 'update'])->whereNumber('id');
    });
    Route::post('/employees/{id}/messages', [DonaldeController::class, 'message'])->whereNumber('id')->middleware(AccesDonalde::class.':message');
    Route::delete('/tasks/{id}', [DonaldeController::class, 'destroy'])->whereNumber('id')->middleware(AccesDonalde::class.':supprimer');
});
