<?php

use App\Domain\Access\Role;
use App\Domain\Cart\CartService;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\CheckoutException;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Handover\Handover;
use App\Domain\Handover\Models\DiningTable;
use App\Domain\Handover\Models\TimeSlot;
use App\Domain\Handover\OpeningHours;
use App\Domain\Handover\TimeSlots;
use App\Domain\Messaging\Models\SmsMessage;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderStatusService;
use App\Domain\Shipping\Models\District;
use App\Livewire\Admin\Orders\Create;
use App\Livewire\Admin\Orders\Edit;
use App\Livewire\Admin\Products\Index as Products;
use App\Livewire\Admin\Settings\Times;
use App\Livewire\Admin\Tables\Index as Tables;
use App\Livewire\Storefront\Checkout;
use Carbon\CarbonImmutable;
use Database\Seeders\LocationSeeder;
use Illuminate\Support\Str;
use Livewire\Livewire;

/* | Opening hours, "sold out today", tables with a QR code, and times customers can choose. */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-24 12:00')); // a Thursday
    $this->seed(LocationSeeder::class);
    $this->food = Product::query()->create(['type' => 'simple', 'name' => 'Biryani', 'slug' => 'biryani', 'price' => 30000, 'track_stock' => false, 'status' => 'active', 'published_at' => now()->subDay()]);
    $this->dhaka = District::query()->where('name', 'Dhaka')->value('id');
    foreach (['pickup', 'slots', 'restaurant'] as $module) {
        settings()->set('modules.'.$module, true);
    }
    $this->n = 0;
    $this->place = fn (string $handover = Handover::DELIVERY, ?string $slot = null, ?int $table = null, ?int $by = null): Order => app(PlaceOrder::class)->handle(new OrderRequest(
        checkoutToken: (string) Str::uuid(), items: [['product_id' => $this->food->id, 'variant_id' => null, 'quantity' => 1]],
        name: 'Rahima', phone: '0171234567'.($this->n++ % 10), address: 'House 4', districtId: $this->dhaka, thanaId: null, createdBy: $by,
        handover: $handover, slot: $slot, tableId: $table,
    ))->fresh();
    $this->slot = fn (array $with = []) => TimeSlot::query()->create($with + ['days' => [0, 1, 2, 3, 4, 5, 6], 'starts' => '16:00', 'ends' => '18:00', 'for' => 'both', 'max_orders' => null]);
});

it('takes orders all day until opening hours are saved', function () {
    expect(OpeningHours::isOpen())->toBeTrue();
    $this->get('/')->assertOk()->assertDontSee('data-closed-bar', false);
});

it('knows when it is open, also past midnight, and when it opens next', function (string $now, bool $open, ?string $next) {
    settings()->set('hours.week', [4 => ['18:00', '02:00'], 6 => ['10:00', '22:00']]); // Thursday evening, Saturday
    $this->travelTo(CarbonImmutable::parse($now));

    expect(OpeningHours::isOpen())->toBe($open);
    if ($next) {
        expect(OpeningHours::opensAt()?->toDateTimeString())->toBe($next);
    }
})->with([
    ['2026-12-24 17:59', false, '2026-12-24 18:00:00'],
    ['2026-12-24 18:00', true, null],
    ['2026-12-25 01:59', true, null],
    ['2026-12-25 02:00', false, '2026-12-26 10:00:00'],
    ['2026-12-26 22:00', false, '2026-12-31 18:00:00'],
]);

it('refuses a customer outside opening hours but not a staff member', function () {
    settings()->set('hours.week', [4 => ['18:00', '23:00']]);
    $this->get('/')->assertSee('data-closed-bar', false);
    expect(fn () => ($this->place)())->toThrow(CheckoutException::class)->and(Order::query()->count())->toBe(0);

    ($this->place)(by: staff(Role::Admin)->id);
    ($this->slot)(['starts' => '20:00', 'ends' => '21:00']);
    ($this->place)(slot: '2026-12-24.'.TimeSlot::query()->value('id')); // a later time is fine
    expect(Order::query()->count())->toBe(2);
});

it('stops taking orders with one press and opens again by itself', function () {
    $page = Livewire::actingAs(staff(Role::SuperAdmin))->test(Times::class)->call('togglePause')->assertSee('Take orders again');
    expect(fn () => ($this->place)())->toThrow(CheckoutException::class);

    $this->travelTo(CarbonImmutable::parse('2026-12-25 05:01'));
    ($this->place)();
    $this->travelTo(CarbonImmutable::parse('2026-12-25 12:00'));
    $page->call('togglePause')->call('togglePause');
    expect(OpeningHours::paused())->toBeFalse();
});

it('hides a product as sold out until the next morning, on every way to order', function () {
    Livewire::actingAs(staff(Role::Admin))->test(Products::class)->call('toggleSoldOut', $this->food->id)->assertSee('Sold out today');
    $food = $this->food->fresh();
    expect($food->inStock())->toBeFalse()->and(Product::query()->available()->count())->toBe(0)
        ->and(CartService::price($food, null, 1)->hasEnoughStock())->toBeFalse()
        ->and(fn () => ($this->place)())->toThrow(CheckoutException::class)
        ->and(fn () => ($this->place)(by: staff(Role::Admin)->id))->toThrow(CheckoutException::class);

    $this->travelTo(CarbonImmutable::parse('2026-12-25 05:01'));
    ($this->place)();
    expect(Product::query()->available()->count())->toBe(1);
});

it('puts it back on sale by hand, and forgets it with the module off', function () {
    $page = Livewire::actingAs(staff(Role::Admin))->test(Products::class)->call('toggleSoldOut', $this->food->id);
    settings()->set('modules.restaurant', false);
    expect($this->food->fresh()->inStock())->toBeTrue();
    settings()->set('modules.restaurant', true);
    $page->call('toggleSoldOut', $this->food->id);
    expect($this->food->fresh()->sold_out_until)->toBeNull();
});

it('remembers the table from its code and puts it on the order', function () {
    $table = DiningTable::query()->create(['name' => 'Roof 2', 'token' => 'abc123']);
    $this->get('/table/nope')->assertNotFound();
    $this->get('/table/abc123')->assertRedirect(route('shop'));
    $this->get('/')->assertSee('data-table-bar', false)->assertSee('Roof 2');

    app(CartService::class)->add($this->food, null, 1);
    Livewire::test(Checkout::class)->assertSet('handover', 'table')->set('name', 'Rahima')->set('phone', '01712345675')
        ->call('placeOrder')->assertHasNoErrors();
    $order = Order::query()->sole();
    expect([$order->handover, $order->table_name, $order->dining_table_id, $order->total])->toBe(['table', 'Roof 2', $table->id, 30000])
        ->and($order->handoverText())->toBe('Table Roof 2');

    foreach ([OrderStatus::Confirmed, OrderStatus::ReadyToShip, OrderStatus::Delivered] as $to) {
        app(OrderStatusService::class)->transition($order->fresh(), $to);
    }
    expect(SmsMessage::query()->count())->toBe(0); // the guest is sitting there
    $this->get(route('orders.track', ['order' => $order->order_number, 'key' => $order->tracking_key]))->assertOk()->assertSee(__('Served'));

    $this->post('/table/leave')->assertRedirect();
    $this->get('/')->assertDontSee('data-table-bar', false);
});

it('never offers a table to someone who did not scan a code', function () {
    DiningTable::query()->create(['name' => '4', 'token' => 'abc123']);
    app(CartService::class)->add($this->food, null, 1);
    Livewire::test(Checkout::class)->set('handover', 'table')->assertSet('handover', 'delivery');

    expect(fn () => ($this->place)(Handover::TABLE))->toThrow(CheckoutException::class);
});

it('lets the owner add tables, print codes and replace one', function () {
    $this->actingAs(staff(Role::SuperAdmin));
    Livewire::test(Tables::class)->call('add')->assertHasErrors('name')->set('name', ' 4 ')->call('add')->assertHasNoErrors()
        ->set('name', '4')->call('add')->assertHasErrors('name');
    $table = DiningTable::query()->sole();
    $old = $table->token;
    $this->get(route('admin.tables.print'))->assertOk()->assertSee('<svg', false);

    Livewire::test(Tables::class)->call('newCode', $table->id);
    $this->get('/table/'.$old)->assertNotFound();
    Livewire::test(Tables::class)->call('toggle', $table->id);
    $this->get('/table/'.$table->fresh()->token)->assertNotFound();

    settings()->set('modules.restaurant', false);
    $this->get(route('admin.tables'))->assertNotFound();
});

it('offers the times of the next days, without those too soon or full', function () {
    $slot = ($this->slot)(['max_orders' => 1]);
    ($this->slot)(['starts' => '12:30', 'ends' => '13:30']); // within the hour needed
    ($this->slot)(['starts' => '19:00', 'ends' => '20:00', 'for' => 'pickup', 'days' => [5]]);
    settings()->set('slots.days_ahead', 1);
    ($this->place)(slot: '2026-12-24.'.$slot->id);

    $delivery = TimeSlots::choices(Handover::DELIVERY);
    expect(array_keys($delivery))->toBe([__('Today'), __('Tomorrow')])
        ->and($delivery[__('Today')])->toHaveCount(1)->and(reset($delivery[__('Today')])['full'])->toBeTrue()
        ->and(TimeSlots::choices(Handover::PICKUP)[__('Tomorrow')])->toHaveCount(3)
        ->and(TimeSlots::choices(Handover::TABLE))->toBe([]);
});

it('saves the time, gives a place back when cancelled, and refuses anything else', function () {
    $slot = ($this->slot)(['max_orders' => 1]);
    $key = '2026-12-24.'.$slot->id;
    $order = ($this->place)(slot: $key);
    expect($order->wanted_from->toDateTimeString())->toBe('2026-12-24 16:00:00')->and($order->wantedText())->toContain('4:00');
    foreach ([$key, '2026-12-23.'.$slot->id, '2027-12-24.'.$slot->id, '2026-12-25.999', '2026-13-45.'.$slot->id, 'x'] as $bad) {
        expect(fn () => ($this->place)(slot: $bad))->toThrow(CheckoutException::class);
    }

    app(OrderStatusService::class)->transition($order, OrderStatus::Cancelled);
    expect(($this->place)(slot: $key)->time_slot_id)->toBe($slot->id);
    $this->actingAs(staff(Role::Admin))->get(route('admin.orders.index'))->assertSee('For '.$order->fresh()->wantedText());
});

it('asks for a time at checkout when the shop needs one', function () {
    $slot = ($this->slot)();
    settings()->set('slots.asap', false);
    app(CartService::class)->add($this->food, null, 1);
    $page = Livewire::test(Checkout::class)->set('name', 'Rahima')->set('phone', '01712345675')->set('address', 'Road 1, House 2')->set('districtId', $this->dhaka)
        ->call('placeOrder')->assertHasErrors('timeKey');
    expect(fn () => ($this->place)())->toThrow(CheckoutException::class);
    $page->set('timeKey', '2026-12-25.'.$slot->id)->call('placeOrder')->assertHasNoErrors();
    expect(Order::query()->sole()->wanted_until->toDateTimeString())->toBe('2026-12-25 18:00:00');
});

it('lets staff choose and change the time and the table', function () {
    $slot = ($this->slot)(['max_orders' => 1]);
    $table = DiningTable::query()->create(['name' => '4', 'token' => 'abc123']);
    Livewire::actingAs(staff(Role::Admin))->test(Create::class)->call('addItem', $this->food->id)->set('name', 'Karim')->set('phone', '01812345678')
        ->set('address', 'House 1')->set('districtId', $this->dhaka)->set('timeKey', '2026-12-24.'.$slot->id)->call('save')->assertHasNoErrors();
    $order = Order::query()->sole();

    Livewire::test(Edit::class, ['order' => $order])->assertSet('timeKey', 'keep')->set('note', 'Ring twice')->call('save')->assertHasNoErrors();
    expect($order->fresh()->wanted_from->toDateString())->toBe('2026-12-24');
    Livewire::test(Edit::class, ['order' => $order->fresh()])->set('timeKey', '2026-12-25.'.$slot->id)->call('save')->assertHasNoErrors();
    expect($order->fresh()->wanted_from->toDateString())->toBe('2026-12-25');

    Livewire::test(Edit::class, ['order' => $order->fresh()])->set('handover', 'table')->call('save')->assertHasErrors('tableId')
        ->set('tableId', $table->id)->call('save')->assertHasNoErrors();
    $order->refresh();
    expect([$order->table_name, $order->wanted_from, $order->time_slot_id, $order->shipping_address])->toBe(['4', null, null, '']);
});

it('saves opening hours and times in the settings', function () {
    $slot = ($this->slot)();
    $page = Livewire::actingAs(staff(Role::SuperAdmin))->test(Times::class)->call('addSlot')
        ->set('ranges.1.starts', '20:00')->set('ranges.1.ends', '19:00')->call('save')->assertHasErrors('ranges.1.ends')
        ->set('ranges.1.ends', '21:00')->set('ranges.1.max', '5')->set('week.5.open', false)->set('week.6.until', '02:00')->set('daysAhead', '2')
        ->call('save')->assertHasNoErrors();
    expect(TimeSlot::query()->count())->toBe(2)->and(settings('slots.days_ahead'))->toBe(2)
        ->and(OpeningHours::week())->not->toHaveKey(5)->and(OpeningHours::week()[6])->toBe(['10:00', '02:00']);

    $order = ($this->place)(slot: '2026-12-24.'.$slot->id);
    Livewire::test(Times::class)->call('removeSlot', 0)->call('save')->assertHasNoErrors();
    expect(TimeSlot::query()->count())->toBe(1)->and($order->fresh()->wanted_from)->not->toBeNull();

    settings()->set('modules.slots', false);
    settings()->set('modules.restaurant', false);
    $this->get(route('admin.settings.times'))->assertNotFound();
});
