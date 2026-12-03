<?php

use App\Http\Controllers\Api\GmoApiController;
use Illuminate\Support\Facades\Route;

Route::prefix('gmo')->group(function (): void {
    // Payments (EntryTran -> ExecTran -> 3DS -> SecureTran2).
    Route::get('/payments', [GmoApiController::class, 'listPayments']);
    Route::post('/payments', [GmoApiController::class, 'createPayment']);
    Route::get('/payments/{order}', [GmoApiController::class, 'showPayment']);
    Route::post('/payments/{order}/capture', [GmoApiController::class, 'capture']);
    Route::post('/payments/{order}/void', [GmoApiController::class, 'void']);
    Route::post('/payments/{order}/refund', [GmoApiController::class, 'refund']);

    // Card vault (SaveMember / SaveCard / SearchCard / DeleteCard).
    Route::post('/members', [GmoApiController::class, 'createMember']);
    Route::get('/cards', [GmoApiController::class, 'listCards']);
    Route::post('/cards', [GmoApiController::class, 'storeCard']);
    Route::delete('/cards/{cardSeq}', [GmoApiController::class, 'destroyCard'])
        ->where('cardSeq', '[0-9]{1,4}');
});
