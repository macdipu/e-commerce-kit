<?php

use App\Domain\Access\Role;
use App\Domain\Cart\CartService;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\CheckoutException;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Finance\ProfitReport;
use App\Domain\Handover\Handover;
use App\Domain\Messaging\Models\SmsMessage;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderStatusService;
use App\Domain\OrderSync\Models\OrderSyncRecord;
use App\Domain\Payments\Models\Payment;
use App\Domain\Shipping\Models\District;
use App\Domain\Shipping\Models\Shipment;
use App\Domain\Shipping\ShipmentService;
use App\Livewire\Admin\Orders\Create;
use App\Livewire\Admin\Orders\Edit;
use App\Livewire\Admin\Orders\Index;
use App\Livewire\Admin\Orders\Show;
use App\Livewire\Admin\Settings\Delivery;
use App\Livewire\Storefront\Checkout;
use Carbon\CarbonImmutable;
use Database\Seeders\LocationSeeder;
use Illuminate\Support\Str;
use Livewire\Livewire;

/* | "Collect from the shop": no address, no delivery charge, no courier; ready, then handed over. */

beforeEach(function () {
    $this->seed(LocationSeeder::class);
    $this->ghee = Product::query()->create(['type' => 'simple', 'name' => 'Ghee', 'slug' => 'ghee', 'price' => 98700, 'cost_price' => 60000, 'track_stock' => true, 'status' => 'active', 'published_at' => now()->subDay()]);
    $this->ghee->forceFill(['stock' => 20])->save();
    $this->dhaka = District::query()->where('name', 'Dhaka')->value('id');
    settings()->set('modules.pickup', true);
    settings()->set('business.address', 'Shop 5, New Market');
    $this->place = fn (string $handover = Handover::PICKUP): Order => app(PlaceOrder::class)->handle(new OrderRequest(
        checkoutToken: (string) Str::uuid(), items: [['product_id' => $this->ghee->id, 'variant_id' => null, 'quantity' => 1]],
        name: 'Rahima', phone: '01712345678', address: 'House 4', districtId: $this->dhaka, thanaId: null, deliveryChargeOverride: 9900, handover: $handover,
    ))->fresh();
    $this->move = fn (Order $order, OrderStatus $to) => app(OrderStatusService::class)->transition($order->fresh(), $to, staff(Role::Admin));
});

it('takes an order without an address or delivery charge', function () {
    app(CartService::class)->add($this->ghee, null, 1);
    Livewire::test(Checkout::class)->set('districtId', $this->dhaka)->assertSet('handover', 'delivery')
        ->set('handover', 'pickup')->assertSee('Shop 5, New Market')->assertDontSee(__('Select district'))
        ->set('name', 'Rahima')->set('phone', '01712345675')->call('placeOrder')->assertHasNoErrors();

    $order = Order::query()->sole();
    expect($order->handover)->toBe('pickup')->and($order->delivery_charge)->toBe(0)->and($order->total)->toBe(98700)
        ->and([$order->shipping_address, $order->district_id, $order->delivery_zone_id])->toBe(['', null, null]);
    $this->get(route('orders.thanks', ['order' => $order->order_number, 'key' => $order->tracking_key]))->assertOk()
        ->assertSee('Shop 5, New Market')->assertSee(__('To pay when you collect'));
});

it('still needs an address for a delivery', function () {
    app(CartService::class)->add($this->ghee, null, 1);
    Livewire::test(Checkout::class)->set('name', 'Rahima')->set('phone', '01712345675')->call('placeOrder')->assertHasErrors(['address', 'districtId']);
});

it('is not offered while the module is off, whatever the form sends', function () {
    settings()->set('modules.pickup', false);
    app(CartService::class)->add($this->ghee, null, 1);
    Livewire::test(Checkout::class)->assertDontSee(__('Collect from the shop'))->set('handover', 'pickup')->assertSet('handover', 'delivery');

    expect(fn () => ($this->place)())->toThrow(CheckoutException::class)->and(Order::query()->count())->toBe(0);
});

it('never keeps an address or charge that was sent along', function () {
    $order = ($this->place)();

    expect([$order->shipping_address, $order->district_id, $order->delivery_charge])->toBe(['', null, 0]);
});

it('goes from ready to handed over, and never on the way', function () {
    $order = ($this->place)();
    ($this->move)($order, OrderStatus::Confirmed);
    ($this->move)($order, OrderStatus::ReadyToShip);

    expect(fn () => ($this->move)($order, OrderStatus::Shipped))->toThrow(InvalidArgumentException::class)
        ->and($order->fresh()->stepLabel())->toBe('Ready to collect');
    $this->get(route('orders.track', ['order' => $order->order_number, 'key' => $order->tracking_key]))->assertOk()->assertSee(__('Ready to collect'));

    ($this->move)($order, OrderStatus::Delivered);
    expect($order->fresh()->delivered_at)->not->toBeNull()->and($order->fresh()->shipped_at)->toBeNull();

    $delivery = ($this->place)(Handover::DELIVERY);
    ($this->move)($delivery, OrderStatus::Confirmed);
    expect(fn () => ($this->move)($delivery, OrderStatus::Delivered))->toThrow(InvalidArgumentException::class);
});

it('takes the money and hands over in one step, once', function () {
    $order = ($this->place)();
    $page = Livewire::actingAs(staff(Role::Admin))->test(Show::class, ['order' => $order])->call('handOver')->assertHasErrors('status');
    expect($order->fresh()->paid_amount)->toBe(0);

    ($this->move)($order, OrderStatus::Confirmed);
    $page->call('handOver')->assertHasNoErrors()->call('handOver')->assertHasErrors('status');

    $order->refresh();
    expect($order->status)->toBe(OrderStatus::Delivered)->and($order->payment_status)->toBe('paid')->and($order->paid_amount)->toBe(98700)
        ->and(Payment::query()->sole()->gateway)->toBe(Payment::CASH);
    $month = app(ProfitReport::class)->orders(CarbonImmutable::now())->sole();
    expect($month['no_courier'])->toBeFalse()->and($month['profit'])->toBe(38700);
});

it('cannot hand over an order that is delivered', function () {
    $order = ($this->place)(Handover::DELIVERY);
    ($this->move)($order, OrderStatus::Confirmed);
    Livewire::actingAs(staff(Role::Admin))->test(Show::class, ['order' => $order->fresh()])->call('handOver')->assertHasErrors('status');

    expect($order->fresh()->status)->toBe(OrderStatus::Confirmed)->and(Payment::query()->count())->toBe(0);
});

it('needs no courier and is not sent to EcomDrive', function () {
    settings()->set('order_sync.enabled', true);
    settings()->set('order_sync.provider', 'mock');
    $order = ($this->place)();
    ($this->move)($order, OrderStatus::Confirmed);

    expect(fn () => app(ShipmentService::class)->book($order->fresh(), 'mock', staff(Role::Admin)))->toThrow(Exception::class, 'needs no courier')
        ->and(Shipment::query()->count())->toBe(0)->and(OrderSyncRecord::query()->count())->toBe(0);
    Livewire::actingAs(staff(Role::Admin))->test(Show::class, ['order' => $order->fresh()])->assertSee('No courier is needed')->assertDontSee('Book with')
        ->call('bookCourier')->assertHasErrors('courier');
    Livewire::test(Index::class)->assertSee('Collect from the shop')->assertDontSee('Book courier');
});

it('tells the customer when it is ready, not that it was delivered', function () {
    settings()->set('sms.notify_order_delivered', true);
    $order = ($this->place)();
    foreach ([OrderStatus::Confirmed, OrderStatus::ReadyToShip, OrderStatus::Delivered] as $to) {
        ($this->move)($order, $to);
    }

    expect(SmsMessage::query()->pluck('event')->all())->toContain('order_ready')->not->toContain('order_delivered');
});

it('can be chosen by staff, and changed to a delivery and back', function () {
    $by = staff(Role::Admin);
    Livewire::actingAs($by)->test(Create::class)->call('addItem', $this->ghee->id)->set('name', 'Karim')->set('phone', '01812345678')
        ->call('save')->assertHasErrors(['address', 'districtId'])
        ->set('handover', 'pickup')->set('deliveryChargeOverride', '80')->call('save')->assertHasNoErrors();
    $order = Order::query()->sole();
    expect($order->total)->toBe(98700)->and($order->handover)->toBe('pickup');

    settings()->set('modules.pickup', false); // the order keeps it although the shop stopped offering it
    Livewire::test(Edit::class, ['order' => $order])->set('note', 'Call first')->call('save')->assertHasNoErrors();
    expect($order->fresh()->handover)->toBe('pickup');

    Livewire::test(Edit::class, ['order' => $order->fresh()])->set('handover', 'delivery')->call('save')->assertHasErrors('address')
        ->set('address', 'House 1')->set('districtId', $this->dhaka)->set('deliveryCharge', '60')->call('save')->assertHasNoErrors();
    expect($order->fresh()->handover)->toBe('delivery')->and($order->fresh()->total)->toBe(104700);

    Livewire::test(Edit::class, ['order' => $order->fresh()])->set('handover', 'pickup')->call('save')->assertHasErrors('handover');
    settings()->set('modules.pickup', true);
    Livewire::test(Edit::class, ['order' => $order->fresh()])->set('handover', 'pickup')->call('save')->assertHasNoErrors();
    expect($order->fresh()->total)->toBe(98700)->and($order->fresh()->shipping_address)->toBe('');
});

it('prints and shows the place in the settings', function () {
    $order = ($this->place)();
    $this->actingAs(staff(Role::SuperAdmin));
    $this->get(route('admin.orders.invoices', ['ids' => $order->id]))->assertOk()->assertSee('Collect from the shop');

    Livewire::test(Delivery::class)->set('pickupAddress', 'Gate 2')->set('pickupNote', 'Open 10 to 8')->call('save')->assertHasNoErrors();
    expect(Handover::pickupAddress())->toBe('Gate 2')->and(Handover::pickupNote())->toBe('Open 10 to 8');
    settings()->set('modules.pickup', false);
    Livewire::test(Delivery::class)->assertDontSee('Where to collect');
});
