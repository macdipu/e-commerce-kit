<?php

use App\Domain\Cart\CartService;
use App\Domain\Catalog\Models\Product;
use App\Livewire\Storefront\Checkout;

it('suggests matching products while the shopper types', function () {
    Product::query()->create(['type' => 'simple', 'name' => 'Sundarban Honey 1kg', 'slug' => 'sundarban-honey', 'price' => 250000, 'compare_at_price' => 280000, 'status' => 'active', 'published_at' => now()->subDay()]);
    Product::query()->create(['type' => 'simple', 'name' => 'Mustard Oil', 'slug' => 'mustard-oil', 'price' => 50000, 'status' => 'active', 'published_at' => now()->subDay()]);
    Product::query()->create(['type' => 'simple', 'name' => 'Hidden Honey', 'slug' => 'hidden-honey', 'price' => 1000, 'status' => 'draft']);

    $this->getJson(route('search.suggest', ['q' => 'hon']))->assertOk()
        ->assertJsonCount(1, 'items')
        ->assertJsonPath('items.0.name', 'Sundarban Honey 1kg')
        ->assertJsonPath('items.0.price', '৳2,500')
        ->assertJsonPath('items.0.compare', '৳2,800')
        ->assertJsonPath('items.0.url', route('products.show', 'sundarban-honey'));

    $this->getJson(route('search.suggest', ['q' => 'h']))->assertJson(['items' => []]);
    $this->get(route('search', ['q' => 'honey']))->assertOk()->assertSee('Sundarban Honey 1kg')->assertDontSee('Hidden Honey');
});

it('tells the checkout page to scroll to the first missing field', function () {
    $product = Product::query()->create(['type' => 'simple', 'name' => 'Mustard Oil', 'slug' => 'mustard-oil', 'price' => 50000, 'status' => 'active', 'published_at' => now()->subDay()]);
    app(CartService::class)->add($product, null, 1);

    Livewire\Livewire::test(Checkout::class)
        ->call('placeOrder')->assertHasErrors('name')->assertDispatched('checkout-invalid');
});
