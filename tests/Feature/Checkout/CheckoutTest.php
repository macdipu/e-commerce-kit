<?php

use App\Domain\Cart\CartService;
use App\Domain\Cart\Models\CartItem;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\CheckoutException;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Checkout\Models\CheckoutSession;
use App\Domain\Customers\Models\Customer;
use App\Domain\Orders\Events\OrderPlaced;
use App\Domain\Orders\Models\Order;
use App\Domain\Shipping\Models\District;
use App\Domain\Shipping\Models\Thana;
use App\Livewire\Storefront\Checkout;
use App\Livewire\Storefront\ProductPurchase;
use Database\Seeders\LocationSeeder;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(LocationSeeder::class);
    $this->dhaka = District::query()->where('name', 'Dhaka')->first();
    $this->mirpur = Thana::query()->where('district_id', $this->dhaka->id)->where('name', 'Mirpur')->first();
});

function stockedProduct(int $stock = 10, int $price = 50000, array $attrs = []): Product
{
    $p = Product::query()->create(array_merge(['type' => 'simple', 'name' => 'Mustard Oil', 'slug' => 'oil-'.Str::random(5), 'price' => $price, 'status' => 'active', 'published_at' => now()->subDay()], $attrs));
    $p->forceFill(['stock' => $stock])->save();

    return $p;
}

function orderRequest(array $items, array $overrides = []): OrderRequest
{
    return new OrderRequest(...array_merge([
        'checkoutToken' => (string) Str::uuid(),
        'items' => $items,
        'name' => 'Ayesha Rahman',
        'phone' => '01712345678',
        'address' => 'House 1, Road 2',
        'districtId' => District::query()->where('name', 'Dhaka')->value('id'),
        'thanaId' => Thana::query()->where('name', 'Mirpur')->where('district_id', District::query()->where('name', 'Dhaka')->value('id'))->value('id'),
    ], $overrides));
}

it('places a COD order through the checkout page', function () {
    Event::fake([OrderPlaced::class]);
    $product = stockedProduct(10, 85000);

    Livewire::test(ProductPurchase::class, ['productId' => $product->id])->set('quantity', 2)->call('addToCart');

    $component = Livewire::test(Checkout::class)
        ->set('name', 'Ayesha Rahman')
        ->set('phone', '+880 1712-345678')
        ->set('address', 'House 12, Road 5')
        ->set('districtId', $this->dhaka->id)
        ->set('thanaId', $this->mirpur->id)
        ->assertSee('৳1,700')
        ->call('placeOrder')
        ->assertHasNoErrors();

    $order = Order::query()->firstOrFail();
    $component->assertRedirect(route('orders.thanks', ['order' => $order->order_number, 'key' => $order->tracking_key]));

    expect($order->subtotal)->toBe(170000)
        ->and($order->delivery_charge)->toBe(7000)          // inside Dhaka
        ->and($order->total)->toBe(177000)
        ->and($order->shipping_phone)->toBe('01712345678')
        ->and($order->status->value)->toBe('pending')
        ->and($order->order_number)->toMatch('/^HS-[A-Z2-9]{8}$/')
        ->and($product->fresh()->stock)->toBe(8)
        ->and(app(CartService::class)->count())->toBe(0);
    expect(Customer::query()->where('phone', '01712345678')->value('orders_count'))->toBe(1);
    Event::assertDispatched(OrderPlaced::class);
});

it('rejects an invalid phone number', function () {
    $product = stockedProduct();
    Livewire::test(ProductPurchase::class, ['productId' => $product->id])->call('addToCart');

    Livewire::test(Checkout::class)
        ->set('name', 'X Y')->set('phone', '0123')->set('address', 'Somewhere 1')->set('districtId', $this->dhaka->id)
        ->call('placeOrder')
        ->assertHasErrors('phone');

    expect(Order::query()->count())->toBe(0);
});

it('creates only one order when the same checkout is submitted twice', function () {
    $product = stockedProduct(10);
    $request = orderRequest([['product_id' => $product->id, 'variant_id' => null, 'quantity' => 1]]);

    $first = app(PlaceOrder::class)->handle($request);
    $second = app(PlaceOrder::class)->handle($request);

    expect($second->id)->toBe($first->id)
        ->and(Order::query()->count())->toBe(1)
        ->and($product->fresh()->stock)->toBe(9);
});

it('always uses catalog prices, never submitted ones', function () {
    $product = stockedProduct(10, 50000);
    $product->update(['price' => 99000]); // price changed after the customer added it

    $order = app(PlaceOrder::class)->handle(orderRequest([['product_id' => $product->id, 'variant_id' => null, 'quantity' => 1]]));

    expect($order->subtotal)->toBe(99000);
});

it('refuses the order when stock runs out during checkout', function () {
    $product = stockedProduct(1);

    app(PlaceOrder::class)->handle(orderRequest([['product_id' => $product->id, 'variant_id' => null, 'quantity' => 1]], ['phone' => '01811111111']));

    expect(fn () => app(PlaceOrder::class)->handle(orderRequest([['product_id' => $product->id, 'variant_id' => null, 'quantity' => 1]])))
        ->toThrow(CheckoutException::class, 'out of stock');
    expect(Order::query()->count())->toBe(1)
        ->and($product->fresh()->stock)->toBe(0);
});

it('rolls back everything if one line is out of stock', function () {
    $a = stockedProduct(5);
    $b = stockedProduct(0);

    expect(fn () => app(PlaceOrder::class)->handle(orderRequest([
        ['product_id' => $a->id, 'variant_id' => null, 'quantity' => 2],
        ['product_id' => $b->id, 'variant_id' => null, 'quantity' => 1],
    ])))->toThrow(CheckoutException::class);

    expect($a->fresh()->stock)->toBe(5)
        ->and(Order::query()->count())->toBe(0)
        ->and(Customer::query()->count())->toBe(0);
});

it('refuses hidden products even if they are still in the cart', function () {
    $product = stockedProduct(5, 50000, ['status' => 'draft']);

    app(PlaceOrder::class)->handle(orderRequest([['product_id' => $product->id, 'variant_id' => null, 'quantity' => 1]]));
})->throws(CheckoutException::class);

it('blocks blocked customers', function () {
    Customer::query()->create(['phone' => '01712345678'])->forceFill(['is_blocked' => true])->save();
    $product = stockedProduct();

    app(PlaceOrder::class)->handle(orderRequest([['product_id' => $product->id, 'variant_id' => null, 'quantity' => 1]]));
})->throws(CheckoutException::class, 'call us');

it('charges delivery by zone', function (string $district, ?string $thana, int $expected) {
    $product = stockedProduct(10, 50000);
    $order = app(PlaceOrder::class)->handle(orderRequest([['product_id' => $product->id, 'variant_id' => null, 'quantity' => 1]], [
        'districtId' => District::query()->where('name', $district)->value('id'),
        'thanaId' => $thana ? Thana::query()->where('name', $thana)->where('district_id', District::query()->where('name', $district)->value('id'))->value('id') : null,
    ]));

    expect($order->delivery_charge)->toBe($expected);
})->with([
    'Dhaka city' => ['Dhaka', 'Mirpur', 7000],
    'Savar (suburb)' => ['Dhaka', 'Savar', 10000],
    'Gazipur (suburb)' => ['Gazipur', null, 10000],
    'Sylhet (outside)' => ['Sylhet', null, 13000],
]);

it('deducts component stock for fixed bundles', function () {
    $oil = stockedProduct(10);
    $honey = stockedProduct(3);
    $combo = Product::query()->create(['type' => 'bundle', 'name' => 'Combo', 'slug' => 'combo', 'price' => 90000, 'status' => 'active', 'published_at' => now()->subDay(), 'bundle_stock_mode' => 'components']);
    $combo->bundleItems()->create(['component_product_id' => $oil->id, 'quantity' => 2]);
    $combo->bundleItems()->create(['component_product_id' => $honey->id, 'quantity' => 1]);

    app(PlaceOrder::class)->handle(orderRequest([['product_id' => $combo->id, 'variant_id' => null, 'quantity' => 2]]));

    expect($oil->fresh()->stock)->toBe(6)->and($honey->fresh()->stock)->toBe(1);
});

it('records an incomplete checkout when a valid phone is typed, and converts it after ordering', function () {
    $product = stockedProduct();
    Livewire::test(ProductPurchase::class, ['productId' => $product->id])->call('addToCart');

    $component = Livewire::test(Checkout::class)->set('name', 'Karim')->set('phone', '01712345678');

    $session = CheckoutSession::query()->firstOrFail();
    expect($session->status)->toBe('started')
        ->and($session->phone)->toBe('01712345678')
        ->and($session->items)->toHaveCount(1)
        ->and(Order::query()->count())->toBe(0);

    $component->set('address', 'House 9')->set('districtId', $this->dhaka->id)->call('placeOrder')->assertHasNoErrors();

    expect($session->fresh()->status)->toBe('converted')
        ->and($session->fresh()->order_id)->toBe(Order::query()->value('id'));
});

it('keeps the incomplete checkout up to date as name, address and area are filled after the phone', function () {
    $product = stockedProduct();
    Livewire::test(ProductPurchase::class, ['productId' => $product->id])->call('addToCart');

    // Phone first (the page sends it the moment the number is complete), the rest afterwards.
    Livewire::test(Checkout::class)->set('phone', '+880 1712-345678')
        ->set('name', 'Karim')->set('address', 'House 9, Road 2')->set('districtId', $this->dhaka->id);

    $session = CheckoutSession::query()->sole();
    expect($session->phone)->toBe('01712345678')
        ->and($session->name)->toBe('Karim')
        ->and($session->address)->toBe('House 9, Road 2')
        ->and($session->district_id)->toBe($this->dhaka->id);
});

it('sends the phone number from the checkout page as soon as it is complete, without leaving the box', function () {
    $product = stockedProduct();
    Livewire::test(ProductPurchase::class, ['productId' => $product->id])->call('addToCart');

    Livewire::test(Checkout::class)->assertSeeHtml("\$wire.set('phone', \$el.value)");
});

it('does not record incomplete checkouts for invalid phones', function () {
    $product = stockedProduct();
    Livewire::test(ProductPurchase::class, ['productId' => $product->id])->call('addToCart');

    Livewire::test(Checkout::class)->set('phone', '12345');

    expect(CheckoutSession::query()->count())->toBe(0);
});

it('shows the thank-you page only with the secret key', function () {
    $product = stockedProduct();
    $order = app(PlaceOrder::class)->handle(orderRequest([['product_id' => $product->id, 'variant_id' => null, 'quantity' => 1]]));

    $this->get(route('orders.thanks', ['order' => $order->order_number, 'key' => $order->tracking_key]))->assertOk()->assertSee($order->order_number);
    $this->get(route('orders.thanks', ['order' => $order->order_number]))->assertNotFound();
    $this->get(route('orders.thanks', ['order' => $order->order_number, 'key' => 'wrong']))->assertNotFound();
});

it('keeps carts separate per visitor', function () {
    $product = stockedProduct();
    $cart = app(CartService::class);
    $cart->add($product, null, 2);
    $itemId = $cart->lines()->first()->itemId;

    // A different visitor (no cookie) cannot change this line.
    app()->forgetScopedInstances();
    $this->flushSession();
    request()->cookies->remove(CartService::COOKIE);
    $other = new CartService;
    $other->update($itemId, 0);

    expect(CartItem::query()->find($itemId))->not->toBeNull();
});
