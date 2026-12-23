<?php

use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Services\InventoryService;
use App\Domain\Catalog\Services\StockCounting;
use App\Domain\Customers\Models\Customer;
use App\Domain\Finance\Models\Expense;
use App\Domain\Finance\ProfitReport;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\Refund;
use App\Domain\Shipping\Models\CourierPayout;
use App\Domain\Shipping\Models\CourierPayoutLine;
use App\Domain\Shipping\Models\Shipment;
use App\Livewire\Admin\Finance\Expenses;
use App\Livewire\Admin\Finance\Profit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;

/* | Profit: sales − goods − couriers − goods lost − expenses, in the month an order ended. */

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-15 12:00'));
    $this->report = app(ProfitReport::class);
    $this->honey = Product::query()->create(['type' => 'simple', 'name' => 'Honey', 'slug' => 'honey', 'sku' => 'HNY', 'price' => 50000, 'cost_price' => 30000, 'track_stock' => true, 'status' => 'active']);
    $this->honey->forceFill(['stock' => 20])->save();
    /** Two honey for ৳1,000 + ৳60 delivery, cost ৳600, unless told otherwise. */
    $this->order = function (string $status, array $extra = [], array $item = []) {
        $customer = Customer::query()->firstOrCreate(['phone' => '01712345678'], ['name' => 'Rahima']);
        $order = Order::query()->forceCreate($extra + [
            'customer_id' => $customer->id, 'order_number' => 'HS-'.Str::upper(Str::random(8)), 'tracking_key' => Str::random(20), 'checkout_token' => (string) Str::uuid(),
            'status' => $status, 'subtotal' => 100000, 'delivery_charge' => 6000, 'total' => 106000, 'shipping_name' => 'Rahima', 'shipping_phone' => '01712345678',
            'shipping_address' => 'House 4', 'placed_at' => now()->subDays(3), 'shipped_at' => now()->subDays(2), 'delivered_at' => $status === 'delivered' ? now() : null,
        ]);
        (new OrderItem)->forceFill($item + ['order_id' => $order->id, 'product_id' => $this->honey->id, 'name' => 'Honey', 'unit_price' => 50000, 'cost_price' => 30000, 'quantity' => 2, 'line_total' => 100000])->save();
        DB::table('order_status_histories')->insert(['order_id' => $order->id, 'to_status' => $status, 'created_at' => now()]);

        return $order;
    };
    $this->parcel = function (Order $order, ?int $fee, string $status = 'delivered') {
        $parcel = (new Shipment)->forceFill(['order_id' => $order->id, 'courier' => 'steadfast', 'consignment_id' => Str::random(10), 'status' => $status, 'courier_fee' => $fee]);
        $parcel->save();

        return $parcel;
    };
    $this->pay = function (Order $order, int $amount, int $back = 0) {
        $payment = (new Payment)->forceFill(['order_id' => $order->id, 'gateway' => 'bkash', 'purpose' => 'full', 'attempt_id' => Str::random(20), 'amount' => $amount, 'status' => 'paid']);
        $payment->save();
        if ($back) {
            (new Refund)->forceFill(['payment_id' => $payment->id, 'refund_ref' => Str::random(12), 'amount' => $back, 'status' => 'manual', 'reason' => 'x'])->save();
        }
        $order->forceFill(['paid_amount' => $amount - $back])->save();
    };
    $this->row = fn (Order $order) => $this->report->orders(CarbonImmutable::now())->firstWhere('id', $order->id);
    $this->month = fn (string $key = '2027-03') => $this->report->months(CarbonImmutable::now(), 6)[$key];
});

it('takes goods and the courier off a delivered order, with the charge of the payout before the one of the booking', function () {
    $order = ($this->order)('delivered');
    $parcel = ($this->parcel)($order, 7000);
    ($this->parcel)($order, 9900, 'cancelled'); // booked twice: the cancelled one costs nothing
    expect(($this->row)($order))->toMatchArray(['sales' => 106000, 'goods' => 60000, 'courier' => 7000, 'lost' => 0, 'profit' => 39000, 'no_cost' => false, 'no_courier' => false]);

    $payout = (new CourierPayout)->forceFill(['courier' => 'steadfast', 'paid_on' => now()->toDateString(), 'received_amount' => 1, 'status' => 'confirmed']);
    $payout->save();
    $line = (new CourierPayoutLine)->forceFill(['courier_payout_id' => $payout->id, 'parcel_ref' => 'A', 'shipment_id' => $parcel->id, 'fee' => 8060, 'posted' => false]);
    $line->save();
    expect(($this->row)($order)['courier'])->toBe(7000); // a draft counts for nothing
    $line->forceFill(['posted' => true])->save();
    expect(($this->row)($order)['courier'])->toBe(8060);
});

it('counts refunds as lost sales, but not the return of money paid too much', function () {
    $refunded = ($this->order)('delivered');
    ($this->pay)($refunded, 106000, 20000);
    $tooMuch = ($this->order)('delivered');
    ($this->pay)($tooMuch, 126000, 20000);
    expect(($this->row)($refunded)['sales'])->toBe(86000)->and(($this->row)($tooMuch)['sales'])->toBe(106000);
});

it('handles returned, cancelled and partly delivered orders', function () {
    $good = ($this->order)('returned', ['return_condition' => 'restock']);
    ($this->parcel)($good, 7000, 'returned');
    ($this->pay)($good, 6000); // delivery charge paid ahead and kept
    $damaged = ($this->order)('returned', ['return_condition' => 'damaged']);
    ($this->parcel)($damaged, 7000, 'returned');
    $partly = ($this->order)('partial_delivered');
    ($this->parcel)($partly, 7000);
    ($this->pay)($partly, 56000);
    $neverSent = ($this->order)('cancelled', ['shipped_at' => null, 'cancelled_at' => now()]);
    $waiting = ($this->order)('shipped');

    expect(($this->row)($good))->toMatchArray(['sales' => 6000, 'goods' => 0, 'lost' => 0, 'profit' => -1000])
        ->and(($this->row)($damaged))->toMatchArray(['sales' => 0, 'goods' => 0, 'lost' => 60000, 'profit' => -67000])
        ->and(($this->row)($partly))->toMatchArray(['sales' => 56000, 'goods' => 60000, 'profit' => -11000])
        ->and(($this->row)($neverSent))->toBeNull()->and(($this->row)($waiting))->toBeNull();
});

it('takes goods brought back at the counter off sales and cost', function () {
    $order = ($this->order)('delivered', ['source' => Order::COUNTER, 'shipped_at' => null, 'delivery_charge' => 0, 'total' => 100000]);
    ($this->pay)($order, 100000, 50000);
    $drawer = DB::table('counter_drawers')->insertGetId(['user_id' => staff(Role::Manager)->id, 'is_open' => 1, 'opening_cash' => 0, 'opened_at' => now()]);
    $return = DB::table('counter_returns')->insertGetId(['order_id' => $order->id, 'counter_drawer_id' => $drawer, 'method' => 'cash', 'amount' => 50000, 'reason' => 'x', 'created_at' => now()]);
    DB::table('counter_return_items')->insert(['counter_return_id' => $return, 'order_item_id' => $order->items()->value('id'), 'quantity' => 1]);

    expect(($this->row)($order))->toMatchArray(['sales' => 50000, 'goods' => 30000, 'profit' => 20000, 'no_courier' => false]);
    $product = $this->report->products(CarbonImmutable::now())->first();
    expect($product->units)->toBe(1)->and($product->sales)->toBe(50000)->and($product->profit)->toBe(20000);
});

it('adds up a month with expenses and lost stock, each in its own month', function () {
    ($this->parcel)(($this->order)('delivered'), 7000);
    ($this->order)('delivered', ['delivered_at' => CarbonImmutable::parse('2027-02-28 23:59:59')]);
    Expense::query()->create(['kind' => 'ads', 'amount' => 5000, 'spent_on' => '2027-03-31']);
    Expense::query()->create(['kind' => 'rent', 'amount' => 90000, 'spent_on' => '2027-02-01']);
    $this->actingAs($manager = staff(Role::Manager));
    app(InventoryService::class)->adjust($this->honey, null, -1, 'damaged');
    $count = app(StockCounting::class)->start('all', null, null, $manager);
    app(StockCounting::class)->record($count, $count->items()->value('id'), 17, $manager); // 19 in the system
    app(StockCounting::class)->apply($count, $manager);

    expect(($this->month)())->toMatchArray(['sales' => 106000, 'goods' => 60000, 'courier' => 7000, 'lost' => 90000, 'expenses' => 5000, 'profit' => -56000, 'orders' => 1])
        ->and(($this->month)('2027-02'))->toMatchArray(['sales' => 106000, 'goods' => 60000, 'expenses' => 90000, 'profit' => -44000, 'orders' => 1])
        ->and(($this->month)('2026-10')['profit'])->toBe(0);
});

it('says when costs are not known, and shares an order discount over its products', function () {
    $order = ($this->order)('delivered', ['discount_amount' => 10000, 'total' => 96000]);
    (new OrderItem)->forceFill(['order_id' => $order->id, 'name' => 'Old thing', 'unit_price' => 0, 'quantity' => 1, 'line_total' => 0])->save();
    expect(($this->row)($order))->toMatchArray(['no_cost' => true, 'no_courier' => true]);
    $products = $this->report->products(CarbonImmutable::now())->keyBy('name');
    expect($products['Honey']->sales)->toBe(90000)->and($products['Honey']->profit)->toBe(30000)->and($products['Old thing']->profit)->toBeNull();

    Livewire::actingAs(staff(Role::Admin))->test(Profit::class)
        ->assertSet('month', '2027-03')->assertSee('Profit, at most')
        ->assertSee('These figures are not complete')->assertSee('goods without a cost price')->assertSee('no courier charge yet')->assertSee('৳960')
        ->call('setTab', 'orders')->assertSee('#'.$order->order_number)->assertSee('at most')
        ->set('month', '2027-02')->assertSee('No orders ended')->assertDontSee('not complete')
        ->set('month', '2099-13')->assertSet('month', '2027-03')->assertSee('March 2027');
});

it('records, changes and deletes expenses', function () {
    $page = Livewire::actingAs(staff(Role::Admin))->test(Expenses::class)->call('startEdit')
        ->call('save')->assertHasErrors(['kind', 'amount'])
        ->set('kind', 'ads')->set('amount', '0')->call('save')->assertHasErrors('amount')
        ->set('amount', '1500.50')->set('spentOn', '2027-03-16')->call('save')->assertHasErrors('spentOn')
        ->set('spentOn', '2027-02-10')->set('note', 'Eid campaign')->call('save')->assertHasNoErrors()
        ->assertSet('month', '2027-02')->assertSee('Eid campaign')->assertSee('February 2027: ৳1,500.50');
    $expense = Expense::query()->firstOrFail();
    expect($expense->amount)->toBe(150050);
    $page->call('startEdit', $expense->id)->assertSet('amount', '1500.50')->set('amount', '2000')->call('save')->assertHasNoErrors();
    expect($expense->fresh()->amount)->toBe(200000);
    $page->set('only', 'rent')->assertDontSee('Eid campaign')->set('only', '')->call('delete', $expense->id)->assertDontSee('Eid campaign');
    expect(Expense::query()->count())->toBe(0);
    $this->assertDatabaseHas('audit_logs', ['action' => 'expense.deleted']);
});

it('is only for staff with the new permissions: a manager does not have them by default', function () {
    foreach (['profit', 'expenses'] as $path) {
        $this->actingAs(staff(Role::Manager))->get(adminUrl($path))->assertForbidden();
        $this->actingAs(staff(Role::Admin))->get(adminUrl($path))->assertOk();
    }
});
