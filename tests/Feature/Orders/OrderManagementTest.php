<?php

use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Fraud\Models\CourierHistory;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderStatusService;
use App\Domain\Shipping\Models\District;
use App\Domain\Support\Money;
use App\Livewire\Admin\Orders\Create;
use App\Livewire\Admin\Orders\Index;
use App\Livewire\Admin\Orders\Show;
use Database\Seeders\LocationSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(LocationSeeder::class);
    $this->product = Product::query()->create(['type' => 'simple', 'name' => 'Honey', 'slug' => 'honey', 'price' => 60000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $this->product->forceFill(['stock' => 10])->save();
});

function placeTestOrder(Product $product, int $qty = 2, string $phone = '01712345678'): Order
{
    return app(PlaceOrder::class)->handle(new OrderRequest(
        checkoutToken: (string) Str::uuid(),
        items: [['product_id' => $product->id, 'variant_id' => null, 'quantity' => $qty]],
        name: 'Test Customer', phone: $phone, address: 'Somewhere',
        districtId: District::query()->where('name', 'Dhaka')->value('id'), thanaId: null,
    ));
}

it('moves an order through its lifecycle and records history', function () {
    $order = placeTestOrder($this->product);
    $service = app(OrderStatusService::class);
    $user = staff(Role::Sales);

    foreach ([OrderStatus::Confirmed, OrderStatus::ReadyToShip, OrderStatus::Shipped, OrderStatus::Delivered] as $s) {
        $service->transition($order, $s, $user);
    }

    $order->refresh();
    expect($order->status)->toBe(OrderStatus::Delivered)
        ->and($order->delivered_at)->not->toBeNull()
        ->and($order->history)->toHaveCount(5)
        ->and($order->customer->delivered_count)->toBe(1)
        ->and($order->customer->total_spent)->toBe($order->total);
});

it('rejects transitions that are not allowed', function () {
    $order = placeTestOrder($this->product);

    app(OrderStatusService::class)->transition($order, OrderStatus::Delivered);
})->throws(InvalidArgumentException::class);

it('returns stock on cancel exactly once and takes it again on re-open', function () {
    $order = placeTestOrder($this->product, 3);
    $service = app(OrderStatusService::class);
    expect($this->product->fresh()->stock)->toBe(7);

    $service->transition($order, OrderStatus::Cancelled);
    expect($this->product->fresh()->stock)->toBe(10);

    $service->transition($order, OrderStatus::Cancelled); // no-op
    expect($this->product->fresh()->stock)->toBe(10);

    $service->transition($order, OrderStatus::Pending);
    expect($this->product->fresh()->stock)->toBe(7)
        ->and($order->fresh()->customer->cancelled_count)->toBe(0);
});

it('counts returns against the customer delivery record', function () {
    $order = placeTestOrder($this->product);
    $service = app(OrderStatusService::class);
    foreach ([OrderStatus::Confirmed, OrderStatus::ReadyToShip, OrderStatus::Shipped, OrderStatus::Returned] as $s) {
        $service->transition($order, $s);
    }

    expect($order->fresh()->customer->returned_count)->toBe(1)
        ->and($this->product->fresh()->stock)->toBe(10);
});

it('lets sales staff update status but not moderators', function () {
    $order = placeTestOrder($this->product);

    Livewire::actingAs(staff(Role::Sales))->test(Show::class, ['order' => $order])
        ->call('changeStatus', 'confirmed')->assertHasNoErrors();
    expect($order->fresh()->status)->toBe(OrderStatus::Confirmed);

    $this->actingAs(staff(Role::Moderator))->get(adminUrl('orders/'.$order->order_number))->assertForbidden();
});

it('does not let support staff create phone orders', function () {
    $this->actingAs(staff(Role::Support))->get(adminUrl('orders/create'))->assertForbidden();
});

it('logs calls and marks unanswered pending orders as call not received', function () {
    $order = placeTestOrder($this->product);

    Livewire::actingAs(staff(Role::Sales))->test(Show::class, ['order' => $order])->call('logCall', 'no_answer');

    $order->refresh();
    expect($order->confirmation_attempts)->toBe(1)
        ->and($order->status)->toBe(OrderStatus::NoAnswer)
        ->and($order->notes()->where('type', 'call')->count())->toBe(1);
});

it('masks phone numbers for staff without the phone permission', function () {
    $order = placeTestOrder($this->product);
    $role = Spatie\Permission\Models\Role::create(['name' => 'packer', 'guard_name' => 'web']);
    $role->givePermissionTo('orders.manage');
    $packer = tap(staff())->assignRole('packer');

    $this->actingAs($packer)->get(adminUrl('orders'))->assertOk()->assertDontSee('01712345678')->assertSee('017•••••678');
    $this->actingAs($packer)->get(adminUrl('orders/'.$order->order_number))->assertOk()->assertDontSee('01712345678');
    $this->actingAs(staff(Role::Sales))->get(adminUrl('orders'))->assertSee('01712345678');
});

it('searches orders by phone in any format', function () {
    placeTestOrder($this->product, 1, '01712345678');
    placeTestOrder($this->product, 1, '01898765432');

    Livewire::actingAs(staff(Role::Sales))->test(Index::class)
        ->set('search', '+8801898765432')
        ->assertSee('01898765432')
        ->assertDontSee('01712345678');
});

it('bulk updates statuses and skips invalid ones', function () {
    $a = placeTestOrder($this->product, 1);
    $b = placeTestOrder($this->product, 1);
    app(OrderStatusService::class)->transition($b, OrderStatus::Cancelled);

    Livewire::actingAs(staff(Role::Sales))->test(Index::class)
        ->set('selected', [$a->id, $b->id])
        ->set('bulkStatus', 'confirmed')
        ->call('applyBulkStatus');

    expect($a->fresh()->status)->toBe(OrderStatus::Confirmed)
        ->and($b->fresh()->status)->toBe(OrderStatus::Cancelled);
});

it('creates a phone order from the admin panel', function () {
    Livewire::actingAs(staff(Role::Sales))->test(Create::class)
        ->call('addItem', $this->product->id)
        ->set('name', 'Phone Buyer')
        ->set('phone', '01912345678')
        ->set('address', 'Road 3')
        ->set('districtId', District::query()->where('name', 'Sylhet')->value('id'))
        ->set('deliveryChargeOverride', '0')
        ->call('save')
        ->assertHasNoErrors();

    $order = Order::query()->firstOrFail();
    expect($order->source)->toBe('phone')
        ->and($order->delivery_charge)->toBe(0)
        ->and($order->created_by)->not->toBeNull();
});

it('prints invoices only for permitted staff', function () {
    $order = placeTestOrder($this->product);

    $this->actingAs(staff(Role::Sales))->get(route('admin.orders.invoices', ['ids' => $order->id]))->assertOk()->assertSee($order->order_number);
    $this->actingAs(staff(Role::Moderator))->get(route('admin.orders.invoices', ['ids' => $order->id]))->assertForbidden();
});

it('shows the saved courier success rate, Carrybee name, Pathao rating and Steadfast record on the orders list', function () {
    placeTestOrder($this->product, phone: '01712345678');
    placeTestOrder($this->product, phone: '01812345678');
    $save = fn (string $provider, ?int $total, ?int $delivered, array $raw, int $reports = 0) => CourierHistory::query()->insert([
        'phone' => '01712345678', 'provider' => $provider, 'total' => $total, 'delivered' => $delivered,
        'cancelled' => $total === null ? null : $total - $delivered, 'success_ratio_bp' => null, 'fraud_reports' => $reports,
        'raw' => json_encode($raw), 'fetched_at' => now(),
    ]);
    $save('carrybee', 2, 2, ['customer_name' => 'Salma Akter']);
    $save('pathao', null, null, ['_label' => 'Excellent customer', '_level' => 'good']);
    $save('steadfast', 8, 6, [], 1);

    Http::fake(); // the list must never ask a courier
    $page = $this->actingAs(staff(Role::Sales))->get(adminUrl('orders'))->assertOk()
        ->assertSee('Success rate')
        ->assertSee('80%')               // (2 + 6) received of (2 + 8)
        ->assertSee('Salma Akter')
        ->assertSee('Excellent customer')
        ->assertSee('Steadfast')->assertSee('6/8')
        ->assertSee('1 fraud report')
        ->assertSee('Check record');      // the other number has no saved record
    Http::assertNothingSent();
});

it('hides the courier column from staff who may not check courier records', function () {
    placeTestOrder($this->product);
    $role = Spatie\Permission\Models\Role::create(['name' => 'packer', 'guard_name' => 'web']);
    $role->givePermissionTo('orders.manage');

    $this->actingAs(tap(staff())->assignRole('packer'))->get(adminUrl('orders'))->assertOk()
        ->assertDontSee('Success rate')->assertDontSee('Check record');
});

it('shows products with quantity, delivery charge, address and call / WhatsApp links on the orders list and order page', function () {
    $order = placeTestOrder($this->product, qty: 3);

    $list = $this->actingAs(staff(Role::Sales))->get(adminUrl('orders'))->assertOk()
        ->assertSee('Honey × 3')                               // product photo tooltip with quantity
        ->assertSee('×3')                                  // quantity badge on the product photo
        ->assertSee(Money::format($order->total))              // the design's row shows the total (delivery is on the order page)
        ->assertSee($order->shipping_address)
        ->assertSee('tel:01712345678', false)
        ->assertSee('https://wa.me/8801712345678?text=', false);

    $this->actingAs(staff(Role::Sales))->get(adminUrl('orders/'.$order->order_number))->assertOk()
        ->assertSee('https://wa.me/8801712345678?text=', false);
});

it('does not give call or WhatsApp links to staff who may not see phone numbers', function () {
    placeTestOrder($this->product);
    $role = Spatie\Permission\Models\Role::create(['name' => 'packer', 'guard_name' => 'web']);
    $role->givePermissionTo('orders.manage');

    $this->actingAs(tap(staff())->assignRole('packer'))->get(adminUrl('orders'))->assertOk()
        ->assertDontSee('tel:01712345678', false)->assertDontSee('wa.me/8801712345678', false);
});

it('checks the courier record from the orders list and shows the ring right there', function () {
    $order = placeTestOrder($this->product, phone: '01712345678');
    settings()->setMany('fraud', ['pathao_enabled' => true, 'pathao_login' => 'shop@example.com', 'mock_courier_enabled' => false]);
    settings()->set('fraud.pathao_password', 'secret', secret: true);
    CourierHistory::query()->delete(); // checkout may already have saved one
    Http::fake([
        'merchant.pathao.com/api/v1/login' => Http::response(['access_token' => 't']),
        'merchant.pathao.com/api/v1/user/success' => Http::response(['data' => ['customer_rating' => 'good_customer', 'customer' => ['successful_delivery' => 9, 'total_delivery' => 10]]]),
    ]);

    Livewire::actingAs(staff(Role::Sales))->test(Index::class)
        ->assertSee('Check record')
        ->call('checkCourier', $order->id)
        ->assertSet('courierErrors', [])
        ->assertSee('90%')->assertSee('Good customer')->assertDontSee('Check record');
});

it('says so on the row when no courier answers, and keeps the check to permitted staff', function () {
    $order = placeTestOrder($this->product);
    CourierHistory::query()->delete();
    settings()->setMany('fraud', ['pathao_enabled' => true, 'pathao_login' => 'shop@example.com', 'mock_courier_enabled' => false]);
    settings()->set('fraud.pathao_password', 'secret', secret: true);
    Http::fake(['*' => Http::response('', 503)]);

    Livewire::actingAs(staff(Role::Sales))->test(Index::class)
        ->call('checkCourier', $order->id)
        ->assertSet('courierErrors.'.$order->id, 'Couriers did not answer. Try again later.')
        ->assertSee('Couriers did not answer');

    $role = Spatie\Permission\Models\Role::create(['name' => 'packer', 'guard_name' => 'web']);
    $role->givePermissionTo('orders.manage');
    Livewire::actingAs(tap(staff())->assignRole('packer'))->test(Index::class)
        ->call('checkCourier', $order->id)->assertForbidden();
});
