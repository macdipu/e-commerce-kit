<?php

use App\Domain\Access\Role;
use App\Domain\Cart\CartService;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Promotions\Models\Coupon;
use App\Domain\Promotions\PricingEngine;
use App\Domain\Shipping\DeliveryCalculator;
use App\Domain\Shipping\Models\DeliveryZone;
use App\Domain\Shipping\Models\District;
use App\Livewire\Admin\Orders\Create as AdminCreateOrder;
use Database\Seeders\LocationSeeder;
use Illuminate\Support\Str;
use Livewire\Livewire;

/*
| Per-product delivery charge (Admin → Products → Delivery charge):
| shop default / free / fixed, applied on the server for checkout, landing pages and admin orders.
*/

beforeEach(function () {
    $this->seed(LocationSeeder::class);
    $this->dhakaId = District::query()->where('name', 'Dhaka')->value('id');
    $this->zone = app(DeliveryCalculator::class)->zoneFor($this->dhakaId, null);
});

function shipProduct(string $name, string $mode = 'default', ?int $fixed = null, int $price = 50000): Product
{
    $p = Product::query()->create([
        'type' => 'simple', 'name' => $name, 'slug' => Str::slug($name).'-'.Str::random(4), 'price' => $price,
        'status' => 'active', 'published_at' => now()->subDay(), 'delivery_charge_mode' => $mode, 'delivery_charge' => $fixed,
    ]);
    $p->forceFill(['stock' => 50])->save();

    return $p;
}

function shipQuote(array $products, ?DeliveryZone $zone, ?string $coupon = null)
{
    $lines = collect($products)->map(fn (Product $p) => CartService::price($p, null, 1));

    return app(PricingEngine::class)->quote($lines, $coupon, null, $zone);
}

it('uses the area charge for products on the shop default', function () {
    $normal = shipProduct('Normal Oil');

    expect(shipQuote([$normal], $this->zone)->deliveryCharge)->toBe($this->zone->charge)
        ->and(shipQuote([$normal], null)->deliveryCharge)->toBeNull(); // address not known yet
});

it('ships free-delivery products free, but not when a normal product is in the same order', function () {
    $free = shipProduct('Free Honey', 'free');
    $normal = shipProduct('Normal Oil');

    expect(shipQuote([$free], $this->zone)->deliveryCharge)->toBe(0)
        ->and(shipQuote([$free], null)->deliveryCharge)->toBe(0)
        ->and(shipQuote([$free, $normal], $this->zone)->deliveryCharge)->toBe($this->zone->charge);
});

it('charges a fixed-charge product the same everywhere and the highest charge once per order', function () {
    $fixed = shipProduct('Heavy Chair', 'fixed', 25000);
    $small = shipProduct('Small Fixed', 'fixed', 3000);
    $normal = shipProduct('Normal Oil');
    $outside = DeliveryZone::query()->where('id', '!=', $this->zone->id)->orderByDesc('charge')->first();

    expect(shipQuote([$fixed], $this->zone)->deliveryCharge)->toBe(25000)
        ->and(shipQuote([$fixed], $outside)->deliveryCharge)->toBe(25000)
        ->and(shipQuote([$fixed], null)->deliveryCharge)->toBe(25000)
        ->and(shipQuote([$fixed, $normal], $this->zone)->deliveryCharge)->toBe(25000)
        ->and(shipQuote([$small, $normal], $this->zone)->deliveryCharge)->toBe(max(3000, $this->zone->charge));
});

it('lets a free-delivery coupon override a fixed product charge', function () {
    Coupon::query()->create(['code' => 'SHIPFREE', 'type' => 'free_delivery', 'value' => 0, 'is_active' => true]);
    $fixed = shipProduct('Heavy Chair', 'fixed', 25000);

    expect(shipQuote([$fixed], $this->zone, 'SHIPFREE')->deliveryCharge)->toBe(0);
});

it('stores the product delivery charge on a placed order (server-side, not from the browser)', function () {
    $fixed = shipProduct('Heavy Chair', 'fixed', 25000, 100000);

    $order = app(PlaceOrder::class)->handle(new OrderRequest(
        checkoutToken: (string) Str::uuid(), items: [['product_id' => $fixed->id, 'variant_id' => null, 'quantity' => 1]],
        name: 'Rahim', phone: '01711222333', address: 'House 1, Road 2', districtId: $this->dhakaId, thanaId: null,
    ));

    expect($order->delivery_charge)->toBe(25000)->and($order->total)->toBe(100000 + 25000);

    $free = shipProduct('Free Honey', 'free', null, 60000);
    $order = app(PlaceOrder::class)->handle(new OrderRequest(
        checkoutToken: (string) Str::uuid(), items: [['product_id' => $free->id, 'variant_id' => null, 'quantity' => 2]],
        name: 'Karim', phone: '01711222444', address: 'House 1, Road 2', districtId: $this->dhakaId, thanaId: null,
    ));
    expect($order->delivery_charge)->toBe(0)->and($order->total)->toBe(120000);
});

it('shows the product delivery charge when staff create an order', function () {
    $fixed = shipProduct('Heavy Chair', 'fixed', 25000);

    $page = Livewire::actingAs(staff(Role::Manager))->test(AdminCreateOrder::class)
        ->call('addItem', $fixed->id)
        ->set('districtId', $this->dhakaId);

    expect($page->viewData('delivery'))->toBe(25000);
});
