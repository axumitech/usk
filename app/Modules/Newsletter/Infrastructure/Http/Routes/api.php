<?php

use App\Modules\Newsletter\Infrastructure\Http\Controllers\NewsletterController;
use Illuminate\Support\Facades\Route;

// SEC-V05 : points d'entrée publics sans session ; limités pour empêcher l'inscription ou la radiation en masse.
Route::prefix('newsletter')->middleware('throttle:10,1')->group(function () {
    Route::post('/subscribe', [NewsletterController::class, 'subscribe']);
    Route::post('/unsubscribe', [NewsletterController::class, 'unsubscribe']);
});
