<?php

use App\Domain\Catalog\Models\Product;
use App\Domain\Orders\Models\Order;
use App\Domain\Reviews\Models\Review;
use Database\Seeders\Demo\DemoCatalogSeeder;
use Database\Seeders\LocationSeeder;
use Illuminate\Support\Facades\Storage;

it('fills a demo store with products, orders and reviews', function () {
    Storage::fake(config('hellosquare.media_disk'));
    config(['hellosquare.mode' => 'demo']);
    $this->seed(LocationSeeder::class);
    $this->seed(DemoCatalogSeeder::class);
    $before = Product::query()->count();

    $this->artisan('hellosquare:demo-fill', ['--products' => 12, '--orders' => 5, '--reviews' => 9])->assertSuccessful();

    expect(Product::query()->count())->toBe($before + 12)
        ->and(Product::query()->where('sku', 'like', 'GEN-%')->doesntHave('images')->count())->toBe(0)
        ->and(Order::query()->count())->toBe(5)
        ->and(Review::query()->where('is_demo', true)->count())->toBe(9);
});

it('creates the same products on every shop', function () {
    Storage::fake(config('hellosquare.media_disk'));
    config(['hellosquare.mode' => 'demo']);
    $this->seed(LocationSeeder::class);
    $this->seed(DemoCatalogSeeder::class);
    $generated = fn () => Product::query()->where('sku', 'like', 'GEN-%')->orderBy('id')->get(['name', 'slug', 'price'])->toArray();

    $this->artisan('hellosquare:demo-fill', ['--products' => 6, '--orders' => 0, '--reviews' => 0])->assertSuccessful();
    $first = $generated();
    Product::query()->where('sku', 'like', 'GEN-%')->forceDelete();
    $this->artisan('hellosquare:demo-fill', ['--products' => 6, '--orders' => 0, '--reviews' => 0])->assertSuccessful();

    expect($generated())->toBe($first);
});

it('refuses to add sample data to a production shop', function () {
    config(['hellosquare.mode' => 'production']);

    $this->artisan('hellosquare:demo-fill')->assertFailed();
    expect(Product::query()->count())->toBe(0);
});
