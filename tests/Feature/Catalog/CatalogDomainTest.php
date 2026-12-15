<?php

use App\Domain\Catalog\Actions\SaveProduct;
use App\Domain\Catalog\Exceptions\InsufficientStock;
use App\Domain\Catalog\Models\InventoryMovement;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Services\ImageProcessor;
use App\Domain\Catalog\Services\InventoryService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** @param array<string, mixed> $overrides */
function saveProduct(array $overrides = [], ?Product $existing = null): Product
{
    $input = array_replace_recursive([
        'attributes' => [
            'type' => 'simple', 'name' => 'Test Oil', 'slug' => '', 'sku' => null, 'price' => 50000,
            'compare_at_price' => null, 'track_stock' => true, 'low_stock_threshold' => 5,
            'allow_backorder' => false, 'bundle_stock_mode' => 'components', 'status' => 'active',
            'is_featured' => false, 'description' => null,
        ],
        'stock' => 10,
        'category_ids' => [],
        'tags' => [],
    ], $overrides);

    return app(SaveProduct::class)->handle($existing, $input);
}

it('creates a simple product with stock recorded in the ledger', function () {
    $product = saveProduct();

    expect($product->stock)->toBe(10)
        ->and($product->slug)->toBe('test-oil')
        ->and($product->published_at)->not->toBeNull();
    expect((int) InventoryMovement::query()->where('product_id', $product->id)->sum('change'))->toBe(10);
});

it('generates unique slugs, including for Bangla names', function () {
    saveProduct();
    $second = saveProduct();
    $bangla = saveProduct(['attributes' => ['name' => 'সরিষার তেল']]);

    expect($second->slug)->toBe('test-oil-2')
        ->and($bangla->slug)->toBe('srishar-tel');
});

it('sanitises description HTML (XSS)', function () {
    $product = saveProduct(['attributes' => ['description' => '<p onclick="steal()">Hi<script>alert(1)</script></p><a href="javascript:alert(1)">x</a><img src="x" onerror="alert(1)">']]);

    expect($product->description)
        ->not->toContain('<script')
        ->not->toContain('onclick')
        ->not->toContain('onerror')
        ->not->toContain('javascript:')
        ->toContain('Hi');
});

it('saves variations and denormalises the cheapest price and total stock', function () {
    $product = saveProduct([
        'attributes' => ['type' => 'variable', 'price' => 0],
        'options' => [['name' => 'Size', 'values' => ['1 Ltr', '5 Ltr']]],
        'variants' => [
            ['title' => '1 Ltr', 'values' => ['1 Ltr'], 'price' => 32000, 'stock' => 5],
            ['title' => '5 Ltr', 'values' => ['5 Ltr'], 'price' => 150000, 'stock' => 3],
        ],
    ]);

    expect($product->price)->toBe(32000)
        ->and($product->stock)->toBe(8)
        ->and($product->variants)->toHaveCount(2)
        ->and($product->variants->first()->load('optionValues')->optionValues->pluck('value')->all())->toBe(['1 Ltr']);
});

it('removes variations that are no longer in the list', function () {
    $product = saveProduct([
        'attributes' => ['type' => 'variable'],
        'options' => [['name' => 'Size', 'values' => ['A', 'B']]],
        'variants' => [
            ['title' => 'A', 'values' => ['A'], 'price' => 100, 'stock' => 1],
            ['title' => 'B', 'values' => ['B'], 'price' => 200, 'stock' => 1],
        ],
    ]);
    $keep = $product->variants->first();

    $updated = saveProduct([
        'attributes' => ['type' => 'variable'],
        'options' => [['name' => 'Size', 'values' => ['A']]],
        'variants' => [['id' => $keep->id, 'title' => 'A', 'values' => ['A'], 'price' => 150, 'stock' => 4]],
    ], $product);

    expect($updated->variants)->toHaveCount(1)
        ->and($updated->variants->first()->id)->toBe($keep->id)
        ->and($updated->price)->toBe(150)
        ->and($updated->stock)->toBe(4);
});

it('computes bundle availability from component stock', function () {
    $oil = saveProduct(['attributes' => ['name' => 'Oil'], 'stock' => 9]);
    $honey = saveProduct(['attributes' => ['name' => 'Honey'], 'stock' => 4]);

    $bundle = saveProduct([
        'attributes' => ['type' => 'bundle', 'name' => 'Combo', 'price' => 90000],
        'bundle_items' => [
            ['product_id' => $oil->id, 'quantity' => 2],
            ['product_id' => $honey->id, 'quantity' => 1],
        ],
    ]);

    $bundle->load('bundleItems.component', 'bundleItems.componentVariant');
    expect($bundle->availableStock())->toBe(4); // min(9/2=4, 4/1=4)
});

it('refuses bundles inside bundles', function () {
    $oil = saveProduct(['attributes' => ['name' => 'Oil']]);
    $combo = saveProduct(['attributes' => ['type' => 'bundle', 'name' => 'Combo'], 'bundle_items' => [['product_id' => $oil->id, 'quantity' => 1]]]);

    saveProduct(['attributes' => ['type' => 'bundle', 'name' => 'Mega'], 'bundle_items' => [['product_id' => $combo->id, 'quantity' => 1]]]);
})->throws(InvalidArgumentException::class);

it('never lets stock go below zero without backorders', function () {
    $product = saveProduct(['stock' => 2]);

    app(InventoryService::class)->adjust($product, null, -3, 'order');
})->throws(InsufficientStock::class);

it('allows overselling only when backorders are enabled', function () {
    $product = saveProduct(['attributes' => ['allow_backorder' => true], 'stock' => 1]);

    app(InventoryService::class)->adjust($product, null, -3, 'order');

    expect($product->fresh()->stock)->toBe(-2);
});

it('keeps variable product stock in sync with variant changes', function () {
    $product = saveProduct([
        'attributes' => ['type' => 'variable'],
        'options' => [['name' => 'Size', 'values' => ['A', 'B']]],
        'variants' => [
            ['title' => 'A', 'values' => ['A'], 'price' => 100, 'stock' => 1],
            ['title' => 'B', 'values' => ['B'], 'price' => 200, 'stock' => 1],
        ],
    ]);

    app(InventoryService::class)->adjust($product, $product->variants->last(), 5, 'restock');

    expect($product->fresh()->stock)->toBe(7)
        ->and($product->variants->last()->fresh()->stock)->toBe(6);
});

it('converts uploads to WebP in three sizes', function () {
    Storage::fake('public');

    $stored = app(ImageProcessor::class)->store(UploadedFile::fake()->image('photo.jpg', 2000, 1500), 'products');

    expect(array_keys($stored['sizes']))->toEqualCanonicalizing(['thumb', 'card', 'large'])
        ->and($stored['width'])->toBe(1200)
        ->and($stored['height'])->toBe(900);
    foreach ($stored['sizes'] as $path) {
        Storage::disk('public')->assertExists($path);
        expect($path)->toEndWith('.webp');
        expect(substr(Storage::disk('public')->get($path), 8, 4))->toBe('WEBP');
    }
});
