<?php

use App\Http\Controllers\Api\V1\AccountController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CartController;
use App\Http\Controllers\Api\V1\CatalogController;
use App\Http\Controllers\Api\V1\CheckoutController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\WishlistController;
use App\Http\Middleware\RequireApiCustomer;
use Illuminate\Support\Facades\Route;

/*
| REST API for a customer mobile app, under /api/v1 (D-071, docs/guides/CUSTOMER_API.md). Off until the owner
| switches it on in Settings → Website & domain. CustomerApiDoor runs first on every route.
| The limits per connection are wide because many phones share one address of their mobile company;
| sign-in, SMS codes, coupons and orders have their own, stricter counters.
*/

Route::middleware('throttle:600,1,api.read')->group(function () {
    Route::get('/shop', [CatalogController::class, 'shop'])->name('shop');
    Route::get('/areas', [CatalogController::class, 'areas'])->name('areas');
    Route::get('/categories', [CatalogController::class, 'categories'])->name('categories');
    Route::get('/products', [CatalogController::class, 'products'])->name('products');
    Route::get('/products/{slug}', [CatalogController::class, 'product'])->name('products.show');
    Route::get('/products/{slug}/reviews', [CatalogController::class, 'reviews'])->name('products.reviews');
    Route::get('/cart', [CartController::class, 'show'])->name('cart.show');
});

Route::middleware('throttle:60,1,api.auth')->prefix('auth')->name('auth.')->group(function () {
    Route::post('/code', [AuthController::class, 'sendCode'])->name('code');
    Route::post('/code/verify', [AuthController::class, 'verifyCode'])->name('code.verify');
    Route::post('/password', [AuthController::class, 'password'])->name('password');
    Route::post('/register', [AuthController::class, 'register'])->name('register');
    Route::post('/register/verify', [AuthController::class, 'verifyRegister'])->name('register.verify');
    Route::post('/forgot', [AuthController::class, 'forgot'])->name('forgot');
    Route::post('/reset', [AuthController::class, 'reset'])->name('reset');
});

Route::middleware('throttle:240,1,api.write')->group(function () {
    Route::post('/cart/items', [CartController::class, 'add'])->name('cart.add');
    Route::patch('/cart/items/{item}', [CartController::class, 'update'])->whereNumber('item')->name('cart.update');
    Route::delete('/cart/items/{item}', [CartController::class, 'remove'])->whereNumber('item')->name('cart.remove');
    Route::delete('/cart', [CartController::class, 'clear'])->name('cart.clear');
    Route::post('/checkout/quote', [CheckoutController::class, 'quote'])->name('checkout.quote');
});

Route::middleware('throttle:60,1,api.order')->group(function () {
    Route::post('/checkout/orders', [CheckoutController::class, 'place'])->name('checkout.place');
    Route::post('/checkout/verify', [CheckoutController::class, 'verify'])->name('checkout.verify');
    Route::post('/orders/track', [OrderController::class, 'track'])->name('orders.track');
    // The order's own customer, or anyone with its key (X-Order-Key).
    Route::post('/orders/{number}/payments', [OrderController::class, 'pay'])->name('orders.pay');
    Route::post('/orders/{number}/payments/manual', [OrderController::class, 'payManually'])->name('orders.pay.manual');
    Route::post('/orders/{number}/cancel', [OrderController::class, 'cancel'])->name('orders.cancel');
    Route::post('/orders/{number}/again', [OrderController::class, 'again'])->name('orders.again');
});
Route::get('/orders/{number}', [OrderController::class, 'show'])->middleware('throttle:240,1,api.order.show')->name('orders.show');

Route::middleware([RequireApiCustomer::class, 'throttle:240,1,api.account'])->group(function () {
    Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
    Route::get('/me', [AccountController::class, 'show'])->name('me.show');
    Route::patch('/me', [AccountController::class, 'update'])->name('me.update');
    Route::delete('/me', [AccountController::class, 'close'])->name('me.close');
    Route::post('/me/code', [AccountController::class, 'sendCode'])->name('me.code');
    Route::put('/me/password', [AccountController::class, 'password'])->name('me.password');
    Route::post('/me/sign-out', [AccountController::class, 'signOut'])->name('me.sign-out');
    Route::post('/me/sign-out-others', [AccountController::class, 'signOutOthers'])->name('me.sign-out-others');
    Route::get('/wishlist', [WishlistController::class, 'index'])->name('wishlist.index');
    Route::put('/wishlist/{product}', [WishlistController::class, 'add'])->whereNumber('product')->name('wishlist.add');
    Route::delete('/wishlist/{product}', [WishlistController::class, 'remove'])->whereNumber('product')->name('wishlist.remove');
});
