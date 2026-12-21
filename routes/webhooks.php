<?php

/*
| Webhooks from couriers and payment gateways. No session, cookies or CSRF
| (external servers cannot send those); every endpoint authenticates the
| caller itself and processes requests idempotently.
*/

use App\Http\Controllers\Webhooks\CourierWebhookController;
use App\Http\Controllers\Webhooks\OrderSyncWebhookController;
use App\Http\Controllers\Webhooks\PaymentCallbackController;
use Illuminate\Support\Facades\Route;

Route::post('/couriers/{courier}/{token}', CourierWebhookController::class)
    ->where(['courier' => '[a-z]+', 'token' => '[A-Za-z0-9]{32,80}'])
    ->middleware('throttle:120,1,webhooks.r1')
    ->name('webhooks.courier');

// Payment gateways: customer returns (GET for bKash, POST for SSLCommerz/aamarPay) and IPNs.
Route::match(['get', 'post'], '/payments/{gateway}/return/{attempt}', [PaymentCallbackController::class, 'return'])
    ->where(['gateway' => '[a-z]+', 'attempt' => '[A-Za-z0-9]{8,32}'])
    ->middleware('throttle:60,1,webhooks.r2')
    ->name('payments.return');
Route::post('/payments/{gateway}/ipn', [PaymentCallbackController::class, 'ipn'])
    ->where('gateway', '[a-z]+')
    ->middleware('throttle:120,1,webhooks.r3')
    ->name('webhooks.payment.ipn');

// Order management system (EcomDrive) status updates. Signed with the shop's own secret.
Route::post('/order-sync/{provider}', OrderSyncWebhookController::class)
    ->where('provider', '[a-z]+')
    ->middleware('throttle:240,1,webhooks.r4')
    ->name('webhooks.order-sync');
