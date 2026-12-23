<?php

use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderStatusService;
use App\Domain\Shipping\Models\District;
use App\Domain\Warranty\Models\SerialNumber;
use App\Domain\Warranty\Warranty;
use App\Livewire\Admin\Orders\Edit;
use App\Livewire\Admin\Orders\Serials;
use App\Livewire\Admin\Products\Form;
use App\Livewire\Admin\Warranty\Index;
use App\Livewire\Storefront\TrackOrder;
use App\Models\User;
use Database\Seeders\LocationSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Livewire\Livewire;

/* | Warranty per product and the serial number of each unit sold. */

beforeEach(function () {
    $this->seed(LocationSeeder::class);
    $this->fan = Product::query()->create(['type' => 'simple', 'name' => 'Table Fan', 'slug' => 'fan', 'price' => 250000, 'status' => 'active', 'published_at' => '2026-01-01', 'warranty_months' => 6, 'has_serials' => true]);
    $this->fan->forceFill(['stock' => 20])->save();
    $this->place = fn (int $n = 2): Order => app(PlaceOrder::class)->handle(new OrderRequest(
        checkoutToken: (string) Str::uuid(), items: [['product_id' => $this->fan->id, 'variant_id' => null, 'quantity' => $n]],
        name: 'Rahima', phone: '01712345678', address: 'House 4', districtId: District::query()->where('name', 'Dhaka')->value('id'), thanaId: null,
    ))->fresh('items');
    $this->deliver = function (Order $order): Order {
        foreach ([OrderStatus::Confirmed, OrderStatus::ReadyToShip, OrderStatus::Shipped, OrderStatus::Delivered] as $step) {
            app(OrderStatusService::class)->transition($order, $step);
        }

        return $order->fresh('items');
    };
    $this->card = fn (Order $order) => Livewire::actingAs(staff(Role::Manager))->test(Serials::class, ['order' => $order]);
});

it('starts on delivery, keeps the length it was sold with, and never skips a short month', function () {
    Carbon::setTestNow('2026-08-31 15:00:00');
    $order = ($this->place)();
    $this->fan->update(['warranty_months' => 24]);
    expect(Warranty::until($order, $order->items[0]))->toBeNull();

    $order = ($this->deliver)($order);
    expect(Warranty::until($order, $order->items[0])->toDateString())->toBe('2027-02-28')
        ->and(Warranty::length(6, 'en'))->toBe('6 months')->and(Warranty::length(24, 'en'))->toBe('2 years')->and(Warranty::length(null))->toBeNull();
});

it('saves serial numbers, not more than were sold and never one number twice', function () {
    $a = ($this->place)();
    $b = ($this->place)(1);
    $item = $a->items[0]->id;
    ($this->card)($a)->set('lists.'.$item, "sn 1\nSN1")->call('save', $item)->assertHasErrors('lists.'.$item)
        ->set('lists.'.$item, "sn1\nsn2\nsn3")->call('save', $item)->assertHasErrors('lists.'.$item)
        ->set('lists.'.$item, "sn 1\n\nsn2, ")->call('save', $item)->assertHasNoErrors()->assertSet('lists.'.$item, "SN1\nSN2");

    $other = $b->items[0]->id;
    ($this->card)($b)->set('lists.'.$other, 'SN2')->call('save', $other)->assertHasErrors('lists.'.$other)->assertSee($a->order_number);
    // The first order is cancelled: its goods are in the shop again.
    app(OrderStatusService::class)->transition($a, OrderStatus::Cancelled);
    ($this->card)($b)->set('lists.'.$other, 'SN2')->call('save', $other)->assertHasNoErrors();
});

it('lets a number be sold again after it came back, and stays inside its own order', function () {
    $a = ($this->deliver)(($this->place)(1));
    $b = ($this->place)(1);
    [$ia, $ib] = [$a->items[0]->id, $b->items[0]->id];
    ($this->card)($a)->set('lists.'.$ia, 'X9')->call('save', $ia);
    $serial = SerialNumber::query()->sole();
    ($this->card)($b)->call('setReturned', $serial->id, true)->assertNotFound();
    expect($serial->fresh()->returned_at)->toBeNull();

    ($this->card)($a)->call('setReturned', $serial->id, true);
    ($this->card)($b)->set('lists.'.$ib, 'X9')->call('save', $ib)->assertHasNoErrors();
    ($this->card)($a)->call('setReturned', $serial->id, false);
    expect($serial->fresh()->returned_at)->not->toBeNull();
});

it('finds a sale by serial, order or phone number', function () {
    $order = ($this->deliver)(($this->place)(1));
    ($this->card)($order)->set('lists.'.$order->items[0]->id, 'IMEI-778')->call('save', $order->items[0]->id);

    foreach (['imei-7', $order->order_number, '01712345678'] as $term) {
        Livewire::test(Index::class)->set('search', $term)->assertSee('IMEI-778')->assertSee('Covered until');
    }
    Livewire::test(Index::class)->set('search', '01812345678')->assertDontSee('IMEI-778');
    // A staff member without the orders permission.
    Livewire::actingAs(User::factory()->create())->test(Index::class)->assertForbidden();
});

it('shows it to the customer and prints it on the invoice, not on the picking list', function () {
    $order = ($this->deliver)(($this->place)(1));
    ($this->card)($order)->set('lists.'.$order->items[0]->id, 'IMEI-778')->call('save', $order->items[0]->id);

    $this->get(route('products.show', 'fan'))->assertOk()->assertSee(Warranty::length(6));
    Livewire::withQueryParams(['order' => $order->order_number, 'key' => $order->tracking_key])->test(TrackOrder::class)->assertSee('IMEI-778')
        ->assertSee(Warranty::until($order, $order->items[0])->translatedFormat('j M Y'));
    $this->get(route('admin.orders.invoices', ['ids' => $order->id]))->assertSee('S/N IMEI-778')->assertSee('6 months warranty');
    $this->get(route('admin.orders.invoices', ['ids' => $order->id, 'type' => 'picking']))->assertOk()->assertDontSee('IMEI-778');
});

it('refuses fewer units than there are serial numbers when an order is edited', function () {
    $order = ($this->place)();
    $item = $order->items[0]->id;
    ($this->card)($order)->set('lists.'.$item, "A1\nA2")->call('save', $item);
    $edit = Livewire::test(Edit::class, ['order' => $order->fresh()]);
    $edit->set('items.0.quantity', 1)->call('save');
    expect($order->items()->sole()->quantity)->toBe(2);
    ($this->card)($order)->set('lists.'.$item, 'A1')->call('save', $item);
    Livewire::test(Edit::class, ['order' => $order->fresh()])->set('items.0.quantity', 1)->call('save');
    expect($order->items()->sole()->quantity)->toBe(1);
});

it('is set on the product form', function () {
    Livewire::actingAs(staff(Role::Manager))->test(Form::class, ['product' => $this->fan->fresh()])->assertSet('warrantyMonths', '6')->assertSet('hasSerials', true)
        ->set('warrantyMonths', '999')->call('save')->assertHasErrors('warrantyMonths')
        ->set('warrantyMonths', '12')->call('save')->assertHasNoErrors();
    expect($this->fan->fresh()->warranty_months)->toBe(12);
});
