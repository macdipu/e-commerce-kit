<?php

// Product page options (Settings → Storefront → Product page): buy buttons and blocks on/off.

use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Product;
use App\Domain\Content\ProductPageOptions;
use App\Livewire\Admin\Settings\Storefront;
use App\Livewire\Storefront\ProductPurchase;
use Livewire\Livewire;

function optionsProduct(): Product
{
    return Product::query()->forceCreate(['type' => 'simple', 'name' => 'Mustard Oil', 'slug' => 'mustard-oil', 'price' => 30000,
        'status' => 'active', 'published_at' => now()->subDay(), 'track_stock' => true, 'stock' => 10]);
}

it('shows both buy buttons, the order buttons and every tab by default', function () {
    settings()->setMany('business', ['phone' => '01711111111', 'whatsapp' => '01711111111']);
    $p = optionsProduct();

    $this->get('/products/'.$p->slug)->assertOk()
        ->assertSee('Customer Reviews (', false)->assertSee('Questions (', false);
    Livewire::test(ProductPurchase::class, ['productId' => $p->id])
        ->assertSee('Add to cart')->assertSee('Buy now')->assertSee('Order On WhatsApp')->assertSee('Call For Order');
});

it('shows only the buy buttons the owner chose', function () {
    $p = optionsProduct();

    settings()->set('storefront.buy_buttons', 'buy');
    Livewire::test(ProductPurchase::class, ['productId' => $p->id])->assertDontSee('Add to cart')->assertSee('Buy now');

    settings()->set('storefront.buy_buttons', 'cart');
    Livewire::test(ProductPurchase::class, ['productId' => $p->id])->assertSee('Add to cart')->assertDontSee('Buy now');

    // A broken saved value falls back to both.
    settings()->set('storefront.buy_buttons', ['nonsense']);
    expect(ProductPageOptions::buttons())->toBe('both');
    Livewire::test(ProductPurchase::class, ['productId' => $p->id])->assertSee('Add to cart')->assertSee('Buy now');
});

it('leaves out the blocks the owner switched off', function () {
    settings()->setMany('business', ['phone' => '01711111111', 'whatsapp' => '01711111111']);
    settings()->setMany('storefront', ['product_reviews' => false, 'product_questions' => false, 'product_order_whatsapp' => false, 'product_order_call' => false, 'product_related' => false]);
    $p = optionsProduct();

    $this->get('/products/'.$p->slug)->assertOk()
        ->assertDontSee('Customer Reviews (', false)->assertDontSee('Questions (', false)
        ->assertViewHas('related', fn ($r) => $r->isEmpty());
    Livewire::test(ProductPurchase::class, ['productId' => $p->id])
        ->assertDontSee('Order On WhatsApp')->assertDontSee('Call For Order')->assertSee('Buy now');
});

it('saves the product page options and rejects an unknown button choice', function () {
    Livewire::actingAs(staff(Role::Admin))->test(Storefront::class)
        ->assertSet('buyButtons', 'both')->assertSet('productParts.reviews', true)
        ->set('buyButtons', 'buy')->set('productParts.related', false)
        ->call('save')->assertHasNoErrors();

    expect(ProductPageOptions::buttons())->toBe('buy')
        ->and(ProductPageOptions::shows('related'))->toBeFalse()
        ->and(ProductPageOptions::shows('reviews'))->toBeTrue()
        ->and(ProductPageOptions::shows('not-a-part'))->toBeFalse();

    Livewire::actingAs(staff(Role::Admin))->test(Storefront::class)
        ->set('buyButtons', 'everything')->call('save')->assertHasErrors(['buyButtons']);
    expect(ProductPageOptions::buttons())->toBe('buy');
});
