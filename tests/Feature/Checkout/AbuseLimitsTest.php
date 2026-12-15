<?php

use App\Domain\Access\Role;
use App\Domain\Cart\Models\CartItem;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductAlert;
use App\Domain\Catalog\Services\InventoryService;
use App\Domain\Catalog\Services\ProductAlerts;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\CheckoutException;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Checkout\OrderLimits;
use App\Domain\Landing\Models\LandingPage;
use App\Domain\Messaging\Models\SmsMessage;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderStatusService;
use App\Domain\Promotions\Models\Coupon;
use App\Domain\Shipping\Models\District;
use App\Livewire\Storefront\Checkout;
use App\Livewire\Storefront\LandingOrder;
use App\Livewire\Storefront\ProductPurchase;
use Database\Seeders\LocationSeeder;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

/*
| Limits that stop a script from abusing the public order and sign-up forms:
| SMS pumping, waitlist spam, pre-order overselling, "cash on delivery off"
| being ignored, and coupon guessing.
*/

beforeEach(function () {
    $this->seed(LocationSeeder::class);
    $this->dhakaId = District::query()->where('name', 'Dhaka')->value('id');
});

function abuseProduct(int $stock = 10, array $attrs = []): Product
{
    $p = Product::query()->create(array_merge(['type' => 'simple', 'name' => 'Black Seed Oil', 'slug' => 'seed-'.strtolower(Str::random(6)), 'price' => 50000, 'status' => 'active', 'published_at' => now()->subDay()], $attrs));
    $p->forceFill(['stock' => $stock])->save();

    return $p;
}

function abuseRequest(array $items, array $overrides = []): OrderRequest
{
    return new OrderRequest(...array_merge([
        'checkoutToken' => (string) Str::uuid(),
        'items' => $items,
        'name' => 'Ayesha Rahman',
        'phone' => '01712345678',
        'address' => 'House 1, Road 2',
        'districtId' => District::query()->where('name', 'Dhaka')->value('id'),
        'thanaId' => null,
    ], $overrides));
}

function abuseItem(Product $product, int $quantity = 1): array
{
    return ['product_id' => $product->id, 'variant_id' => null, 'quantity' => $quantity];
}

/* ---------- Finding 1: order SMS pumping ---------- */

it('stops taking orders from one connection after the hourly limit', function () {
    $product = abuseProduct();
    Livewire::test(ProductPurchase::class, ['productId' => $product->id])->call('addToCart');
    foreach (range(1, OrderLimits::DEFAULTS['per_ip_hour']) as $i) {
        OrderLimits::reserveForIp('127.0.0.1');
    }

    Livewire::test(Checkout::class)
        ->set('name', 'Ayesha Rahman')->set('phone', '01712345678')->set('address', 'House 12, Road 5')->set('districtId', $this->dhakaId)
        ->call('placeOrder')
        ->assertSet('error', OrderLimits::message());

    expect(Order::query()->count())->toBe(0);
});

it('stops taking orders from one connection after the daily limit', function () {
    foreach (range(1, OrderLimits::DEFAULTS['per_ip_day']) as $i) {
        RateLimiter::hit('orders-day:127.0.0.1', 86400);
    }

    expect(OrderLimits::ipLimitReached('127.0.0.1'))->toBeTrue()
        ->and(OrderLimits::reserveForIp('127.0.0.1'))->toBeFalse()
        ->and(OrderLimits::ipLimitReached('198.51.100.9'))->toBeFalse();
});

it('does not count an order that could not be placed against the connection', function () {
    $product = abuseProduct(1);
    Livewire::test(ProductPurchase::class, ['productId' => $product->id])->call('addToCart');
    $product->forceFill(['stock' => 0])->save(); // sold out while the shopper filled in the form

    Livewire::test(Checkout::class)
        ->set('name', 'Ayesha Rahman')->set('phone', '01712345678')->set('address', 'House 12, Road 5')->set('districtId', $this->dhakaId)
        ->call('placeOrder');

    expect(Order::query()->count())->toBe(0)
        ->and((int) RateLimiter::attempts('orders-hour:127.0.0.1'))->toBe(0);
});

it('limits how many orders one mobile number can place in a day', function () {
    $product = abuseProduct(20);
    foreach (range(1, OrderLimits::DEFAULTS['per_phone_day']) as $i) {
        $last = app(PlaceOrder::class)->handle(abuseRequest([abuseItem($product)]));
    }

    expect(OrderLimits::phoneLimitReached('01712345678'))->toBeTrue()
        ->and(OrderLimits::phoneLimitReached('01712345678', $last->checkout_token))->toBeFalse() // the same order submitted twice
        ->and(OrderLimits::phoneLimitReached('01812345678'))->toBeFalse();

    Livewire::test(ProductPurchase::class, ['productId' => $product->id])->call('addToCart');
    Livewire::test(Checkout::class)
        ->set('name', 'Ayesha Rahman')->set('phone', '+880 1712-345678')->set('address', 'House 12, Road 5')->set('districtId', $this->dhakaId)
        ->call('placeOrder')
        ->assertSet('error', OrderLimits::message());

    expect(Order::query()->count())->toBe(OrderLimits::DEFAULTS['per_phone_day']);
});

it('does not count orders created by staff toward the per-number limit', function () {
    $product = abuseProduct(20);
    $staffId = staff(Role::Admin)->id;
    foreach (range(1, OrderLimits::DEFAULTS['per_phone_day'] + 1) as $i) {
        app(PlaceOrder::class)->handle(abuseRequest([abuseItem($product)], ['createdBy' => $staffId, 'source' => 'phone']));
    }

    expect(Order::query()->count())->toBe(OrderLimits::DEFAULTS['per_phone_day'] + 1)
        ->and(OrderLimits::phoneLimitReached('01712345678'))->toBeFalse();
});

it('sends at most three "order placed" SMS to one number per day', function () {
    $product = abuseProduct(20);
    foreach (range(1, 4) as $i) {
        app(PlaceOrder::class)->handle(abuseRequest([abuseItem($product)], ['phone' => '01712345675']));
    }

    expect(Order::query()->count())->toBe(4)
        ->and(SmsMessage::query()->where('event', 'order_placed')->where('phone', '01712345675')->count())->toBe(3);
});

it('stops automatic customer SMS at the shop-wide daily limit', function () {
    settings()->set('sms.daily_limit', 2);
    $product = abuseProduct(20);
    foreach (['01712345675', '01812345675', '01912345675'] as $phone) {
        app(PlaceOrder::class)->handle(abuseRequest([abuseItem($product)], ['phone' => $phone]));
    }

    expect(Order::query()->count())->toBe(3)
        ->and(SmsMessage::query()->where('event', 'order_placed')->count())->toBe(2);
});

/* ---------- Finding 2: back-in-stock and waitlist sign-ups ---------- */

it('refuses a back-in-stock sign-up for a product that can be ordered', function () {
    $product = abuseProduct(5);

    Livewire::test(ProductPurchase::class, ['productId' => $product->id])
        ->set('alertPhone', '01812345678')->call('joinAlert')
        ->assertHasErrors('alertPhone');

    expect(ProductAlert::query()->count())->toBe(0);
});

it('limits waiting sign-ups per mobile number', function () {
    $alerts = app(ProductAlerts::class);
    $first = null;
    foreach (range(1, ProductAlerts::MAX_PER_PHONE) as $i) {
        $product = abuseProduct(0);
        $first ??= $product;
        $alerts->subscribe($product, '01812345678', ProductAlert::BACK_IN_STOCK);
    }

    // Asking again for a product already on the list is fine; a new product is refused.
    $alerts->subscribe($first, '01812345678', ProductAlert::BACK_IN_STOCK);
    expect(fn () => $alerts->subscribe(abuseProduct(0), '01812345678', ProductAlert::BACK_IN_STOCK))
        ->toThrow(InvalidArgumentException::class);
    expect(ProductAlert::query()->count())->toBe(ProductAlerts::MAX_PER_PHONE);
});

it('limits sign-ups from one connection per day', function () {
    $product = abuseProduct(0);
    foreach (range(1, ProductAlerts::MAX_PER_IP_DAY) as $i) {
        ProductAlerts::allowSignUpFrom('127.0.0.1');
    }

    Livewire::test(ProductPurchase::class, ['productId' => $product->id])
        ->set('alertPhone', '01812345678')->call('joinAlert')
        ->assertHasErrors('alertPhone');

    expect(ProductAlert::query()->count())->toBe(0);
});

it('does not text the waiting list when stock returns from a cancelled order, only on a real restock', function () {
    $product = abuseProduct(1);
    ProductAlert::query()->create(['product_id' => $product->id, 'kind' => ProductAlert::BACK_IN_STOCK, 'phone' => '01812345678']);

    $order = app(PlaceOrder::class)->handle(abuseRequest([abuseItem($product)]));
    expect($product->fresh()->stock)->toBe(0);
    app(OrderStatusService::class)->transition($order, OrderStatus::Cancelled);

    expect($product->fresh()->stock)->toBe(1)
        ->and(SmsMessage::query()->where('event', 'back_in_stock')->count())->toBe(0)
        ->and(ProductAlert::query()->sole()->notified_at)->toBeNull();

    app(InventoryService::class)->adjust($product, null, 3, 'restock');

    expect(SmsMessage::query()->where('event', 'back_in_stock')->sole()->phone)->toBe('01812345678')
        ->and(ProductAlert::query()->sole()->notified_at)->not->toBeNull();
});

it('keeps the rest of the waiting list for later when the daily SMS limit is reached', function () {
    settings()->set('sms.daily_limit', 1);
    $product = abuseProduct(0);
    ProductAlert::query()->create(['product_id' => $product->id, 'kind' => ProductAlert::BACK_IN_STOCK, 'phone' => '01812345678']);
    ProductAlert::query()->create(['product_id' => $product->id, 'kind' => ProductAlert::BACK_IN_STOCK, 'phone' => '01912345678']);

    app(InventoryService::class)->adjust($product, null, 5, 'restock');

    expect(SmsMessage::query()->where('event', 'back_in_stock')->count())->toBe(1)
        ->and(ProductAlert::query()->whereNull('notified_at')->count())->toBe(1);

    // Next run with room again: the person who was left waiting is told.
    settings()->set('sms.daily_limit', 10);
    app(ProductAlerts::class)->notify($product->fresh());

    expect(SmsMessage::query()->where('event', 'back_in_stock')->count())->toBe(2)
        ->and(ProductAlert::query()->whereNull('notified_at')->count())->toBe(0);
});

/* ---------- Finding 3: pre-order oversell ---------- */

it('does not let a pre-order product in the cart oversell a normal product', function () {
    $preorder = abuseProduct(0, ['preorder_mode' => 'preorder', 'preorder_advance_percent' => 50]);
    $normal = abuseProduct(1);

    expect(fn () => app(PlaceOrder::class)->handle(abuseRequest([abuseItem($preorder), abuseItem($normal, 5)])))
        ->toThrow(CheckoutException::class, 'Only 1 of');

    expect(Order::query()->count())->toBe(0)
        ->and($normal->fresh()->stock)->toBe(1)
        ->and($preorder->fresh()->stock)->toBe(0);
});

it('still takes a pre-order together with a normal product that is in stock', function () {
    $preorder = abuseProduct(0, ['preorder_mode' => 'preorder', 'preorder_advance_percent' => 50]);
    $normal = abuseProduct(5);

    $order = app(PlaceOrder::class)->handle(abuseRequest([abuseItem($preorder, 2), abuseItem($normal, 2)]));

    expect($order->is_preorder)->toBeTrue()
        ->and($preorder->fresh()->stock)->toBe(-2)
        ->and($normal->fresh()->stock)->toBe(3);
});

it('does not raise a quantity above the stock from the checkout page', function () {
    $product = abuseProduct(2);
    Livewire::test(ProductPurchase::class, ['productId' => $product->id])->set('quantity', 2)->call('addToCart');
    $itemId = CartItem::query()->sole()->id;

    Livewire::test(Checkout::class)->call('changeQuantity', $itemId, 1);
    expect(CartItem::query()->sole()->quantity)->toBe(2);

    Livewire::test(Checkout::class)->call('changeQuantity', $itemId, -1);
    expect(CartItem::query()->sole()->quantity)->toBe(1);
});

it('cancels a pre-order whose advance was never paid and gives the units back', function () {
    $product = abuseProduct(0, ['preorder_mode' => 'preorder', 'preorder_advance_percent' => 50]);
    $order = app(PlaceOrder::class)->handle(abuseRequest([abuseItem($product, 2)]));
    expect($order->status)->toBe(OrderStatus::PaymentPending)->and($product->fresh()->stock)->toBe(-2);

    $this->travel(25)->hours();
    $this->artisan('hellosquare:reconcile-payments')->assertSuccessful();

    expect($order->fresh()->status)->toBe(OrderStatus::Cancelled)
        ->and($product->fresh()->stock)->toBe(0);
});

/* ---------- Finding 4: cash on delivery switched off ---------- */

it('makes a landing-page order wait for online payment when cash on delivery is off', function () {
    settings()->set('payments.cod_enabled', false);
    $product = abuseProduct(10);
    $page = LandingPage::query()->create(['title' => 'Offer', 'slug' => 'cod-off-offer', 'status' => 'active']);
    $page->products()->create(['product_id' => $product->id, 'default_quantity' => 1, 'is_preselected' => true]);

    $component = Livewire::test(LandingOrder::class, ['pageId' => $page->id])
        ->set('name', 'Landing Buyer')->set('phone', '01812345678')->set('address', 'House 5')->set('districtId', $this->dhakaId)
        ->call('placeOrder')
        ->assertHasNoErrors();

    // Straight to the online payment (the demo gateway here), like the main checkout.
    $order = Order::query()->sole();
    $payment = $order->payments()->sole();
    $component->assertRedirect(route('payments.mock', $payment->attempt_id));
    expect($order->status)->toBe(OrderStatus::PaymentPending)
        ->and($order->history()->value('note'))->toContain('waiting for online payment');
});

it('still lets staff create a cash-on-delivery order when it is off for shoppers', function () {
    settings()->set('payments.cod_enabled', false);
    $product = abuseProduct(10);

    $order = app(PlaceOrder::class)->handle(abuseRequest([abuseItem($product)], ['createdBy' => staff(Role::Admin)->id, 'source' => 'phone']));

    expect($order->status)->toBe(OrderStatus::Pending);
});

it('refuses a shopper order when cash on delivery is off and no online payment is set up', function () {
    settings()->set('payments.cod_enabled', false);
    settings()->set('payments.mock_enabled', false);
    $product = abuseProduct(10);

    expect(fn () => app(PlaceOrder::class)->handle(abuseRequest([abuseItem($product)])))
        ->toThrow(CheckoutException::class, 'call us');
    expect(Order::query()->count())->toBe(0)->and($product->fresh()->stock)->toBe(10);
});

/* ---------- Finding 5a: coupon guessing ---------- */

it('does not let the browser set the applied coupon directly', function () {
    $product = abuseProduct();
    Livewire::test(ProductPurchase::class, ['productId' => $product->id])->call('addToCart');

    expect(fn () => Livewire::test(Checkout::class)->set('couponCode', 'GUESS1'))
        ->toThrow(CannotUpdateLockedPropertyException::class);
});

it('still applies a coupon typed in the coupon box', function () {
    Coupon::query()->create(['code' => 'SAVE50', 'type' => 'fixed', 'value' => 5000, 'is_active' => true]);
    $product = abuseProduct();
    Livewire::test(ProductPurchase::class, ['productId' => $product->id])->call('addToCart');

    Livewire::test(Checkout::class)
        ->set('couponInput', 'save50')->call('applyCoupon')
        ->assertSet('couponCode', 'SAVE50');
});
