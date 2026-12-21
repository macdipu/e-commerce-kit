<?php

use App\Http\Controllers\Agents\AgentApiController;
use App\Http\Controllers\Agents\McpController;
use App\Http\Middleware\AgentDoor;
use Illuminate\Support\Facades\Route;

/*
| Open door for AI agents acting for a real shopper (D-059): read the catalogue, get a
| price, place a cash-on-delivery order. No session and no key, like the public checkout;
| limits and fraud checks are in App\Domain\Agents\AgentShop. Owners switch it off in
| Settings → Website & domain (then every address here answers "not found").
*/

Route::middleware(AgentDoor::class)->group(function () {
    Route::middleware('throttle:120,1,agents.r1')->group(function () {
        Route::get('/agent/v1', [AgentApiController::class, 'info'])->name('agent.info');
        Route::get('/agent/v1/openapi.json', [AgentApiController::class, 'openapi'])->name('agent.openapi');
        Route::get('/agent/v1/products', [AgentApiController::class, 'products'])->name('agent.products');
        Route::get('/agent/v1/products/{slug}', [AgentApiController::class, 'product'])->name('agent.product');
        Route::get('/agent/v1/areas', [AgentApiController::class, 'areas'])->name('agent.areas');
        Route::post('/agent/v1/quote', [AgentApiController::class, 'quote'])->name('agent.quote');
        Route::post('/agent/mcp', McpController::class)->name('agent.mcp');
    });
    Route::middleware('throttle:20,1,agents.r2')->group(function () {
        Route::post('/agent/v1/orders', [AgentApiController::class, 'order'])->name('agent.orders');
        Route::post('/agent/v1/orders/verify', [AgentApiController::class, 'verify'])->name('agent.verify');
    });
});
