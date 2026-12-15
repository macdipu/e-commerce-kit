<?php

use App\Domain\Cart\CartService;
use App\Domain\Catalog\Models\Product;
use Illuminate\Support\Str;

function quickProduct(array $attrs = [], int $stock = 10): Product
{
    $p = Product::query()->create(array_merge(['type' => 'simple', 'name' => 'Card Item', 'slug' => 'card-'.Str::random(6), 'price' => 30000, 'status' => 'active', 'published_at' => now()->subDay(), 'track_stock' => true], $attrs));
    $p->forceFill(['stock' => $stock])->save();

    return $p;
}

it('adds a simple product to the cart at the catalog price', function () {
    $product = quickProduct();

    $this->postJson(route('cart.quick-add'), ['product' => $product->id, 'price' => 1])
        ->assertOk()
        ->assertJson(['count' => 1, 'subtotal' => 30000, 'redirect' => null])
        ->assertJsonPath('track.name', 'AddToCart');

    expect(app(CartService::class)->subtotal())->toBe(30000);
});

it('sends shoppers to checkout for "Buy now"', function () {
    $product = quickProduct();

    $this->postJson(route('cart.quick-add'), ['product' => $product->id, 'buy_now' => true])
        ->assertOk()->assertJsonPath('redirect', route('checkout'));
});

it('sends products with options to their page instead of guessing a size', function () {
    $product = quickProduct(['type' => 'variable']);

    $this->postJson(route('cart.quick-add'), ['product' => $product->id])
        ->assertOk()->assertJsonPath('redirect', $product->url())->assertJsonMissingPath('count');
});

it('refuses out-of-stock and hidden products', function () {
    $this->postJson(route('cart.quick-add'), ['product' => quickProduct(stock: 0)->id])->assertStatus(422);
    $this->postJson(route('cart.quick-add'), ['product' => quickProduct(['status' => 'draft'])->id])->assertNotFound();
    $this->postJson(route('cart.quick-add'), ['product' => 'abc'])->assertUnprocessable();
});

it('lists only discounted products in the Offer Zone', function () {
    $sale = quickProduct(['name' => 'On Sale Item', 'compare_at_price' => 40000]);
    $full = quickProduct(['name' => 'Full Price Item']);

    $this->get(route('shop', ['offers' => 1]))->assertOk()->assertSee('On Sale Item')->assertDontSee('Full Price Item');
});

it('outputs valid structured data on every storefront page', function () {
    $product = quickProduct(['name' => 'Schema Item']);

    foreach (['/', '/shop', $product->url()] as $url) {
        $html = $this->get($url)->assertOk()->getContent();
        expect($html)->toContain('"@context":"https://schema.org"')
            ->not->toContain('context()->has');
    }
});

it('filters a category by price, flag and sub-category and ignores junk input', function () {
    $cheap = quickProduct(['name' => 'Cheap Item', 'price' => 10000]);
    $dear = quickProduct(['name' => 'Dear Item', 'price' => 90000]);
    $best = quickProduct(['name' => 'Popular Item', 'price' => 50000]);
    $best->forceFill(['sold_count' => 500])->save();

    $this->get('/shop?min=200&max=1000')->assertOk()->assertSee('Dear Item')->assertDontSee('Cheap Item');
    $this->get('/shop?flag[]=best')->assertOk()->assertSee('Popular Item')->assertDontSee('Dear Item');
    $this->get('/shop?sub[a]=x&flag[][]=1&min=abc&per_page=999')->assertOk()->assertSee('Cheap Item');
});
