<?php

use App\Http\Controllers\Gmo\ApiDocsController;
use App\Http\Controllers\Gmo\CardPageController;
use App\Http\Controllers\Gmo\CheckoutController;
use App\Http\Controllers\Gmo\GmoCallbackController;
use App\Http\Controllers\Gmo\GmoWebhookController;
use App\Http\Controllers\Gmo\PaymentPageController;
use App\Http\Controllers\HomeController;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'index'])->name('home');

Route::get('/checkout', [CheckoutController::class, 'create'])->name('checkout.create');
Route::post('/checkout', [CheckoutController::class, 'store'])->name('checkout.store');
Route::get('/checkout/{order}/result', [CheckoutController::class, 'result'])->name('checkout.result');

// Card vault (SaveCard / SearchCard / DeleteCard). The page calls the JSON API.
Route::get('/cards', [CardPageController::class, 'index'])->name('cards.index');

// Payments dashboard and AlterTran actions (capture / void / refund).
Route::get('/payments', [PaymentPageController::class, 'index'])->name('payments.index');
Route::get('/payments/{order}', [PaymentPageController::class, 'show'])->name('payments.show');
Route::post('/payments/{order}/{action}', [PaymentPageController::class, 'action'])
    ->whereIn('action', ['capture', 'void', 'refund'])
    ->name('payments.action');

// API reference with live "try it" buttons.
Route::get('/api-docs', [ApiDocsController::class, 'index'])->name('api.docs');

// 3DS2 browser return (CallbackType=1 => POST, CallbackType=3 => GET).
Route::match(['get', 'post'], '/gmo/callback', [GmoCallbackController::class, 'handle'])
    ->name('gmo.callback');

// GMO result notification (UTF-8 form-urlencoded, must reply "0" or "1").
Route::post('/webhooks/gmo', [GmoWebhookController::class, 'handle'])->name('gmo.webhook');
