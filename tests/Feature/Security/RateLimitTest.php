<?php

use App\Domain\Catalog\Models\Product;
use Illuminate\Support\Facades\Route;

it('counts each limited route on its own, so browsing never locks a shopper out of the thank-you page (S-130)', function () {
    // Every "throttle" on a route names its own counter (third value); without it all routes share one per visitor.
    $names = [];
    foreach (Route::getRoutes() as $route) {
        if (str_starts_with($route->uri(), 'livewire')) {
            continue; // the upload route of the Livewire package keeps its own default
        }
        foreach ($route->gatherMiddleware() as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, 'throttle:') && preg_match('/^throttle:\d+,\d+/', $middleware)) {
                $parts = explode(',', $middleware);
                expect($parts)->toHaveCount(3, $route->uri().' has a limit without its own counter');
                $names[$parts[2]][] = $route->uri();
            }
        }
    }
    expect(count($names))->toBeGreaterThan(20);

    Product::query()->create(['type' => 'simple', 'name' => 'Honey', 'slug' => 'honey', 'price' => 50000, 'status' => 'active', 'published_at' => now()->subDay()]);
    for ($i = 0; $i < 65; $i++) {
        $this->get('/search/suggest?q=ho');
    }
    // 65 look-ups in a minute are well under that route's own limit, and other pages are untouched.
    $this->get('/search?q=honey')->assertOk();
    $this->get('/account')->assertOk();
    $this->get('/order/NOPE/thank-you?key=x')->assertNotFound();   // not "too many attempts"
});
