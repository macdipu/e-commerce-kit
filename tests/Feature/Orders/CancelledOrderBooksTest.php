<?php

use App\Domain\Access\Role;
use App\Domain\Catalog\Actions\SaveProduct;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\CheckoutException;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderEditor;
use App\Domain\Orders\OrderStatusService;
use App\Domain\Promotions\Models\Coupon;
use App\Domain\Promotions\Models\CouponRedemption;
use App\Domain\Shipping\Models\District;
use App\Domain\Shipping\ParcelWeight;
use Database\Seeders\LocationSeeder;
use Illuminate\Support\Str;

/*
| What a cancelled, returned or edited order does to stock, coupons and "Best selling".
*/

beforeEach(function () {
    $this->seed(LocationSeeder::class);
    $this->dhakaId = District::query()->where('name', 'Dhaka')->value('id');
    $this->honey = Product::query()->create(['type' => 'simple', 'name' => 'Honey', 'slug' => 'honey', 'price' => 50000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $this->honey->forceFill(['stock' => 50])->save();
    $this->place = fn (int $qty = 1, array $extra = [], ?Product $p = null, ?int $variantId = null): Order => app(PlaceOrder::class)->handle(new OrderRequest(...$extra + [
        'checkoutToken' => (string) Str::uuid(),
        'items' => [['product_id' => ($p ?? $this->honey)->id, 'variant_id' => $variantId, 'quantity' => $qty]],
        'name' => 'Books Customer', 'phone' => '01712345678', 'address' => 'House 1, Road 1', 'districtId' => $this->dhakaId, 'thanaId' => null,
    ]));
    $this->move = fn (Order $o, OrderStatus $to) => app(OrderStatusService::class)->transition($o->fresh(), $to, correction: true);
});

it('does not add the units of a removed variation to the product', function () {
    $input = fn (array $variants) => [
        'attributes' => ['type' => 'variable', 'name' => 'Shirt', 'slug' => 'shirt', 'status' => 'active'],
        'options' => [['name' => 'Size', 'values' => ['M', 'L']]], 'variants' => $variants,
    ];
    $m = ['title' => 'M', 'values' => ['M'], 'price' => 50000, 'stock' => 10];
    $shirt = app(SaveProduct::class)->handle(null, $input([$m, ['title' => 'L', 'values' => ['L'], 'price' => 50000, 'stock' => 5]]));
    [$keep, $gone] = $shirt->variants()->orderBy('position')->get()->all();
    $order = ($this->place)(2, p: $shirt, variantId: $gone->id);
    app(SaveProduct::class)->handle($shirt->fresh(), $input([['id' => $keep->id] + $m]));

    ($this->move)($order, OrderStatus::Cancelled);

    expect($shirt->fresh()->stock)->toBe(10)->and($keep->fresh()->stock)->toBe(10);
});

it('gives a one-time coupon back when the order is cancelled and takes it again on re-open', function () {
    $coupon = Coupon::query()->create(['code' => 'ONCE', 'type' => 'fixed', 'value' => 5000, 'per_phone_limit' => 1, 'usage_limit' => 1, 'is_active' => true]);
    $first = ($this->place)(extra: ['couponCode' => 'ONCE']);
    expect($coupon->fresh()->used_count)->toBe(1)
        ->and(fn () => ($this->place)(extra: ['couponCode' => 'ONCE']))->toThrow(CheckoutException::class);

    ($this->move)($first, OrderStatus::Cancelled);
    expect($coupon->fresh()->used_count)->toBe(0)->and(CouponRedemption::query()->count())->toBe(0);
    ($this->move)($first, OrderStatus::Fraud); // still dead: not given back twice
    expect($coupon->fresh()->used_count)->toBe(0);

    ($this->move)($first, OrderStatus::Pending);
    expect($coupon->fresh()->used_count)->toBe(1)
        ->and(CouponRedemption::query()->sole())->order_id->toBe($first->id)->phone->toBe('01712345678')->discount_amount->toBe(5000);

    ($this->move)($first, OrderStatus::Cancelled);
    expect(($this->place)(extra: ['couponCode' => 'ONCE'])->coupon_code)->toBe('ONCE');
});

it('keeps the coupon used when a delivered order comes back', function () {
    $coupon = Coupon::query()->create(['code' => 'ONCE', 'type' => 'fixed', 'value' => 5000, 'per_phone_limit' => 1, 'is_active' => true]);
    $order = ($this->place)(extra: ['couponCode' => 'ONCE']);
    ($this->move)($order, OrderStatus::Returned);

    expect($coupon->fresh()->used_count)->toBe(1);
});

it('counts best sellers in units, without cancelled and returned orders', function () {
    $sold = fn () => $this->honey->fresh()->sold_count;
    $order = ($this->place)(3);
    ($this->place)(2);
    expect($sold())->toBe(5);

    ($this->move)($order, OrderStatus::Cancelled);
    expect($sold())->toBe(2);
    ($this->move)($order, OrderStatus::Returned); // cancelled → returned: already taken off
    expect($sold())->toBe(2);
    ($this->move)($order, OrderStatus::Pending);
    expect($sold())->toBe(5);

    app(OrderEditor::class)->update($order->fresh(),
        [['item_id' => $order->items()->value('id'), 'product_id' => $this->honey->id, 'variant_id' => null, 'quantity' => 1]],
        ['name' => 'Books Customer', 'phone' => '01712345678', 'address' => 'House 1, Road 1', 'district_id' => $this->dhakaId, 'thana_id' => null, 'note' => null],
        $order->delivery_charge, 0, staff(Role::Admin));
    expect($sold())->toBe(3);

    $this->honey->forceFill(['sold_count' => 1])->save(); // an old count, made per order line
    ($this->move)(Order::query()->latest('id')->first(), OrderStatus::Cancelled);
    expect($sold())->toBe(0);
});

it('weighs a parcel by its products', function () {
    $this->honey->update(['weight_grams' => 1200]);
    expect(ParcelWeight::grams(($this->place)(2)))->toBe(2400);

    $this->honey->update(['weight_grams' => null]);
    expect(ParcelWeight::grams(($this->place)(2)))->toBe(1000);

    $this->honey->update(['weight_grams' => 300]);
    $box = app(SaveProduct::class)->handle(null, [
        'attributes' => ['type' => 'bundle', 'name' => 'Box', 'slug' => 'box', 'price' => 90000, 'bundle_stock_mode' => 'components', 'status' => 'active'],
        'bundle_items' => [['product_id' => $this->honey->id, 'quantity' => 4]],
    ]);
    expect(ParcelWeight::grams(($this->place)(2, p: $box)))->toBe(2400);
});
