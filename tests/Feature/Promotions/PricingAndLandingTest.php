<?php

use App\Domain\Access\Role;
use App\Domain\Cart\CartService;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\CheckoutException;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Customers\Models\Customer;
use App\Domain\Landing\Models\LandingPage;
use App\Domain\Orders\Models\Order;
use App\Domain\Promotions\Models\Coupon;
use App\Domain\Promotions\Models\CouponRedemption;
use App\Domain\Promotions\Models\Promotion;
use App\Domain\Promotions\PricingEngine;
use App\Domain\Promotions\Quote;
use App\Domain\Shipping\Models\DeliveryZone;
use App\Domain\Shipping\Models\District;
use App\Livewire\Admin\Landing\Edit as LandingEdit;
use App\Livewire\Storefront\LandingOrder;
use Database\Seeders\LocationSeeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(LocationSeeder::class);
    $this->oil = promoProduct('Oil', 50000);
    $this->honey = promoProduct('Honey', 60000);
    $this->dhakaId = District::query()->where('name', 'Dhaka')->value('id');
});

function promoProduct(string $name, int $price, int $stock = 50): Product
{
    $p = Product::query()->create(['type' => 'simple', 'name' => $name, 'slug' => Str::slug($name).'-'.Str::random(4), 'price' => $price, 'status' => 'active', 'published_at' => now()->subDay()]);
    $p->forceFill(['stock' => $stock])->save();

    return $p;
}

function lines(array $pairs): Collection
{
    return collect($pairs)->map(fn ($pair) => CartService::price($pair[0], null, $pair[1], null, $pair[2] ?? null));
}

function quote(...$args): Quote
{
    return app(PricingEngine::class)->quote(...$args);
}

it('applies a combo price per complete set', function () {
    Promotion::query()->create(['name' => 'Combo', 'type' => 'combo_price', 'is_active' => true, 'rule' => [
        'items' => [['product_id' => $this->oil->id, 'variant_id' => null, 'quantity' => 1], ['product_id' => $this->honey->id, 'variant_id' => null, 'quantity' => 1]],
        'price' => 90000,
    ]]);

    // 2 oil + 1 honey = one set (1100 → 900) + one extra oil at full price
    $q = quote(lines([[$this->oil, 2], [$this->honey, 1]]));

    expect($q->subtotal)->toBe(160000)
        ->and($q->discountTotal)->toBe(20000)
        ->and($q->discounts[0]['label'])->toBe('Combo');
});

it('applies only the best quantity tier', function () {
    Promotion::query()->create(['name' => 'Tier', 'type' => 'quantity_tier', 'is_active' => true, 'rule' => [
        'product_ids' => [$this->oil->id], 'tiers' => [['min_qty' => 2, 'percent_bp' => 500], ['min_qty' => 4, 'percent_bp' => 1000]],
    ]]);

    expect(quote(lines([[$this->oil, 1]]))->discountTotal)->toBe(0)
        ->and(quote(lines([[$this->oil, 3]]))->discountTotal)->toBe(7500)   // 5% of 1500
        ->and(quote(lines([[$this->oil, 4], [$this->honey, 5]]))->discountTotal)->toBe(20000); // 10% of 2000, honey not eligible
});

it('ignores inactive, expired and other-landing offers', function () {
    $rule = ['product_ids' => [], 'tiers' => [['min_qty' => 2, 'percent_bp' => 5000]]];
    Promotion::query()->create(['name' => 'Off', 'type' => 'quantity_tier', 'is_active' => false, 'rule' => $rule]);
    Promotion::query()->create(['name' => 'Expired', 'type' => 'quantity_tier', 'is_active' => true, 'rule' => $rule, 'ends_at' => now()->subDay()]);
    $page = LandingPage::query()->create(['title' => 'P', 'slug' => 'p', 'status' => 'active']);
    Promotion::query()->create(['name' => 'Landing only', 'type' => 'quantity_tier', 'is_active' => true, 'rule' => $rule, 'landing_page_id' => $page->id]);

    expect(quote(lines([[$this->oil, 2]]))->discountTotal)->toBe(0)
        ->and(quote(lines([[$this->oil, 2]]), landingPage: $page)->discountTotal)->toBe(50000);
});

it('validates coupons', function (array $attrs, ?string $expectedError, ?string $phone = null) {
    $usedCount = $attrs['used_count'] ?? 0;
    unset($attrs['used_count']);
    $coupon = Coupon::query()->create(array_merge(['code' => 'SAVE', 'type' => 'fixed', 'value' => 10000, 'is_active' => true], $attrs));
    $coupon->forceFill(['used_count' => $usedCount])->save();
    if ($phone) {
        $customer = Customer::query()->create(['phone' => $phone]);
        $order = (new Order)->forceFill([
            'order_number' => 'HS-TEST0001', 'tracking_key' => 'k', 'checkout_token' => (string) Str::uuid(), 'customer_id' => $customer->id,
            'subtotal' => 1, 'total' => 1, 'shipping_name' => 'x', 'shipping_phone' => $phone, 'shipping_address' => 'x', 'placed_at' => now(),
        ]);
        $order->save();
        (new CouponRedemption)->forceFill(['coupon_id' => $coupon->id, 'order_id' => $order->id, 'phone' => $phone, 'discount_amount' => 100])->save();
    }

    $q = quote(lines([[$this->oil, 1]]), 'save', $phone);

    expect($q->couponError === null ? null : $q->couponError)->toBe($expectedError === null ? null : __($expectedError, ['amount' => '৳500']));
})->with([
    'valid' => [[], null],
    'inactive' => [['is_active' => false], 'This coupon code is not valid.'],
    'expired' => [['ends_at' => now()->subDay()], 'This coupon has expired.'],
    'not started' => [['starts_at' => now()->addDay()], 'This coupon is not active yet.'],
    'used up' => [['usage_limit' => 1, 'used_count' => 1], 'This coupon has been fully used.'],
    'minimum' => [['min_subtotal' => 100000], 'Add :amount more to use this coupon.'],
    'already used by phone' => [['per_phone_limit' => 1], 'You have already used this coupon.', '01712345678'],
]);

it('calculates percent, capped and scoped coupons', function () {
    Coupon::query()->create(['code' => 'P10', 'type' => 'percent', 'value' => 1000, 'is_active' => true]);
    Coupon::query()->create(['code' => 'CAP', 'type' => 'percent', 'value' => 5000, 'max_discount' => 10000, 'is_active' => true]);
    Coupon::query()->create(['code' => 'HONEY', 'type' => 'percent', 'value' => 5000, 'product_ids' => [$this->honey->id], 'is_active' => true]);
    Coupon::query()->create(['code' => 'SHIP', 'type' => 'free_delivery', 'value' => 0, 'is_active' => true]);
    $zone = DeliveryZone::query()->first();
    $cart = lines([[$this->oil, 2], [$this->honey, 1]]); // 1000 + 600

    expect(quote($cart, 'P10')->discountTotal)->toBe(16000)
        ->and(quote($cart, 'CAP')->discountTotal)->toBe(10000)
        ->and(quote($cart, 'HONEY')->discountTotal)->toBe(30000)
        ->and(quote(lines([[$this->oil, 1]]), 'HONEY')->couponError)->not->toBeNull()
        ->and(quote($cart, 'SHIP', zone: $zone)->deliveryCharge)->toBe(0);
});

it('records coupon use on the order and enforces the usage limit', function () {
    $coupon = Coupon::query()->create(['code' => 'ONCE', 'type' => 'fixed', 'value' => 5000, 'usage_limit' => 1, 'is_active' => true]);
    $request = fn ($phone) => new OrderRequest(checkoutToken: (string) Str::uuid(), items: [['product_id' => $this->oil->id, 'variant_id' => null, 'quantity' => 1]],
        name: 'A', phone: $phone, address: 'Somewhere', districtId: $this->dhakaId, thanaId: null, couponCode: 'once');

    $order = app(PlaceOrder::class)->handle($request('01711111111'));

    expect($order->discount_amount)->toBe(5000)
        ->and($order->coupon_code)->toBe('ONCE')
        ->and($order->total)->toBe(50000 - 5000 + 7000)
        ->and($coupon->fresh()->used_count)->toBe(1);
    $this->assertDatabaseHas('coupon_redemptions', ['coupon_id' => $coupon->id, 'order_id' => $order->id, 'discount_amount' => 5000]);

    expect(fn () => app(PlaceOrder::class)->handle($request('01722222222')))->toThrow(CheckoutException::class, 'fully used');
});

it('applies a coupon to a fixed bundle', function () {
    $combo = Product::query()->create(['type' => 'bundle', 'name' => 'Combo', 'slug' => 'combo', 'price' => 100000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $combo->bundleItems()->create(['component_product_id' => $this->oil->id, 'quantity' => 1]);
    $combo->bundleItems()->create(['component_product_id' => $this->honey->id, 'quantity' => 1]);
    Coupon::query()->create(['code' => 'COMBO10', 'type' => 'percent', 'value' => 1000, 'product_ids' => [$combo->id], 'is_active' => true]);

    $order = app(PlaceOrder::class)->handle(new OrderRequest(checkoutToken: (string) Str::uuid(), items: [['product_id' => $combo->id, 'variant_id' => null, 'quantity' => 1]],
        name: 'A', phone: '01712345678', address: 'X road', districtId: $this->dhakaId, thanaId: null, couponCode: 'COMBO10'));

    expect($order->discount_amount)->toBe(10000)
        ->and($this->oil->fresh()->stock)->toBe(49)
        ->and($this->honey->fresh()->stock)->toBe(49);
});

it('places a multi-product landing order with offer prices and free delivery', function () {
    $page = LandingPage::query()->create(['title' => 'Offer', 'slug' => 'offer', 'status' => 'active', 'settings' => ['free_delivery' => true]]);
    $oilOffer = $page->products()->create(['product_id' => $this->oil->id, 'offer_price' => 40000, 'default_quantity' => 1, 'is_preselected' => true]);
    $honeyOffer = $page->products()->create(['product_id' => $this->honey->id, 'default_quantity' => 1]);

    Livewire::test(LandingOrder::class, ['pageId' => $page->id])
        ->assertSet("quantities.{$oilOffer->id}", 1)
        ->call('increment', $oilOffer->id)
        ->call('increment', $honeyOffer->id)
        ->set('name', 'Landing Buyer')
        ->set('phone', '01812345678')
        ->set('address', 'House 5')
        ->set('districtId', $this->dhakaId)
        ->call('placeOrder')
        ->assertHasNoErrors();

    $order = Order::query()->with('items')->firstOrFail();
    expect($order->source)->toBe('landing')
        ->and($order->landing_page_id)->toBe($page->id)
        ->and($order->subtotal)->toBe(2 * 40000 + 60000)
        ->and($order->delivery_charge)->toBe(0)
        ->and($order->items->firstWhere('product_id', $this->oil->id)->unit_price)->toBe(40000);
});

it('does not apply offer prices of draft landing pages', function () {
    $page = LandingPage::query()->create(['title' => 'Draft', 'slug' => 'draft', 'status' => 'draft']);
    $page->products()->create(['product_id' => $this->oil->id, 'offer_price' => 100]);

    $order = app(PlaceOrder::class)->handle(new OrderRequest(checkoutToken: (string) Str::uuid(),
        items: [['product_id' => $this->oil->id, 'variant_id' => null, 'quantity' => 1, 'landing_page_id' => $page->id]],
        name: 'A', phone: '01712345678', address: 'X road', districtId: $this->dhakaId, thanaId: null, landingPageId: $page->id));

    expect($order->subtotal)->toBe(50000);
});

it('ignores tampered quantities for products not on the landing page', function () {
    $page = LandingPage::query()->create(['title' => 'Offer', 'slug' => 'offer2', 'status' => 'active']);
    $page->products()->create(['product_id' => $this->oil->id, 'offer_price' => 40000, 'default_quantity' => 1, 'is_preselected' => true]);

    $form = Livewire::test(LandingOrder::class, ['pageId' => $page->id])
        ->set('quantities.999999', 5)
        ->set('name', 'A B')->set('phone', '01812345678')->set('address', 'House 5')->set('districtId', $this->dhakaId)
        ->call('placeOrder');

    // A product that is not on the page is dropped and the shopper is asked to look again
    // (the same happens when the owner takes a product off the page while it is open).
    expect(Order::query()->count())->toBe(0)
        ->and($form->get('quantities'))->not->toHaveKey(999999);

    $form->call('placeOrder');
    expect(Order::query()->firstOrFail()->items()->count())->toBe(1);
});

it('shows live landing pages and hides drafts from the public', function () {
    LandingPage::query()->create(['title' => 'Live page', 'slug' => 'live', 'status' => 'active'])->sections()->create(['type' => 'hero', 'data' => ['heading' => 'Big offer <script>x</script>'], 'position' => 0]);
    LandingPage::query()->create(['title' => 'Draft page', 'slug' => 'hidden', 'status' => 'draft']);

    $this->get('/landing/live')->assertOk()->assertSee('Big offer')->assertDontSee('<script>x</script>', false);
    expect(LandingPage::query()->where('slug', 'live')->value('views'))->toBe(1);
    $this->get('/landing/hidden')->assertNotFound();
    $this->actingAs(staff(Role::Manager))->get('/landing/hidden?preview=1')->assertOk()->assertSee('Preview');
});

it('sanitises rich text and rejects foreign image paths in sections', function () {
    $page = LandingPage::query()->create(['title' => 'X', 'slug' => 'x', 'status' => 'draft']);

    Livewire::actingAs(staff(Role::Manager))->test(LandingEdit::class, ['landingPage' => $page])
        ->call('addSection', 'rich_text')
        ->set('sections.0.data.html', '<p>Hello</p><img src=x onerror=alert(1)>')
        ->call('addSection', 'hero')
        ->set('sections.1.data.heading', 'Hi')
        ->set('sections.1.data.image', '../../.env')
        ->call('save')
        ->assertHasErrors('sections.1.data.image');

    Livewire::actingAs(staff(Role::Manager))->test(LandingEdit::class, ['landingPage' => $page])
        ->call('addSection', 'rich_text')
        ->set('sections.0.data.html', '<p>Hello</p><img src=x onerror=alert(1)>')
        ->call('save')
        ->assertHasNoErrors();

    expect($page->sections()->first()->data['html'])->toContain('Hello')->not->toContain('onerror');
});

it('restricts marketing admin to permitted roles', function () {
    $this->actingAs(staff(Role::Sales))->get(adminUrl('landing-pages'))->assertForbidden();
    $this->actingAs(staff(Role::Moderator))->get(adminUrl('coupons'))->assertForbidden();
    $this->actingAs(staff(Role::Manager))->get(adminUrl('offers'))->assertOk();
});
