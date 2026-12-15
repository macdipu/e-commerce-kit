<?php

/*
 * Query budgets keep pages cheap on a 1 GB server: adding products must not add
 * queries (no N+1). Numbers come from docs/PERFORMANCE.md with some headroom.
 */

use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use Illuminate\Support\Facades\DB;

function countQueries(callable $fn): int
{
    $count = 0;
    DB::listen(function () use (&$count) {
        $count++;
    });
    $fn();

    return $count;
}

beforeEach(function () {
    foreach (['Oils', 'Honey', 'Rice'] as $i => $name) {
        $cat = Category::query()->create(['name' => $name, 'slug' => strtolower($name), 'is_active' => true, 'show_on_home' => true, 'position' => $i]);
        foreach (range(1, 6) as $n) {
            $p = Product::query()->create(['type' => 'simple', 'name' => "$name product $n", 'slug' => strtolower($name)."-$n", 'price' => 10000 * $n, 'status' => 'active', 'is_featured' => $n <= 2, 'published_at' => now()->subDay()]);
            $p->forceFill(['stock' => 5])->save();
            $p->categories()->attach($cat);
        }
    }
});

it('renders a full home page within its query budget', function () {
    $this->get('/'); // warm caches
    $queries = countQueries(fn () => $this->get('/')->assertOk()->assertSee('Oils product 1')->assertSee('Rice product 6'));

    expect($queries)->toBeLessThanOrEqual(25);
});

it('renders shop, search and product pages within their query budgets', function () {
    foreach (['/shop' => 18, '/search?q=honey' => 25, '/products/oils-1' => 32] as $path => $budget) {
        $this->get($path);
        $queries = countQueries(fn () => $this->get($path)->assertOk());
        expect($queries)->toBeLessThanOrEqual($budget, $path);
    }
});
