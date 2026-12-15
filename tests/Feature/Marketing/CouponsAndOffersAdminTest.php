<?php

use App\Domain\Access\Permission as P;
use App\Domain\Access\Role;
use App\Domain\Cart\CartService;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\CheckoutException;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Landing\Models\LandingPage;
use App\Domain\Promotions\Models\Coupon;
use App\Domain\Promotions\Models\CouponRedemption;
use App\Domain\Promotions\Models\Promotion;
use App\Domain\Promotions\PricingEngine;
use App\Domain\Shipping\Models\District;
use App\Livewire\Admin\Marketing\Coupons;
use App\Livewire\Admin\Marketing\Offers;
use App\Livewire\Storefront\ProductBundles;
use App\Models\User;
use Database\Seeders\LocationSeeder;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(LocationSeeder::class);
    $this->dhakaId = District::query()->where('name', 'Dhaka')->value('id');
    $this->shirt = marketingProduct('Formal shirt', 110000);
    $this->wallet = marketingProduct('Leather wallet', 50000);
});

function marketingProduct(string $name, int $price, int $stock = 30): Product
{
    $p = Product::query()->create(['type' => 'simple', 'name' => $name, 'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)), 'price' => $price, 'status' => 'active', 'published_at' => now()->subDay()]);
    $p->forceFill(['stock' => $stock])->save();

    return $p;
}

function marketingOrder(Product $product, string $phone, ?string $coupon = null)
{
    return app(PlaceOrder::class)->handle(new OrderRequest(checkoutToken: (string) Str::uuid(),
        items: [['product_id' => $product->id, 'variant_id' => null, 'quantity' => 1]],
        name: 'Karim', phone: $phone, address: 'House 2, Road 3', districtId: test()->dhakaId, thanaId: null, couponCode: $coupon));
}

function comboOffer(array $attrs = []): Promotion
{
    return Promotion::query()->create(array_merge([
        'name' => 'Shirt + wallet combo', 'type' => 'combo_price', 'is_active' => true, 'show_on_product_pages' => true,
        'rule' => ['items' => [
            ['product_id' => test()->shirt->id, 'variant_id' => null, 'quantity' => 1],
            ['product_id' => test()->wallet->id, 'variant_id' => null, 'quantity' => 1],
        ], 'price' => 140000],
    ], $attrs));
}

// ---- Coupons --------------------------------------------------------------------

it('opens the coupon form in a popup from the New coupon and Edit buttons, and closes it after saving', function () {
    $page = Livewire::actingAs(staff(Role::Manager))->test(Coupons::class)
        ->assertSee('New coupon')->assertSet('formOpen', false)->assertDontSeeHtml('id="coupon-title"')
        ->call('create')->assertSet('formOpen', true)->assertSeeHtml('id="coupon-title"')->assertSee('Create coupon')
        ->call('cancel')->assertSet('formOpen', false)
        ->call('create')->set('code', 'pop5')->set('type', 'percent')->set('value', '5')
        ->call('save')->assertHasNoErrors()->assertSet('formOpen', false);

    $coupon = Coupon::query()->where('code', 'POP5')->sole();
    $page->call('edit', $coupon->id)->assertSet('formOpen', true)->assertSee('Edit coupon')
        ->set('value', '150')->call('save')->assertHasErrors('value')->assertSet('formOpen', true);
});

it('saves "one use per customer" and the server enforces it per mobile number', function () {
    Livewire::actingAs(staff(Role::Manager))->test(Coupons::class)
        ->assertSet('onePerCustomer', true)
        ->set('code', 'eid10')->set('type', 'percent')->set('value', '10')
        ->set('usageLimit', '200')->set('startsAt', now()->subHour()->format('Y-m-d\TH:i'))->set('endsAt', now()->addMonth()->format('Y-m-d\TH:i'))
        ->call('save')->assertHasNoErrors();

    $coupon = Coupon::query()->where('code', 'EID10')->sole();
    expect($coupon->per_phone_limit)->toBe(1)->and($coupon->usage_limit)->toBe(200)->and($coupon->value)->toBe(1000);

    $first = marketingOrder($this->shirt, '01711111111', 'EID10');
    expect($first->discount_amount)->toBe(11000);

    // Same number written differently: still the same customer.
    expect(fn () => marketingOrder($this->shirt, '+8801711111111', 'EID10'))->toThrow(CheckoutException::class, 'already used');
    expect(marketingOrder($this->shirt, '01722222222', 'EID10')->discount_amount)->toBe(11000);
    expect($coupon->fresh()->used_count)->toBe(2);
});

it('allows repeat use when "one use per customer" is off', function () {
    Livewire::actingAs(staff(Role::Manager))->test(Coupons::class)
        ->set('code', 'LOYAL')->set('type', 'fixed')->set('value', '50')
        ->set('onePerCustomer', false)->set('perPhoneLimit', '')
        ->call('save')->assertHasNoErrors();
    expect(Coupon::query()->where('code', 'LOYAL')->value('per_phone_limit'))->toBeNull();

    marketingOrder($this->wallet, '01733333333', 'LOYAL');
    expect(marketingOrder($this->wallet, '01733333333', 'LOYAL')->discount_amount)->toBe(5000);
});

it('rejects a percentage over 100 and an end before the start', function () {
    Livewire::actingAs(staff(Role::Manager))->test(Coupons::class)
        ->set('code', 'BIG')->set('type', 'percent')->set('value', '150')->call('save')->assertHasErrors('value')
        ->set('value', '10')->set('startsAt', '2026-12-20T10:00')->set('endsAt', '2026-12-19T10:00')->call('save')->assertHasErrors('endsAt');
    expect(Coupon::query()->count())->toBe(0);
});

it('shows stats from real redemptions of this month', function () {
    $coupon = Coupon::query()->create(['code' => 'EID10', 'type' => 'percent', 'value' => 1000, 'is_active' => true]);
    Coupon::query()->create(['code' => 'OLD', 'type' => 'fixed', 'value' => 100, 'is_active' => true, 'ends_at' => now()->subDay()]);
    $used = Coupon::query()->create(['code' => 'GONE', 'type' => 'fixed', 'value' => 100, 'is_active' => true, 'usage_limit' => 1]);
    $used->forceFill(['used_count' => 1])->save();

    marketingOrder($this->shirt, '01711111111', 'EID10');
    marketingOrder($this->shirt, '01722222222', 'EID10');
    // Last month's use does not count.
    CouponRedemption::query()->latest('id')->first()->forceFill(['created_at' => now()->subMonthNoOverflow()->startOfMonth()])->save();

    expect(Coupons::stats())->toBe(['active' => 1, 'used_month' => 1, 'given_month' => 11000]);

    Livewire::actingAs(staff(Role::Manager))->test(Coupons::class)
        ->assertSee('Active codes')->assertSee('Used up')->assertSee('Ended')->assertSee('৳110');
    expect($coupon->fresh()->state())->toBe('active');
});

it('exports coupons as CSV only with the export permission and logs it', function () {
    Coupon::query()->create(['code' => 'EID10', 'type' => 'percent', 'value' => 1000, 'is_active' => true]);

    $user = User::factory()->create();
    $user->givePermissionTo(P::ManageCoupons->value);
    Livewire::actingAs($user)->test(Coupons::class)->assertDontSee('Export')->call('export')->assertForbidden();
    $this->assertDatabaseMissing('audit_logs', ['action' => 'coupon.exported']);

    Livewire::actingAs(staff(Role::Manager))->test(Coupons::class)->call('export')->assertFileDownloaded();
    $this->assertDatabaseHas('audit_logs', ['action' => 'coupon.exported']);
});

// ---- Bundle offers ---------------------------------------------------------------

it('opens the bundle form in a popup from the New bundle and Edit buttons, and closes it after saving', function () {
    $page = Livewire::actingAs(staff(Role::Manager))->test(Offers::class)
        ->assertSet('formOpen', false)->assertDontSeeHtml('id="offer-title"')
        ->call('create')->assertSet('formOpen', true)->assertSeeHtml('id="offer-title"')->assertSee('Save bundle')
        ->call('cancel')->assertSet('formOpen', false)->assertDontSeeHtml('id="offer-title"')
        ->call('create')
        ->set('name', 'Popup pack')
        ->set('items.0.product_id', $this->shirt->id)->set('items.1.product_id', $this->wallet->id)
        ->set('comboPrice', '1400')
        ->call('save')->assertHasNoErrors()->assertSet('formOpen', false);

    $offer = Promotion::query()->where('name', 'Popup pack')->sole();
    $page->call('edit', $offer->id)->assertSet('formOpen', true)->assertSee('Edit bundle')->assertSet('name', 'Popup pack');

    // A wrong value stays in the open popup with its message.
    $page->set('comboPrice', '')->call('save')->assertHasErrors('comboPrice')->assertSet('formOpen', true);
});

it('saves start and end dates, shows the scheduled state and the product-page choice', function () {
    $component = Livewire::actingAs(staff(Role::Manager))->test(Offers::class)
        ->set('name', 'Winter pack')
        ->set('items.0.product_id', $this->shirt->id)
        ->set('items.1.product_id', $this->wallet->id)
        ->set('comboPrice', '1400')
        ->set('startsAt', now()->addDays(5)->format('Y-m-d\TH:i'))
        ->set('endsAt', now()->addDays(20)->format('Y-m-d\TH:i'))
        ->set('showOnProductPages', true)
        ->call('save')->assertHasNoErrors();

    $offer = Promotion::query()->where('name', 'Winter pack')->sole();
    expect($offer->state())->toBe('scheduled')
        ->and($offer->show_on_product_pages)->toBeTrue()
        ->and($offer->starts_at->isFuture())->toBeTrue();
    $component->assertSee('Scheduled')->assertSee('৳1,400')->assertSee('৳1,600');

    // Not running yet: the cart charges the normal price.
    $lines = collect([CartService::price($this->shirt, null, 1), CartService::price($this->wallet, null, 1)]);
    expect(app(PricingEngine::class)->quote($lines)->discountTotal)->toBe(0);
});

it('never shows landing-only or tier offers on product pages', function () {
    $page = LandingPage::query()->create(['title' => 'LP', 'slug' => 'lp-only', 'status' => 'active']);
    Livewire::actingAs(staff(Role::Manager))->test(Offers::class)
        ->set('name', 'Landing combo')
        ->set('items.0.product_id', $this->shirt->id)->set('items.1.product_id', $this->wallet->id)
        ->set('comboPrice', '1400')->set('landingPageId', $page->id)->set('showOnProductPages', true)
        ->call('save')->assertHasNoErrors();
    Livewire::actingAs(staff(Role::Manager))->test(Offers::class)
        ->set('name', 'Tier')->set('type', 'quantity_tier')->set('showOnProductPages', true)
        ->call('save')->assertHasNoErrors();

    expect(Promotion::query()->where('show_on_product_pages', true)->count())->toBe(0);
});

it('shows a running bundle on its product pages and adds it to the cart at the bundle price', function () {
    $offer = comboOffer();

    $this->get($this->shirt->url())->assertOk()->assertSee('Shirt + wallet combo')->assertSee('Add bundle to cart');
    $this->get($this->wallet->url())->assertOk()->assertSee('Shirt + wallet combo');

    Livewire::test(ProductBundles::class, ['productId' => $this->shirt->id])
        ->assertSee('৳1,400')
        ->call('add', $offer->id)
        ->assertDispatched('cart-updated');

    $cart = app(CartService::class);
    expect($cart->count())->toBe(2);
    $quote = app(PricingEngine::class)->quote($cart->lines());
    expect($quote->subtotal)->toBe(160000)->and($quote->discountTotal)->toBe(20000);
});

it('hides bundles that are off, scheduled, not marked for product pages or have a hidden product', function () {
    $off = comboOffer(['name' => 'Off combo', 'is_active' => false]);
    comboOffer(['name' => 'Later combo', 'starts_at' => now()->addDay()]);
    comboOffer(['name' => 'Quiet combo', 'show_on_product_pages' => false]);
    $hiddenProduct = marketingProduct('Secret cap', 30000);
    comboOffer(['name' => 'Cap combo', 'rule' => ['items' => [
        ['product_id' => $this->shirt->id, 'variant_id' => null, 'quantity' => 1],
        ['product_id' => $hiddenProduct->id, 'variant_id' => null, 'quantity' => 1],
    ], 'price' => 100000]]);
    $hiddenProduct->update(['status' => 'draft']);

    $this->get($this->shirt->url())->assertOk()
        ->assertDontSee('Off combo')->assertDontSee('Later combo')->assertDontSee('Quiet combo')->assertDontSee('Cap combo');

    // A tampered request for an offer that is not shown adds nothing.
    Livewire::test(ProductBundles::class, ['productId' => $this->shirt->id])->call('add', $off->id)->assertNotDispatched('cart-updated');
    expect(app(CartService::class)->count())->toBe(0);
});
