<?php

use App\Domain\Access\Permission as P;
use App\Domain\Access\Role;
use App\Domain\Catalog\Actions\SaveProduct;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Counter\CashDrawer;
use App\Domain\Counter\CounterException;
use App\Domain\Counter\CounterReturns;
use App\Domain\Counter\CounterSale;
use App\Domain\Counter\Models\CounterDrawer;
use App\Domain\Counter\SellAtCounter;
use App\Domain\Customers\Models\Customer;
use App\Domain\Messaging\Jobs\SendOrderSms;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderEditor;
use App\Domain\Orders\OrderStatusService;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\Refund;
use App\Domain\Reports\DashboardStats;
use App\Domain\Shipping\Models\District;
use App\Livewire\Admin\Counter\Drawers;
use App\Livewire\Admin\Counter\Sell;
use App\Livewire\Admin\Orders\ProductPicker;
use App\Livewire\Admin\Orders\Show as OrderPage;
use Database\Seeders\LocationSeeder;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Livewire\Livewire;

/* | Counter sales (shop plan step 9): a switch, off by default; sales share the website's stock. */

beforeEach(function () {
    settings()->set('modules.counter', true);
    $this->cashier = staff(Role::Sales);
    $this->drawer = app(CashDrawer::class)->open($this->cashier, 100000); // ৳1,000 to give change
    $this->honey = Product::query()->create(['type' => 'simple', 'name' => 'Honey', 'slug' => 'honey', 'sku' => 'HNY-1', 'price' => 50000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $this->honey->forceFill(['stock' => 5])->save();
    $this->shirt = app(SaveProduct::class)->handle(null, [
        'attributes' => ['type' => 'variable', 'name' => 'Shirt', 'slug' => 'shirt', 'sku' => 'SHIRT', 'status' => 'active', 'published_at' => now()->subDay()],
        'options' => [['name' => 'Size', 'values' => ['M', 'L']]],
        'variants' => [
            ['title' => 'M', 'values' => ['M'], 'sku' => 'SHIRT-M', 'price' => 80000, 'stock' => 3],
            ['title' => 'L', 'values' => ['L'], 'sku' => 'SHIRT-L', 'price' => 80000, 'stock' => 3],
        ],
    ]);
    $this->large = $this->shirt->variants()->where('title', 'L')->sole();
    $this->sale = fn (array $items, array $extra = []): Order => app(SellAtCounter::class)->handle(new CounterSale(...$extra + [
        'token' => (string) Str::uuid(), 'items' => $items, 'method' => 'cash',
    ]), $this->cashier);
});

it('is off until the owner switches it on, and then only for staff with the permission', function () {
    settings()->set('modules.counter', false);
    $this->actingAs($this->cashier)->get(adminUrl('counter'))->assertNotFound();
    $this->actingAs($this->cashier)->get(adminUrl('orders'))->assertOk()->assertDontSee(adminUrl('counter'));
    $this->actingAs(staff(Role::SuperAdmin))->get(adminUrl('roles/'.Spatie\Permission\Models\Role::findByName(Role::Sales->value)->id.''))->assertOk()->assertDontSee('Counter sales');

    settings()->set('modules.counter', true);
    $this->actingAs($this->cashier)->get(adminUrl('counter'))->assertOk()->assertSee('Complete sale');
    $this->actingAs($this->cashier)->get(adminUrl('orders'))->assertSee(adminUrl('counter'));
    $this->actingAs(staff(Role::Support))->get(adminUrl('counter'))->assertForbidden();
    $this->actingAs(staff(Role::SuperAdmin))->get(adminUrl('roles/'.Spatie\Permission\Models\Role::findByName(Role::Sales->value)->id.''))->assertSee('Counter sales');
});

it('sells, takes the stock from the website stock and records the cash', function () {
    Queue::fake();
    $page = Livewire::actingAs($this->cashier)->test(Sell::class)
        ->call('addItem', $this->honey->id)->call('addItem', $this->honey->id)->call('addItem', $this->shirt->id, $this->large->id)
        ->call('changeQuantity', 1, 1)
        ->assertSee('৳1,000')->assertSee('৳2,600')
        ->set('cashGiven', '3000')->assertSee('Change to give back: ৳400')
        ->call('sell')->assertHasNoErrors()->assertSet('items', [])->assertSet('error', null);

    $order = Order::query()->sole();
    expect($order->isCounterSale())->toBeTrue()
        ->and($order->status)->toBe(OrderStatus::Delivered)
        ->and([$order->total, $order->paid_amount, $order->payment_status, $order->delivery_charge])->toBe([260000, 260000, 'paid', 0])
        ->and($order->customer_id)->toBeNull()
        ->and($order->shipping_name)->toBe('Walk-in customer')
        ->and($this->honey->fresh()->stock)->toBe(3)
        ->and($this->large->fresh()->stock)->toBe(1)
        ->and($this->honey->fresh()->sold_count)->toBe(2);
    $payment = Payment::query()->sole();
    expect([$payment->gateway, $payment->purpose, $payment->amount, $payment->status, $payment->payer_account])->toBe([Payment::COUNTER, 'counter_cash', 260000, 'paid', 'Cash'])
        ->and($payment->note)->toContain('change ৳400');
    $page->assertSet('lastOrder', $order->order_number)->assertSee('1 sale · cash ৳3,600');
    expect($order->counter_drawer_id)->toBe($this->drawer->id);

    // The receipt, for the cashier and for order staff.
    $this->actingAs($this->cashier)->get(adminUrl('counter/receipt/'.$order->order_number))->assertOk()
        ->assertSee('Receipt '.$order->order_number)->assertSee('Shirt')->assertSee('Paid by Cash')->assertDontSee('HelloSquare');
    $this->actingAs(staff())->get(adminUrl('counter/receipt/'.$order->order_number))->assertForbidden();

    // Nothing is sent: no SMS now, nor when the sale is taken back later.
    app(CounterReturns::class)->handle($order, $order->items->pluck('quantity', 'id')->all(), 'cash', 'Changed mind', $this->cashier);
    Queue::assertNotPushed(SendOrderSms::class);
    expect($this->honey->fresh()->stock)->toBe(5);
});

it('makes one sale from one token and never sells more than the stock', function () {
    $token = (string) Str::uuid();
    $first = ($this->sale)([['product_id' => $this->honey->id, 'variant_id' => null, 'quantity' => 2]], ['token' => $token]);
    $again = ($this->sale)([['product_id' => $this->honey->id, 'variant_id' => null, 'quantity' => 2]], ['token' => $token]);
    expect($again->id)->toBe($first->id)->and($this->honey->fresh()->stock)->toBe(3);

    // The website sells two more: the counter cannot sell the last two again.
    $this->seed(LocationSeeder::class);
    app(PlaceOrder::class)->handle(new OrderRequest(checkoutToken: (string) Str::uuid(), items: [['product_id' => $this->honey->id, 'variant_id' => null, 'quantity' => 2]],
        name: 'Web', phone: '01712345678', address: 'Road 1', districtId: District::query()->value('id'), thanaId: null));
    expect(fn () => ($this->sale)([['product_id' => $this->honey->id, 'variant_id' => null, 'quantity' => 2]]))
        ->toThrow(CounterException::class, 'Only 1 of “Honey” left.');
    expect(Order::query()->count())->toBe(2)->and($this->honey->fresh()->stock)->toBe(1);

    expect(fn () => ($this->sale)([['product_id' => $this->honey->id, 'variant_id' => $this->large->id, 'quantity' => 1]]))->toThrow(CounterException::class)
        ->and(fn () => ($this->sale)([['product_id' => $this->honey->id, 'variant_id' => null, 'quantity' => 1]], ['method' => 'cheque']))->toThrow(CounterException::class, 'Choose how the buyer paid.')
        ->and(fn () => ($this->sale)([['product_id' => $this->honey->id, 'variant_id' => null, 'quantity' => 1]], ['cashGiven' => 100]))->toThrow(CounterException::class, 'less than the total')
        ->and(fn () => ($this->sale)([]))->toThrow(CounterException::class, 'Add at least one product.');
});

it('keeps the buyer when a phone number is given, and checks discounts', function () {
    $order = ($this->sale)([['product_id' => $this->honey->id, 'variant_id' => null, 'quantity' => 1]], ['phone' => '01811111111', 'name' => 'Rina', 'method' => 'bkash', 'reference' => 'TRX99', 'staffDiscount' => 999999]);
    $customer = Customer::query()->where('phone', '01811111111')->sole();
    expect($order->customer_id)->toBe($customer->id)
        ->and([$customer->name, $customer->orders_count, $customer->delivered_count, $customer->total_spent])->toBe(['Rina', 1, 1, 0])
        ->and([$order->total, $order->staff_discount, $order->payment_status])->toBe([0, 50000, 'unpaid'])
        ->and(Payment::query()->count())->toBe(0); // nothing to pay: no payment record

    // Without "Give staff discounts" the screen refuses a discount.
    $noDiscount = staff();
    $noDiscount->givePermissionTo(P::SellAtCounter->value);
    Livewire::actingAs($noDiscount)->test(Sell::class)->call('addItem', $this->honey->id)->set('staffDiscount', '50')
        ->call('sell')->assertHasErrors('staffDiscount');
    Livewire::actingAs($noDiscount)->test(Sell::class)->call('addItem', $this->honey->id)->set('phone', '123')
        ->call('sell')->assertHasErrors('phone');
    expect(Order::query()->count())->toBe(1);
});

it('shows counter sales in the orders list without a phone and never lets them be edited', function () {
    $order = ($this->sale)([['product_id' => $this->honey->id, 'variant_id' => null, 'quantity' => 1]]);
    $admin = staff(Role::Admin);
    $this->actingAs($admin)->get(adminUrl('orders?status=delivered'))->assertOk()->assertSee($order->order_number)->assertSee('Walk-in customer');
    $this->actingAs($admin)->get(adminUrl('orders/'.$order->order_number))->assertOk()->assertSee('Counter sale')->assertSee('Cash at the counter');
    expect(OrderEditor::isEditable($order))->toBeFalse();
});

it('is taken back only at the counter, never on the order page or in the orders list', function () {
    $order = ($this->sale)([['product_id' => $this->honey->id, 'variant_id' => null, 'quantity' => 3]]);
    app(CounterReturns::class)->handle($order, [$order->items->first()->id => 1], 'cash', 'Cracked', $this->cashier);
    $payment = Payment::query()->where('order_id', $order->id)->sole();
    $books = fn () => [$order->fresh()->status, $order->fresh()->paid_amount, $this->honey->fresh()->stock, $this->honey->fresh()->sold_count, app(CashDrawer::class)->totals($this->drawer)['expected']];
    $before = $books();
    expect($before)->toBe([OrderStatus::Delivered, 100000, 3, 2, 200000]);

    $admin = staff(Role::Admin);
    expect($order->fresh()->nextSteps())->toBe([])
        ->and(fn () => app(OrderStatusService::class)->transition($order, OrderStatus::Returned, $admin, correction: true))->toThrow(InvalidArgumentException::class, 'sold at the counter');
    Livewire::actingAs($admin)->test(OrderPage::class, ['order' => $order])->assertSee(Order::COUNTER_ONLY)->assertDontSee('Refund reason')
        ->call('changeStatus', 'returned')->call('changeStatus', 'returned')->assertHasErrors('status')
        ->set('correctTo', 'pending')->call('correctStatus')->assertHasErrors('status')
        ->set('refundAmount', '500')->set('refundReason', 'Cracked')->call('refundPayment', $payment->id)->assertHasErrors('payment');
    expect($books())->toBe($before)->and(Refund::query()->count())->toBe(1);
});

it('adds the exact variation when its SKU is scanned', function () {
    Livewire::actingAs($this->cashier)->test(ProductPicker::class)->set('search', 'shirt-l')
        ->assertSee('Shirt — L')->assertDontSee('Shirt — M')
        ->set('search', 'shirt')->assertSee('Shirt — M')->assertSee('Shirt — L');

    settings()->set('modules.counter', false);
    Livewire::actingAs($this->cashier->fresh())->test(Sell::class)->assertNotFound();
});

it('needs an open drawer and shows what is missing when it is closed', function () {
    $other = staff(Role::Sales);
    expect(fn () => app(SellAtCounter::class)->handle(new CounterSale(token: (string) Str::uuid(), items: [['product_id' => $this->honey->id, 'variant_id' => null, 'quantity' => 1]], method: 'cash'), $other))
        ->toThrow(CounterException::class, 'Open your cash drawer first.');
    Livewire::actingAs($other)->test(Sell::class)->assertSee('Open your cash drawer')->assertDontSee('Complete sale')
        ->set('openingCash', 'lots')->call('openDrawer')->assertHasErrors('openingCash')
        ->set('openingCash', '500')->call('openDrawer')->assertHasNoErrors()->assertSee('Complete sale');
    expect(fn () => app(CashDrawer::class)->open($other, 0))->toThrow(CounterException::class, 'already open');

    ($this->sale)([['product_id' => $this->honey->id, 'variant_id' => null, 'quantity' => 2]]);
    ($this->sale)([['product_id' => $this->honey->id, 'variant_id' => null, 'quantity' => 1]], ['method' => 'bkash']);
    $totals = app(CashDrawer::class)->totals($this->drawer);
    expect($totals)->toBe(['sales' => 2, 'methods' => ['cash' => 100000, 'bkash' => 50000, 'nagad' => 0, 'card' => 0], 'cash' => 100000, 'returned' => ['cash' => 0, 'bkash' => 0, 'nagad' => 0, 'card' => 0], 'expected' => 200000]);

    // ৳50 short: a note is needed, then the difference is kept.
    $page = Livewire::actingAs($this->cashier)->test(Sell::class)->call('startClose')->assertSee('Cash that should be in the drawer')
        ->set('countedCash', '1950')->assertSee('৳50 missing')->call('closeDrawer')->assertHasErrors('closeNote');
    expect($this->drawer->fresh()->isOpen())->toBeTrue();
    $page->set('closeNote', 'Gave ৳50 change twice')->call('closeDrawer')->assertHasNoErrors()->assertRedirect();
    $closed = $this->drawer->fresh();
    expect([$closed->expected_cash, $closed->counted_cash, $closed->difference(), $closed->is_open])->toBe([200000, 195000, -5000, null])
        ->and(fn () => ($this->sale)([['product_id' => $this->honey->id, 'variant_id' => null, 'quantity' => 1]]))->toThrow(CounterException::class, 'Open your cash drawer first.');

    // The report: the cashier's own, and staff who see reports; the list for those only.
    $this->actingAs($this->cashier)->get(adminUrl('counter/drawers/'.$closed->id))->assertOk()->assertSee('Missing')->assertSee('৳50')->assertSee('Gave ৳50 change twice');
    $this->actingAs($other)->get(adminUrl('counter/drawers/'.$closed->id))->assertForbidden();
    $this->actingAs($this->cashier)->get(adminUrl('counter/drawers'))->assertForbidden();
    $manager = staff(Role::Manager);
    $this->actingAs($manager)->get(adminUrl('counter/drawers/'.$closed->id))->assertOk();
    Livewire::actingAs($manager)->test(Drawers::class)->assertSee('Missing in the last 30 days: ৳50')
        ->set('show', 'short')->assertSee('− ৳50')->set('show', 'open')->assertDontSee('− ৳50');
    expect(CounterDrawer::query()->whereNull('closed_at')->count())->toBe(1);
});

it('takes part of a sale back, then the rest, with the money out of the drawer', function () {
    // 3 honey (৳1,500) + 1 shirt (৳800) with a ৳230 discount: the buyer paid ৳2,070.
    $order = ($this->sale)([['product_id' => $this->honey->id, 'variant_id' => null, 'quantity' => 3], ['product_id' => $this->shirt->id, 'variant_id' => $this->large->id, 'quantity' => 1]], ['staffDiscount' => 23000]);
    [$honeyLine, $shirtLine] = [$order->items->firstWhere('product_id', $this->honey->id), $order->items->firstWhere('product_id', $this->shirt->id)];
    expect([$order->total, $this->honey->fresh()->stock, $this->honey->fresh()->sold_count])->toBe([207000, 2, 3]);

    // One honey back: its share of what was paid (৳500 × 2070/2300 = ৳450), as cash from the drawer.
    $page = Livewire::actingAs($this->cashier)->test(Sell::class)->call('startReturn')
        ->set('returnNumber', 'nothing')->call('findSale')->assertHasErrors('returnNumber')
        ->set('returnNumber', strtolower(Str::after($order->order_number, '-')))->call('findSale')->assertHasNoErrors()
        ->set('returnNumber', strtolower($order->order_number))->call('findSale')->assertHasNoErrors()->assertSee('3 can come back')
        ->set('returnUnits.'.$honeyLine->id, '1')->assertSee('Give back: ৳450')
        ->call('makeReturn')->assertHasErrors('returnReason')
        ->set('returnReason', 'Bottle cracked')->call('makeReturn')->assertHasNoErrors()->assertSet('returning', false);
    $order->refresh();
    expect([$order->status, $order->paid_amount, $order->payment_status])->toBe([OrderStatus::Delivered, 162000, 'partial'])
        ->and([$this->honey->fresh()->stock, $this->honey->fresh()->sold_count])->toBe([3, 2])
        ->and(app(CashDrawer::class)->totals($this->drawer)['expected'])->toBe(100000 + 207000 - 45000)
        ->and(Refund::query()->sole()->status)->toBe('manual');

    // Too many, or nothing: refused.
    expect(fn () => app(CounterReturns::class)->handle($order, [$honeyLine->id => 3], 'cash', 'x', $this->cashier))->toThrow(CounterException::class, 'More is coming back')
        ->and(fn () => app(CounterReturns::class)->handle($order, [$honeyLine->id => 0], 'cash', 'x', $this->cashier))->toThrow(CounterException::class, 'Choose what comes back.');

    // The rest: all the money left goes back, and the sale no longer counts.
    $back = app(CounterReturns::class)->handle($order, [$honeyLine->id => 2, $shirtLine->id => 1], 'bkash', 'Changed mind', $this->cashier);
    $order->refresh();
    expect($back->amount)->toBe(162000)
        ->and([$order->status, $order->paid_amount])->toBe([OrderStatus::Returned, 0])
        ->and([$this->honey->fresh()->stock, $this->large->fresh()->stock, $this->honey->fresh()->sold_count])->toBe([5, 3, 0])
        ->and(app(CashDrawer::class)->totals($this->drawer)['expected'])->toBe(100000 + 207000 - 45000) // bKash is not cash
        ->and(fn () => app(CounterReturns::class)->handle($order, [$honeyLine->id => 1], 'cash', 'x', $this->cashier))->toThrow(CounterException::class, 'nothing more can come back');
    $this->actingAs($this->cashier)->get(adminUrl('counter/drawers/'.$this->drawer->id))->assertSee('Cash given back');
});

it('takes back only counter sales, from a cashier with an open drawer', function () {
    $order = ($this->sale)([['product_id' => $this->honey->id, 'variant_id' => null, 'quantity' => 1]]);
    $line = $order->items->first();
    expect(fn () => app(CounterReturns::class)->handle($order, [$line->id => 1], 'cash', 'x', staff(Role::Sales)))->toThrow(CounterException::class, 'Open your cash drawer first.');
    $web = $order->replicate()->forceFill(['source' => 'web', 'order_number' => 'HS-WEB1', 'tracking_key' => 'k2', 'checkout_token' => (string) Str::uuid()]);
    $web->save();
    expect(fn () => app(CounterReturns::class)->handle($web, [$line->id => 1], 'cash', 'x', $this->cashier))->toThrow(CounterException::class, 'Only counter sales');
    Livewire::actingAs($this->cashier)->test(Sell::class)->call('startReturn')->set('returnNumber', 'HS-WEB1')->call('findSale')->assertHasErrors('returnNumber');
});

it('counts what came back out of the sales, and keeps counter sales out of courier figures', function () {
    $stats = fn () => new DashboardStats('today');
    $order = ($this->sale)([['product_id' => $this->honey->id, 'variant_id' => null, 'quantity' => 2]]);
    expect($stats()->strip()['sales'][0])->toBe(100000)
        ->and($stats()->rates()['delivered'])->toBeNull() // no parcel finished
        ->and(collect($stats()->parcelMoney())->firstWhere('key', 'delivered')['count'] ?? 0)->toBe(0);

    app(CounterReturns::class)->handle($order, [$order->items->first()->id => 1], 'cash', 'Cracked', $this->cashier);
    expect($stats()->strip()['sales'][0])->toBe(50000)
        ->and($stats()->monthSales())->toBe(50000)
        ->and(array_sum($stats()->salesSeries()['this']))->toBe(50000);
});

it('lets a manager close a drawer the cashier forgot', function () {
    ($this->sale)([['product_id' => $this->honey->id, 'variant_id' => null, 'quantity' => 1]]);
    $manager = staff(Role::Manager);
    Livewire::actingAs($manager)->test(Drawers::class)->assertSee('Close')
        ->call('startClose', $this->drawer->id)->assertSee('Cash that should be in the drawer: ৳1,500')
        ->set('countedCash', '1500')->call('closeFor')->assertHasErrors('closeNote')
        ->set('closeNote', 'Rina went home')->call('closeFor')->assertHasNoErrors()->assertSet('closingId', null);
    $closed = $this->drawer->fresh();
    expect([$closed->isOpen(), $closed->difference(), $closed->closed_by, $closed->note])->toBe([false, 0, $manager->id, 'Rina went home']);

    $this->actingAs($manager)->get(adminUrl('counter/drawers/'.$closed->id))->assertSee('by '.$manager->name);
    Livewire::actingAs($this->cashier)->test(Drawers::class)->assertForbidden();
});
