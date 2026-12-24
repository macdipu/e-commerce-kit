<?php

use App\Domain\Access\Role;
use App\Domain\Customers\Models\Customer;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Payments\Events\PaymentReceived;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\PaymentService;
use App\Domain\Shipping\Cash\CourierCash;
use App\Domain\Shipping\Cash\PayoutException;
use App\Domain\Shipping\Cash\PayoutList;
use App\Domain\Shipping\Models\CourierPayout;
use App\Domain\Shipping\Models\Shipment;
use App\Livewire\Admin\CourierCash\Create;
use App\Livewire\Admin\CourierCash\Index;
use App\Livewire\Admin\CourierCash\Show;
use App\Livewire\Admin\Settings\CourierRecords;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Livewire\Livewire;

/*
| Courier cash: the courier's payout list compared with the parcels, and the cash recorded on the orders.
*/

beforeEach(function () {
    $this->admin = staff(Role::Admin);
    $this->cash = app(CourierCash::class);
    $this->customer = Customer::query()->create(['name' => 'Rahim', 'phone' => '01712345678']);
    $this->parcel = function (string $number, int $taka, string $status = 'delivered', int $daysAgo = 1, string $courier = 'steadfast'): Shipment {
        $order = (new Order)->forceFill([
            'order_number' => 'HS'.$number, 'status' => $status === 'returned' ? OrderStatus::Returning : OrderStatus::Delivered,
            'subtotal' => $taka * 100, 'total' => $taka * 100, 'paid_amount' => 0, 'payment_method' => 'cod', 'payment_status' => 'unpaid',
            'shipping_name' => 'Rahim', 'shipping_phone' => '01712345678', 'shipping_address' => 'Dhaka', 'placed_at' => now(), 'customer_id' => $this->customer->id, 'tracking_key' => Str::random(32), 'checkout_token' => (string) Str::uuid(),
        ]);
        $order->save();
        $s = (new Shipment)->forceFill(['order_id' => $order->id, 'courier' => $courier, 'consignment_id' => $number, 'tracking_code' => 'T'.$number,
            'status' => $status, 'cod_amount' => $taka * 100, 'booked_at' => now()->subDays($daysAgo + 2), 'delivered_at' => $status === 'returned' ? null : now()->subDays($daysAgo)]);
        $s->save();

        return $s;
    };
    $this->payout = fn (int $received, array $lines, ?string $ref = null) => $this->cash->draft('steadfast', $ref, now(), $received * 100,
        array_map(fn ($l) => ['ref' => $l[0], 'collected' => $l[1] * 100, 'fee' => $l[2] * 100], $lines), $this->admin);
    $this->states = fn (CourierPayout $p) => $p->lines()->orderBy('id')->get()->map(fn ($l) => $l->state->value)->all();
    $this->owed = fn () => (int) CourierCash::owed()->get()->sum('owed');
});

// ---- Reading the list -----------------------------------------------------

it('reads lists in many shapes', function (string $raw, array $expected) {
    $list = PayoutList::read($raw);
    expect(array_map(fn ($l) => [$l['ref'], $l['collected'], $l['fee']], $list->lines($list->suggestedColumns())))->toBe($expected);
})->with([
    'typed' => ["111 1200 60\n222 1,500.50 70", [['111', 120000, 6000], ['222', 150050, 7000]]],
    'typed, no charge' => ['111 1200', [['111', 120000, 0]]],
    'Bangla digits' => ['১১১ ১২০০ ৬০', [['111', 120000, 6000]]],
    'currency next to the number' => ['111 1200Tk 60', [['111', 120000, 6000]]],
    'commas' => ["111,1200,60\n222, 900, 60", [['111', 120000, 6000], ['222', 90000, 6000]]],
    'pasted from Excel' => ["Consignment ID\tCustomer\tCollected Amount\tDelivery Charge\tCOD Charge\n111\tRahim\t1,200\t60\t12\nTotal\t\t1,200\t60\t12", [['111', 120000, 7200]]],
    'title above the headings' => ["Payment Invoice 55,,,\nDate,Invoice,COD Amount,Charge\n2026-12-01,#HS111,\"৳1,200\",-60", [['HS111', 120000, 6000]]],
    'collection date is not the cash' => ["Tracking,Collection Date,Collected\nT1,2026-12-01,500 Tk", [['T1', 50000, 0]]],
    'byte order mark' => ["\xEF\xBB\xBFParcel ID;Cash;Fee\n111;1200;60", [['111', 120000, 6000]]],
]);

it('never guesses about money', function (string $raw, string $message) {
    $list = PayoutList::read($raw);
    expect(fn () => $list->lines($list->suggestedColumns()))->toThrow(PayoutException::class, $message);
})->with([
    ["111\t1200\n222\tpaid", 'Row 2 (222)'],
    ["111\t12 00", 'is not an amount'],
    ["111\t-1200", 'is not an amount'],
    ["111\t1200\n111\t1200", 'twice'],
    ["1.2E+10\t1200", 'Excel shortened'],
    ["Total\t1200", 'no parcels'],
]);

// ---- Comparing and recording ----------------------------------------------

it('records a payout that adds up, to the poisha', function () {
    Event::fake([PaymentReceived::class]);
    $a = ($this->parcel)('111', 1200);
    $b = ($this->parcel)('222', 800);
    ($this->parcel)('333', 500, 'returned');
    expect(($this->owed)())->toBe(200000);

    // By consignment number, tracking code and order number.
    $payout = ($this->payout)(1820, [['111', 1200, 60], ['t222', 800, 60], ['HS333', 0, 60]], 'P-1');
    expect(($this->states)($payout))->toBe(['ok', 'ok', 'charge'])
        ->and(Payment::query()->count())->toBe(0)->and(($this->owed)())->toBe(200000);

    $this->cash->confirm($payout, $this->admin, 'Steadfast');

    expect($a->order->fresh())->paid_amount->toBe(120000)->payment_status->toBe('paid')->status->toBe(OrderStatus::Delivered)
        ->and($b->order->fresh()->amountDue())->toBe(0)
        ->and(($this->owed)())->toBe(0)
        ->and((int) Payment::query()->sum('amount'))->toBe(200000)
        ->and(Payment::query()->where('gateway', 'courier')->count())->toBe(2);
    Event::assertNotDispatched(PaymentReceived::class);

    expect(fn () => $this->cash->confirm($payout, $this->admin, 'Steadfast'))->toThrow(PayoutException::class, 'already confirmed');
    expect($a->order->fresh()->paid_amount)->toBe(120000);
});

it('never counts the same parcel twice', function () {
    $a = ($this->parcel)('111', 1200);
    $first = ($this->payout)(1200, [['111', 1200, 0]], 'P-1');
    $second = ($this->payout)(1200, [['111', 1200, 0]], 'P-2'); // made before the first was confirmed
    expect(($this->states)($second))->toBe(['ok']);
    $this->cash->confirm($first, $this->admin, 'Steadfast');

    expect(fn () => $this->cash->confirm($second, $this->admin, 'Steadfast'))->toThrow(PayoutException::class, 'does not add up');
    $this->cash->confirm($second, $this->admin, 'Steadfast', 'Courier paid it twice');
    expect(($this->states)($second))->toBe(['already'])->and($a->order->fresh()->paid_amount)->toBe(120000);

    // One parcel under two names in one list.
    ($this->parcel)('222', 300);
    expect(($this->states)(($this->payout)(600, [['222', 300, 0], ['T222', 300, 0]])))->toBe(['ok', 'already']);
});

it('keeps unknown parcels and other couriers apart, and asks why the totals differ', function () {
    ($this->parcel)('111', 1200);
    $other = ($this->parcel)('999', 700, courier: 'pathao');
    $payout = ($this->payout)(1900, [['111', 1200, 0], ['999', 700, 0]]);
    expect(($this->states)($payout))->toBe(['ok', 'unknown']);

    expect(fn () => $this->cash->confirm($payout, $this->admin, 'Steadfast'))->toThrow(PayoutException::class, 'write a note');
    expect(Payment::query()->count())->toBe(0);
    $this->cash->confirm($payout, $this->admin, 'Steadfast', 'Asked the courier');
    expect($other->order->fresh()->paid_amount)->toBe(0)->and(Payment::query()->count())->toBe(1);
});

it('follows a short payment until the rest arrives or staff accept it', function () {
    $a = ($this->parcel)('111', 1200);
    $b = ($this->parcel)('222', 1000);
    $payout = ($this->payout)(1900, [['111', 1000, 0], ['222', 900, 0]]);
    expect(($this->states)($payout))->toBe(['short', 'short']);
    $this->cash->confirm($payout, $this->admin, 'Steadfast');
    expect(($this->owed)())->toBe(30000)->and($a->order->fresh()->payment_status)->toBe('partial');

    $rest = ($this->payout)(200, [['111', 200, 0]]);
    expect(($this->states)($rest))->toBe(['ok']);
    $this->cash->confirm($rest, $this->admin, 'Steadfast');
    expect($a->order->fresh()->payment_status)->toBe('paid')->and(($this->owed)())->toBe(10000);

    $this->cash->accept($payout->lines()->where('shipment_id', $b->id)->sole(), true);
    expect(($this->owed)())->toBe(0);
});

it('settles a partly delivered parcel with its first payout, and marks too much', function () {
    ($this->parcel)('111', 1200, 'partial_delivered');
    $over = ($this->parcel)('222', 500);
    $payout = ($this->payout)(1200, [['111', 600, 0], ['222', 600, 0]]);
    expect(($this->states)($payout))->toBe(['short', 'over']);
    $this->cash->confirm($payout, $this->admin, 'Steadfast');
    expect(($this->owed)())->toBe(0)->and($over->order->fresh()->refundDue())->toBe(10000);
});

it('undoes a payout, unless the money was given back', function () {
    $a = ($this->parcel)('111', 1200);
    $payout = ($this->payout)(1200, [['111', 1200, 0]]);
    $this->cash->confirm($payout, $this->admin, 'Steadfast');
    $this->cash->undo($payout, $this->admin);
    expect($a->order->fresh())->paid_amount->toBe(0)->payment_status->toBe('unpaid')->and(($this->owed)())->toBe(120000);

    // Corrected and confirmed again.
    $this->cash->confirm($payout->fresh(), $this->admin, 'Steadfast');
    expect($a->order->fresh()->paid_amount)->toBe(120000);

    $refund = app(PaymentService::class)->refund(Payment::query()->where('status', 'paid')->sole(), 20000, 'Damaged', $this->admin);
    expect($refund->status)->toBe('manual')->and($a->order->fresh()->paid_amount)->toBe(100000);
    expect(fn () => $this->cash->undo($payout->fresh(), $this->admin))->toThrow(PayoutException::class, 'given back');
    expect($a->order->fresh()->paid_amount)->toBe(100000)->and($payout->fresh()->status)->toBe('confirmed');
});

it('counts only delivered parcels from the chosen day', function () {
    ($this->parcel)('111', 1200, daysAgo: 30);
    ($this->parcel)('222', 800, daysAgo: 2);
    ($this->parcel)('333', 500, 'in_transit');
    ($this->parcel)('444', 0);
    expect(($this->owed)())->toBe(200000);
    settings()->set('couriers.cash_from', now()->subDays(10)->toDateString());
    expect(($this->owed)())->toBe(80000);
});

// ---- Screens ----------------------------------------------------------------

it('takes a payout from the pasted list to the orders', function () {
    $a = ($this->parcel)('111', 1200);
    $page = Livewire::actingAs($this->admin)->test(Create::class)->set('courier', 'steadfast')->set('reference', 'P-1')
        ->set('text', "Consignment\tCollected\tCharge\n111\t1200\t60")
        ->assertSet('columns', ['parcel' => 0, 'collected' => 1, 'fee' => 2, 'fee2' => null])
        ->set('received', '11x')->call('save')->assertHasErrors('received')
        ->set('received', '1,140')->call('save')->assertHasNoErrors();
    $payout = CourierPayout::query()->sole();
    $page->assertRedirect(route('admin.courier-cash.show', $payout->id));

    Livewire::test(Show::class, ['payout' => $payout])->assertSee('Adds up')->assertSee('Matches')
        ->call('confirmPayout')->assertHasNoErrors()->assertSee('Confirmed')->call('delete')->assertHasErrors('payout');
    expect($a->order->fresh()->payment_status)->toBe('paid');
    $this->get(adminUrl('orders/'.$a->order->order_number))->assertOk()->assertSee('Cash received from the courier')->assertSee('from Steadfast');

    // The same payout number again.
    Livewire::test(Create::class)->set('courier', 'steadfast')->set('reference', 'P-1')->set('received', '5')->set('text', '111 5')
        ->call('save')->assertHasErrors('reference');
});

it('shows what couriers owe and exports it', function () {
    ($this->parcel)('111', 1200, daysAgo: 20);
    ($this->parcel)('222', 800, courier: 'pathao');
    Livewire::actingAs($this->admin)->test(CourierRecords::class)->assertSee(route('admin.orders.show', 'HS111'), false);
    Livewire::actingAs($this->admin)->test(Index::class)->assertSee(route('admin.orders.show', 'HS111'), false)->assertSee('111')->assertSee('222')->assertSee('৳2,000')
        ->set('late', true)->assertSee('111')->assertDontSee('HS222')
        ->call('export')->assertFileDownloaded()
        ->set('late', false)->set('countFrom', now()->subDays(5)->toDateString())->call('saveCountFrom')->assertHasNoErrors()->assertDontSee('HS111');
});

it('is closed to staff without the permission', function () {
    $this->actingAs(staff(Role::Sales));
    $payout = ($this->payout)(5, [['1', 5, 0]]);
    foreach (['courier-cash', 'courier-cash/new', 'courier-cash/'.$payout->id] as $path) {
        $this->get(adminUrl($path))->assertForbidden();
    }
    $this->get(adminUrl('orders'))->assertOk()->assertDontSee('Courier cash');
});
