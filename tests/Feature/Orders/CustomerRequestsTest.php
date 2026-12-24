<?php

use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Finance\ProfitReport;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Orders\OrderStatusService;
use App\Domain\Payments\Models\Payment;
use App\Domain\Reports\Attention;
use App\Domain\Returns\CustomerRequests;
use App\Domain\Returns\Models\CustomerRequest;
use App\Domain\Returns\Models\OrderReturn;
use App\Domain\Returns\ReturnedGoods;
use App\Domain\Returns\ReturnException;
use App\Domain\Shipping\Models\District;
use App\Domain\Shipping\Models\Shipment;
use App\Livewire\Admin\OrderRequests\Index;
use App\Livewire\Admin\Orders\Returns;
use App\Livewire\Admin\Settings\OrderGeneral;
use App\Livewire\Storefront\OrderRequests;
use App\Livewire\Storefront\TrackOrder;
use Carbon\CarbonImmutable;
use Database\Seeders\LocationSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

/* | Customers cancel, return and exchange; staff answer; goods come back item by item. */

beforeEach(function () {
    $this->seed(LocationSeeder::class);
    $this->ghee = Product::query()->create(['type' => 'simple', 'name' => 'Ghee', 'slug' => 'ghee', 'price' => 90000, 'cost_price' => 50000, 'track_stock' => true, 'status' => 'active', 'published_at' => now()->subDay()]);
    $this->oil = Product::query()->create(['type' => 'simple', 'name' => 'Oil', 'slug' => 'oil', 'price' => 30000, 'cost_price' => 20000, 'track_stock' => true, 'status' => 'active', 'published_at' => now()->subDay()]);
    foreach ([$this->ghee, $this->oil] as $p) {
        $p->forceFill(['stock' => 10])->save();
    }
    $this->requests = app(CustomerRequests::class);
    $this->goods = app(ReturnedGoods::class);
    /** 2 ghee and 1 oil: $2,100 of goods, cost $1,200. */
    $this->place = fn (): Order => app(PlaceOrder::class)->handle(new OrderRequest(
        checkoutToken: (string) Str::uuid(),
        items: [['product_id' => $this->ghee->id, 'variant_id' => null, 'quantity' => 2], ['product_id' => $this->oil->id, 'variant_id' => null, 'quantity' => 1]],
        name: 'Rahima', phone: '01712345678', address: 'House 4', districtId: District::query()->where('name', 'Dhaka')->value('id'), thanaId: null,
    ))->fresh();
    $this->move = function (Order $order, OrderStatus ...$steps): Order {
        foreach ($steps as $step) {
            app(OrderStatusService::class)->transition($order, $step);
        }

        return $order->fresh();
    };
    $this->delivered = fn (): Order => ($this->move)(($this->place)(), OrderStatus::Confirmed, OrderStatus::ReadyToShip, OrderStatus::Shipped, OrderStatus::Delivered);
    $this->item = fn (Order $order, Product $p): int => (int) OrderItem::query()->where('order_id', $order->id)->where('product_id', $p->id)->value('id');
    $this->stock = fn (): array => [$this->ghee->fresh()->stock, $this->oil->fresh()->stock];
    $this->sold = fn (): array => [$this->ghee->fresh()->sold_count, $this->oil->fresh()->sold_count];
    $this->profit = fn (Order $order) => app(ProfitReport::class)->orders(CarbonImmutable::now())->firstWhere('id', $order->id);
});

it('lets a customer cancel at once before the shop confirms, and puts the stock back', function () {
    $order = ($this->place)();
    expect(($this->stock)())->toBe([8, 9]);

    Livewire::withQueryParams(['order' => $order->order_number, 'key' => $order->tracking_key])->test(TrackOrder::class)->assertSee(__('Cancel this order'));
    Livewire::test(OrderRequests::class, ['orderId' => $order->id])
        ->call('open', 'cancel')->call('send')->assertHasErrors('reason')
        ->set('reason', 'Ordered by mistake')->call('send')->assertHasNoErrors()->assertDispatched('order-changed')->assertSee(__('Your order is cancelled.'));

    expect($order->fresh()->status)->toBe(OrderStatus::Cancelled)->and(($this->stock)())->toBe([10, 10])
        ->and($order->history()->get()->last()->note)->toContain('Cancelled by the customer: Ordered by mistake')
        ->and(CustomerRequest::query()->count())->toBe(0);
});

it('asks the shop once the order is confirmed, and cancels when staff say yes', function () {
    $order = ($this->move)(($this->place)(), OrderStatus::Confirmed);
    expect($this->requests->cancel($order, 'Other', 'I am away', null))->toBeFalse()
        ->and($order->fresh()->status)->toBe(OrderStatus::Confirmed)
        ->and(fn () => $this->requests->cancel($order, 'Other', null, null))->toThrow(ReturnException::class); // one at a time
    $request = CustomerRequest::query()->sole();
    $manager = staff(Role::Manager);
    expect(Attention::for($manager)->counts()['requests'])->toBe(1);

    Livewire::actingAs($manager)->test(Index::class)->assertSee($order->order_number)->assertSee('I am away');
    Livewire::test(Returns::class, ['order' => $order])->call('refuse', $request->id)->assertHasErrors('replies.'.$request->id) // needs a why
        ->call('approve', $request->id)->assertHasNoErrors()->assertRedirect(route('admin.orders.show', $order));

    expect($order->fresh()->status)->toBe(OrderStatus::Cancelled)->and($request->fresh()->status)->toBe('done')->and(($this->stock)())->toBe([10, 10]);
});

it('does not cancel a parcel that is booked or sent', function () {
    $order = ($this->move)(($this->place)(), OrderStatus::Confirmed, OrderStatus::ReadyToShip);
    $this->requests->cancel($order, 'Other', null, null);
    $request = CustomerRequest::query()->sole();
    $parcel = (new Shipment)->forceFill(['order_id' => $order->id, 'courier' => 'steadfast', 'consignment_id' => 'C1', 'status' => 'pending', 'is_active' => true]);
    $parcel->save();
    expect(fn () => $this->requests->approve($request, null, staff(Role::Manager)))->toThrow(ReturnException::class, 'Cancel the parcel first');

    $parcel->forceFill(['is_active' => false])->save();
    $order = ($this->move)($order, OrderStatus::Shipped);
    expect(fn () => $this->requests->approve($request, null, staff(Role::Manager)))->toThrow(ReturnException::class)
        ->and($this->requests->cancelMode($order))->toBeNull();

    // Delivered before anybody answered: the request closes by itself.
    ($this->move)($order, OrderStatus::Delivered);
    expect($request->fresh()->status)->toBe('refused');
});

it('closes the request when the order is cancelled another way', function () {
    $order = ($this->move)(($this->place)(), OrderStatus::Confirmed);
    $this->requests->cancel($order, 'Other', null, null);
    ($this->move)($order, OrderStatus::Cancelled);
    expect(CustomerRequest::query()->sole()->status)->toBe('done');
});

it('takes returns only when switched on, in time, for what was received', function () {
    $order = ($this->delivered)();
    $ghee = ($this->item)($order, $this->ghee);
    $ask = fn (array $units) => $this->requests->askReturn($order->fresh(), 'return', $units, 'Wrong item', null, [], null);
    expect($this->requests->returnableUntil($order))->toBeNull()->and(fn () => $ask([$ghee => 1]))->toThrow(ReturnException::class);

    settings()->set('orders.customer_returns', true);
    settings()->set('orders.return_days', 3);
    expect(fn () => $ask([$ghee => 3]))->toThrow(ReturnException::class)
        ->and(fn () => $ask([$ghee => 0]))->toThrow(ReturnException::class)
        ->and(fn () => $ask([999999 => 1]))->toThrow(ReturnException::class);
    $this->travel(4)->days();
    expect(fn () => $ask([$ghee => 1]))->toThrow(ReturnException::class);
    $this->travel(-2)->days();
    expect($ask([$ghee => 1])->status)->toBe('waiting')->and(fn () => $ask([$ghee => 1]))->toThrow(ReturnException::class);
});

it('sends a return with a photo from the tracking page, and shows the answer there', function () {
    Storage::fake('public');
    settings()->set('orders.customer_returns', true);
    $order = ($this->delivered)();
    $ghee = ($this->item)($order, $this->ghee);
    $page = Livewire::test(OrderRequests::class, ['orderId' => $order->id])->call('open', 'return')
        ->set('units.'.$ghee, 1)->set('reason', 'Damaged or broken')->set('details', '<b>Leaking</b>')
        ->set('photos', [UploadedFile::fake()->create('virus.php', 5)])->assertHasErrors()
        ->set('photos', [UploadedFile::fake()->image('jar.jpg', 600, 600)])->call('send')->assertHasNoErrors();
    $request = CustomerRequest::query()->sole();
    expect($request->details)->toBe('Leaking')->and($request->photos)->toHaveCount(1);
    Storage::disk('public')->assertExists($request->photos[0]['large']);

    $this->requests->approve($request, 'Send it to Mirpur 10', staff(Role::Manager));
    $page->call('$refresh')->assertSee('Send it to Mirpur 10')->assertDontSee(__('Return items'));
});

it('keeps other people\'s orders and requests out of reach', function () {
    $order = ($this->move)(($this->place)(), OrderStatus::Confirmed);
    $other = ($this->place)();
    $this->requests->cancel($order, 'Other', null, null);
    $page = Livewire::test(OrderRequests::class, ['orderId' => $other->id]);
    expect(fn () => $page->set('orderId', $order->id))->toThrow(CannotUpdateLockedPropertyException::class);
    try {
        Livewire::test(OrderRequests::class, ['orderId' => $other->id])->call('withdraw', CustomerRequest::query()->value('id'));
    } catch (Throwable) {
    }
    expect(CustomerRequest::query()->sole()->status)->toBe('waiting');
});

it('puts good items back, writes off damaged ones, and keeps the order delivered while some stay with the customer', function () {
    $order = ($this->delivered)();
    [$ghee, $oil] = [($this->item)($order, $this->ghee), ($this->item)($order, $this->oil)];
    $soldBefore = ($this->sold)();
    Livewire::actingAs(staff(Role::Admin))->test(Returns::class, ['order' => $order])->call('startReceive')
        ->set('good.'.$ghee, 1)->set('damaged.'.$oil, 1)->set('amount', '1200')->call('receive')->assertHasNoErrors();

    expect($order->fresh()->status)->toBe(OrderStatus::Delivered)->and(($this->stock)())->toBe([9, 9])
        ->and(($this->sold)())->toBe([$soldBefore[0] - 1, $soldBefore[1] - 1]);
    // One ghee kept: total less $1,200; its cost $500; the damaged oil is lost.
    expect(($this->profit)($order))->toMatchArray(['sales' => $order->total - 120000, 'goods' => 50000, 'lost' => 20000]);
    $products = app(ProfitReport::class)->products(CarbonImmutable::now());
    expect($products->pluck('units', 'name')->all())->toBe(['Ghee' => 1])->and($products->first()->goods)->toBe(50000);

    // The rest, later: nothing is counted twice, and the order becomes Returned.
    $this->goods->record($order->fresh(), [$ghee => 1], [], 0, false, null, staff(Role::Admin));
    expect($order->fresh()->status)->toBe(OrderStatus::Returned)->and(($this->stock)())->toBe([10, 9])
        ->and(($this->sold)())->toBe([$soldBefore[0] - 2, $soldBefore[1] - 1])
        ->and(($this->profit)($order))->toMatchArray(['goods' => 0, 'lost' => 20000]);
    expect(fn () => $this->goods->record($order->fresh(), [$ghee => 1], [], 0, false, null, staff(Role::Admin)))->toThrow(ReturnException::class);
});

it('never puts the same units back twice when the whole order is marked Returned afterwards', function () {
    $order = ($this->delivered)();
    $this->goods->record($order, [($this->item)($order, $this->ghee) => 1], [], 0, false, null, staff(Role::Admin));
    ($this->move)($order->fresh(), OrderStatus::Returned);
    expect(($this->stock)())->toBe([10, 10]);
    // A mistake, corrected: only what the customer still has is taken out again.
    app(OrderStatusService::class)->transition($order->fresh(), OrderStatus::Delivered, correction: true);
    expect(($this->stock)())->toBe([9, 9]);
});

it('makes the profit of a partly delivered order right once staff record what came back', function () {
    $order = ($this->move)(($this->place)(), OrderStatus::Confirmed, OrderStatus::ReadyToShip, OrderStatus::Shipped, OrderStatus::PartialDelivered);
    $order->forceFill(['paid_amount' => 90000])->save();
    expect(($this->profit)($order))->toMatchArray(['goods' => 120000, 'partly' => true]);
    $this->goods->record($order, [($this->item)($order, $this->ghee) => 1, ($this->item)($order, $this->oil) => 1], [], 0, false, null, staff(Role::Admin));
    expect(($this->profit)($order))->toMatchArray(['sales' => 90000, 'goods' => 50000, 'partly' => false])->and(($this->stock)())->toBe([9, 10]);
});

it('keeps the sale after an exchange, even when everything came back', function () {
    settings()->set('orders.customer_returns', true);
    $order = ($this->delivered)();
    [$ghee, $oil] = [($this->item)($order, $this->ghee), ($this->item)($order, $this->oil)];
    $request = $this->requests->askReturn($order, 'exchange', [$ghee => 2, $oil => 1], 'Wrong item', 'Two honey please', [], null);
    $admin = staff(Role::Admin);
    expect(fn () => $this->goods->record($order, [$ghee => 2], [], 0, true, null, $admin, $request))->toThrow(ReturnException::class); // not accepted yet
    $this->requests->approve($request, null, $admin);
    Livewire::actingAs($admin)->test(Returns::class, ['order' => $order])->call('startReceive', $request->id)->assertSet('good.'.$ghee, 2)->assertSet('exchange', true)->call('receive')->assertHasNoErrors();
    expect($order->fresh()->status)->toBe(OrderStatus::Delivered)->and($request->fresh()->status)->toBe('done')->and(($this->stock)())->toBe([10, 10])
        ->and(($this->profit)($order))->toMatchArray(['sales' => $order->total, 'goods' => 0]);
});

it('takes money given back off a recorded payment, and never gives back more than the order', function () {
    $order = ($this->delivered)();
    $payment = (new Payment)->forceFill(['order_id' => $order->id, 'gateway' => 'bkash', 'purpose' => 'full', 'attempt_id' => Str::random(20), 'amount' => $order->total, 'status' => 'paid']);
    $payment->save();
    $order->forceFill(['paid_amount' => $order->total])->save();
    $ghee = ($this->item)($order, $this->ghee);
    $admin = staff(Role::Admin);
    $this->goods->record($order, [$ghee => 1], [], 90000, false, null, $admin);
    expect($order->fresh()->paid_amount)->toBe($order->total - 90000)->and($payment->refunds()->sole()->status)->toBe('manual')
        ->and(OrderReturn::query()->sole()->refund_id)->not->toBeNull()
        ->and(($this->profit)($order)['sales'])->toBe($order->total - 90000); // once, not twice
    expect(fn () => $this->goods->record($order->fresh(), [$ghee => 1], [], $order->total, false, null, $admin))->toThrow(ReturnException::class)
        ->and(($this->stock)())->toBe([9, 9]); // refused as a whole
});

it('suggests the share of the goods after discounts and without delivery', function () {
    $order = ($this->delivered)();
    $order->forceFill(['total' => $order->total - 21000, 'discount_amount' => 21000])->save(); // 10% off $2,100
    expect(ReturnedGoods::worth($order->fresh('items'), [($this->item)($order, $this->ghee) => 1]))->toBe(81000);
});

it('lets only staff who handle money give it back, and only staff with orders answer', function () {
    $order = ($this->delivered)();
    $ghee = ($this->item)($order, $this->ghee);
    Livewire::actingAs(staff(Role::Manager))->test(Returns::class, ['order' => $order])->call('startReceive')->assertDontSee('Money you gave back')
        ->set('good.'.$ghee, 1)->set('amount', '100')->call('receive')->assertForbidden();
    expect(OrderReturn::query()->count())->toBe(0);
    $this->actingAs(staff(Role::Moderator))->get(route('admin.requests'))->assertForbidden();
});

it('saves the settings', function () {
    Livewire::actingAs(staff(Role::Admin))->test(OrderGeneral::class)->assertSet('customerCancel', true)->assertSet('customerReturns', false)
        ->set('returnDays', '0')->call('save')->assertHasErrors('returnDays')
        ->set('returnDays', '10')->set('customerReturns', true)->set('customerCancel', false)->call('save')->assertHasNoErrors();
    expect(CustomerRequests::returnDays())->toBe(10)->and($this->requests->cancelMode(($this->place)()))->toBeNull();
});
