<?php

use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Finance\ProfitReport;
use App\Domain\Finance\Vat;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderStatusService;
use App\Domain\Printing\PrintableOrder;
use App\Livewire\Admin\Finance\Profit;
use App\Livewire\Admin\Settings\Business;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Livewire\Livewire;

/* | VAT that is already inside the prices. */

beforeEach(function () {
    settings()->set('checkout.require_district', false);
    settings()->set('modules.vat', true);
    settings()->set('vat.rate', 1500);
    $this->make = function (string $name, int $price, ?int $rate = null): Product {
        $product = Product::query()->create(['type' => 'simple', 'name' => $name, 'slug' => Str::slug($name), 'price' => $price, 'cost_price' => 1000, 'track_stock' => false, 'status' => 'active', 'published_at' => now()->subDay()]);
        $product->forceFill(['vat_rate' => $rate])->save();

        return $product->fresh();
    };
    $this->soap = ($this->make)('Soap', 11500);          // the shop's 15%: ৳15 of ৳115
    $this->book = ($this->make)('Book', 10000, 0);       // no VAT
    $this->order = fn (Product ...$products): Order => app(PlaceOrder::class)->handle(new OrderRequest(
        checkoutToken: (string) Str::uuid(), items: array_map(fn (Product $p) => ['product_id' => $p->id, 'variant_id' => null, 'quantity' => 1], $products),
        name: 'Rahim', phone: '01712345678', address: 'House 4', districtId: null, thanaId: null,
    ))->fresh('items');
});

it('says how much of the total is VAT without changing the total, and keeps the rate of the day', function () {
    $order = ($this->order)($this->soap, $this->book);
    expect($order->subtotal)->toBe(21500)->and(Vat::of($order))->toBe(1500)->and(PrintableOrder::fromOrder($order, true)->vat)->toBe(1500);
    settings()->set('vat.rate', 500);
    expect(Vat::of($order->fresh('items')))->toBe(1500);
    $order->forceFill(['discount_amount' => 10750, 'total' => $order->total - 10750])->save(); // half off
    expect(Vat::of($order->fresh('items')))->toBe(750);
    $order->forceFill(['delivery_charge' => 11500, 'total' => 10750 + 11500, 'charges_vat_rate' => 1500])->save();
    expect(Vat::of($order->fresh('items')))->toBe(2250);
});

it('has no VAT while it is switched off', function () {
    settings()->set('modules.vat', false);
    $order = ($this->order)($this->soap);
    expect($order->items[0]->vat_rate)->toBeNull()->and(Vat::of($order))->toBe(0);
});

it('takes VAT off the profit, by order, product, month and rate', function () {
    $order = ($this->order)($this->soap, $this->book);
    $order->forceFill(['delivery_charge' => 0, 'total' => 21500])->save();
    app(OrderStatusService::class)->transition($order, OrderStatus::Delivered, null, null, correction: true);
    $report = app(ProfitReport::class);
    $now = CarbonImmutable::now();
    expect($report->orders($now)->sole())->toMatchArray(['sales' => 21500, 'vat' => 1500, 'profit' => 21500 - 1500 - 2000])
        ->and($report->months($now, 1)[$now->format('Y-m')])->toMatchArray(['vat' => 1500, 'profit' => 18000])
        ->and($report->products($now)->firstWhere('name', 'Soap')->profit)->toBe(11500 - 1500 - 1000)
        ->and($report->vat($now)->map(fn ($r) => (array) $r)->all())->toBe([['rate' => 1500, 'sales' => 11500, 'vat' => 1500], ['rate' => 0, 'sales' => 10000, 'vat' => 0]]);
    Livewire::actingAs(staff(Role::SuperAdmin))->test(Profit::class)->assertSee('VAT in these sales')->assertSee('15%');
});

it('saves the rates of the shop, and refuses nonsense', function () {
    Livewire::actingAs(staff(Role::SuperAdmin))->test(Business::class)->set('form.name', 'Shop')->set('form.site_name', 'Shop')->set('form.phone', '01712345678')
        ->assertSet('vatRate', '15')->set('vatRate', 'abc')->call('save')->assertHasErrors('vatRate')
        ->set('vatRate', '7.5')->set('vatCharges', '')->call('save')->assertHasNoErrors();
    expect([settings('vat.rate'), settings('vat.charges_rate'), Vat::text(750), Vat::text(0), Vat::text(1000)])->toBe([750, 0, '7.5', '0', '10']);
});
