<?php

use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Finance\ProfitReport;
use App\Domain\Handover\Handover;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderStatusService;
use App\Domain\Riders\Deliveries;
use App\Domain\Riders\Models\RiderCash;
use App\Domain\Shipping\Couriers\CourierException;
use App\Domain\Shipping\Models\District;
use App\Domain\Shipping\ShipmentService;
use App\Livewire\Admin\Kitchen\Board;
use App\Livewire\Admin\Orders\Show;
use App\Livewire\Admin\Riders\Index;
use App\Livewire\Admin\Riders\MyDeliveries;
use Carbon\CarbonImmutable;
use Database\Seeders\LocationSeeder;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\Permission\Models\Role as RoleModel;

/* | The kitchen screen, and orders brought by the shop's own delivery staff with the cash they hold. */

beforeEach(function () {
    $this->seed(LocationSeeder::class);
    $this->food = Product::query()->create(['type' => 'simple', 'name' => 'Biryani', 'slug' => 'biryani', 'price' => 30000, 'cost_price' => 10000, 'track_stock' => false, 'status' => 'active', 'published_at' => now()->subDay()]);
    foreach (['pickup', 'restaurant', 'riders'] as $module) {
        settings()->set('modules.'.$module, true);
    }
    $this->n = 0;
    $this->place = fn (string $handover = Handover::DELIVERY): Order => app(PlaceOrder::class)->handle(new OrderRequest(
        checkoutToken: (string) Str::uuid(), items: [['product_id' => $this->food->id, 'variant_id' => null, 'quantity' => 1]],
        name: 'Rahima', phone: '0171234567'.($this->n++ % 10), address: 'House 4', districtId: District::query()->where('name', 'Dhaka')->value('id'), thanaId: null,
        createdBy: staff(Role::Admin)->id, deliveryChargeOverride: 5000, handover: $handover,
    ))->fresh();
    RoleModel::findOrCreate('delivery-staff', 'web')->givePermissionTo('deliveries.own');
    RoleModel::findOrCreate('cook', 'web')->givePermissionTo('kitchen.use');
    $this->rider = staff(null, ['name' => 'Rafi']);
    $this->rider->assignRole('delivery-staff');
    $this->cook = staff();
    $this->cook->assignRole('cook');
    $this->move = fn (Order $o, OrderStatus $to) => app(OrderStatusService::class)->transition($o->fresh(), $to);
    $this->given = function (): Order {
        $order = ($this->place)();
        ($this->move)($order, OrderStatus::Confirmed);
        app(Deliveries::class)->assign($order, $this->rider);

        return $order->fresh();
    };
});

it('takes an order through the kitchen and announces new ones', function () {
    $page = Livewire::actingAs($this->cook)->test(Board::class)->assertSee('Nothing here.')->call('look')->assertNotDispatched('kitchen-new-order');
    $order = ($this->place)(Handover::PICKUP);
    $page->call('look')->assertDispatched('kitchen-new-order')->assertSee('Biryani')->assertDontSee($order->shipping_phone);
    $page->call('start', $order->id)->call('ready', $order->id);
    expect($order->fresh()->status)->toBe(OrderStatus::ReadyToShip);

    // A cook cannot take the money; someone who may change orders can.
    $page->assertSee('To pay')->call('handOver', $order->id)->assertForbidden();
    expect($order->fresh()->paid_amount)->toBe(0);
    Livewire::actingAs(staff(Role::Sales))->test(Board::class)->call('handOver', $order->id)->assertSet('error', null);
    expect($order->fresh()->status)->toBe(OrderStatus::Delivered)->and($order->fresh()->paid_amount)->toBe(30000);
});

it('keeps orders for later and old unfinished ones off the kitchen board', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-24 12:00'));
    $later = ($this->place)();
    $later->forceFill(['wanted_from' => now()->addHours(5), 'wanted_until' => now()->addHours(6)])->save();
    $old = ($this->place)();
    $old->forceFill(['placed_at' => now()->subDays(2)])->save();

    $page = Livewire::actingAs($this->cook)->test(Board::class)->assertViewHas('columns', fn ($c) => $c['new']['orders']->isEmpty())
        ->assertViewHas('later', fn ($l) => $l->modelKeys() === [$later->id]);
    $this->travelTo(now()->addMinutes(241));
    $page->call('look')->assertViewHas('columns', fn ($c) => $c['new']['orders']->modelKeys() === [$later->id]);
});

it('lets a delivery person bring an order and hold its cash until it is handed in', function () {
    $order = ($this->given)();
    $page = Livewire::actingAs($this->rider)->test(MyDeliveries::class)->assertSee($order->shipping_phone)->assertSee('Take $350')
        ->call('deliver', $order->id, 35000)->assertSee('Picked up')->assertSet('error', 'Press “Picked up” first.')
        ->call('pickUp', $order->id)->assertSet('error', null)
        ->call('deliver', $order->id, 100)->assertSet('error', 'The amount to take has changed. Look at it again.')
        ->call('deliver', $order->id, 35000)->assertSet('error', null);
    $order->refresh();
    expect([$order->status, $order->paid_amount, $order->payment_status])->toBe([OrderStatus::Delivered, 35000, 'paid'])->and(Deliveries::held($this->rider->id))->toBe(35000);
    $page->call('deliver', $order->id, 0);
    expect(RiderCash::query()->count())->toBe(1);

    $id = $this->rider->id;
    Livewire::actingAs(staff(Role::Manager))->test(Index::class)->assertSee('Rafi')
        ->set("cash.$id", '351')->call('handIn', $id)->assertHasErrors("cash.$id")
        ->set("cash.$id", '-5')->call('handIn', $id)->assertHasErrors("cash.$id")
        ->set("cash.$id", '200')->call('handIn', $id)->assertHasNoErrors();
    expect(Deliveries::held($id))->toBe(15000);

    // The shop's own people have no courier charge to miss.
    expect(app(ProfitReport::class)->orders(CarbonImmutable::now())->sole()['no_courier'])->toBeFalse();
});

it('shows a delivery person only their own orders', function () {
    $order = ($this->given)();
    $other = staff();
    $other->assignRole('delivery-staff');
    $page = Livewire::actingAs($other)->test(MyDeliveries::class)->assertDontSee($order->order_number);
    $page->call('pickUp', $order->id)->assertNotFound();
    expect($order->fresh()->status)->toBe(OrderStatus::Confirmed);
    $this->actingAs($other)->get(route('admin.orders.show', $order))->assertForbidden();
    $this->get(route('admin.riders'))->assertForbidden();
});

it('brings back what could not be delivered, to give to someone again', function () {
    $order = ($this->given)();
    Livewire::actingAs($this->rider)->test(MyDeliveries::class)->call('pickUp', $order->id)
        ->call('startFailing', $order->id)->call('couldNotDeliver', 1)->assertSet('error', null)->assertSet('failing', null);
    expect($order->fresh()->status)->toBe(OrderStatus::FailedDelivery)->and(Deliveries::held($this->rider->id))->toBe(0);

    Livewire::actingAs(staff(Role::Manager))->test(Index::class)->call('assign', $order->id, '')->assertSet('error', null);
    expect($order->fresh()->rider_id)->toBeNull();
});

it('gives only orders that need it, to people who may deliver, and never also to a courier', function () {
    $manager = staff(Role::Manager);
    $new = ($this->place)();
    $pickup = ($this->place)(Handover::PICKUP);
    ($this->move)($pickup, OrderStatus::Confirmed);
    $page = Livewire::actingAs($manager)->test(Index::class);
    $page->call('assign', $new->id, (string) $this->rider->id)->assertSet('error', fn ($e) => str_contains($e, 'confirmed'));
    $page->call('assign', $pickup->id, (string) $this->rider->id)->assertSet('error', fn ($e) => str_contains($e, 'in the shop'));
    ($this->move)($new, OrderStatus::Confirmed);
    $page->call('assign', $new->id, (string) $this->cook->id)->assertSet('error', fn ($e) => str_contains($e, 'cannot deliver'));

    Livewire::test(Show::class, ['order' => $new->fresh()])->call('giveTo', (string) $this->rider->id)->assertHasNoErrors()->assertSee('brings this order');
    expect($new->fresh()->rider_id)->toBe($this->rider->id)
        ->and(fn () => app(ShipmentService::class)->book($new->fresh(), 'mock'))->toThrow(CourierException::class);
});

it('opens their own page after signing in, and nothing with the modules off', function () {
    $this->actingAs($this->rider)->get(route('admin.dashboard'))->assertRedirect(route('admin.my-deliveries'));
    $this->get(route('admin.my-deliveries'))->assertOk();
    $this->actingAs($this->cook)->get(route('admin.dashboard'))->assertRedirect(route('admin.kitchen'));
    settings()->set('modules.riders', false);
    settings()->set('modules.restaurant', false);
    $this->get(route('admin.dashboard'))->assertForbidden();
    $this->get(route('admin.kitchen'))->assertNotFound();
    $this->actingAs($this->rider)->get(route('admin.my-deliveries'))->assertNotFound();
});
