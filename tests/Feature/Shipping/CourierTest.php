<?php

use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderStatusService;
use App\Domain\Shipping\CourierManager;
use App\Domain\Shipping\Couriers\CarrybeeCourier;
use App\Domain\Shipping\Couriers\CourierException;
use App\Domain\Shipping\Couriers\PathaoCourier;
use App\Domain\Shipping\Couriers\SteadfastCourier;
use App\Domain\Shipping\Enums\ShipmentStatus;
use App\Domain\Shipping\Models\District;
use App\Domain\Shipping\Models\Shipment;
use App\Domain\Shipping\ShipmentService;
use App\Livewire\Admin\Orders\Index;
use App\Livewire\Admin\Orders\Show;
use App\Livewire\Admin\Settings\Couriers;
use Database\Seeders\LocationSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(LocationSeeder::class);
    $product = Product::query()->create(['type' => 'simple', 'name' => 'Honey', 'slug' => 'honey', 'price' => 60000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $product->forceFill(['stock' => 20])->save();
    $this->order = app(PlaceOrder::class)->handle(new OrderRequest(
        checkoutToken: (string) Str::uuid(), items: [['product_id' => $product->id, 'variant_id' => null, 'quantity' => 2]],
        name: 'Courier Customer', phone: '01712345675', address: 'House 1, Road 2, Mirpur',
        districtId: District::query()->where('name', 'Dhaka')->value('id'), thanaId: null,
    ));
    app(OrderStatusService::class)->transition($this->order, OrderStatus::Confirmed);
});

function configureSteadfast(): void
{
    settings()->set('couriers.steadfast_api_key', 'k', secret: true);
    settings()->set('couriers.steadfast_secret_key', 's', secret: true);
    settings()->set('couriers.steadfast_webhook_token', 'bearer-123', secret: true);
}

it('maps courier status texts to one internal status', function (string $raw, ShipmentStatus $expected) {
    expect(ShipmentStatus::fromCourierText($raw))->toBe($expected);
})->with([
    ['in_review', ShipmentStatus::Pending],
    ['delivered', ShipmentStatus::Delivered],
    ['partial_delivered_approval_pending', ShipmentStatus::PartialDelivered],
    ['cancelled_return_received', ShipmentStatus::Returned],
    ['order.picked', ShipmentStatus::Picked],
    ['order.in-transit', ShipmentStatus::InTransit],
    ['order.assigned-for-delivery', ShipmentStatus::OutForDelivery],
    ['order.delivery-failed', ShipmentStatus::FailedAttempt],
    ['order.delivered', ShipmentStatus::Delivered],
    ['hold', ShipmentStatus::OnHold],
    ['something new', ShipmentStatus::Unknown],
]);

it('books with Steadfast and moves the order to ready to ship', function () {
    configureSteadfast();
    Http::fake(['portal.packzy.com/api/v1/create_order' => Http::response(['status' => 200, 'consignment' => ['consignment_id' => 1424107, 'tracking_code' => '15BAEB8A', 'status' => 'in_review', 'invoice' => $this->order->order_number]])]);

    $shipment = app(ShipmentService::class)->book($this->order, 'steadfast', staff(Role::Sales));

    expect($shipment->consignment_id)->toBe('1424107')
        ->and($shipment->status)->toBe(ShipmentStatus::Pending)
        ->and($shipment->cod_amount)->toBe($this->order->total)
        ->and($this->order->fresh()->status)->toBe(OrderStatus::ReadyToShip);
    Http::assertSent(fn ($r) => $r['invoice'] === $this->order->order_number && $r['cod_amount'] == $this->order->total / 100
        && $r['recipient_phone'] === '01712345675' && $r->hasHeader('Api-Key', 'k'));
});

it('refuses double booking and unconfirmed orders', function () {
    configureSteadfast();
    Http::fake(['portal.packzy.com/*' => Http::response(['consignment' => ['consignment_id' => 1, 'status' => 'in_review']])]);
    app(ShipmentService::class)->book($this->order, 'steadfast');

    expect(fn () => app(ShipmentService::class)->book($this->order, 'steadfast'))->toThrow(CourierException::class, 'already has a parcel');

    $pending = Order::query()->forceCreate([...$this->order->only(['customer_id', 'subtotal', 'total', 'shipping_name', 'shipping_phone', 'shipping_address']),
        'order_number' => 'HS-PENDING1', 'tracking_key' => 'x', 'checkout_token' => (string) Str::uuid(), 'status' => 'pending', 'placed_at' => now()]);
    expect(fn () => app(ShipmentService::class)->book($pending, 'steadfast'))->toThrow(CourierException::class, 'Only confirmed');
});

it('applies Steadfast webhooks once and moves the order to delivered', function () {
    configureSteadfast();
    Http::fake(['portal.packzy.com/*' => Http::response(['consignment' => ['consignment_id' => 555, 'status' => 'in_review']])]);
    app(ShipmentService::class)->book($this->order, 'steadfast');
    $url = route('webhooks.courier', ['courier' => 'steadfast', 'token' => app(CourierManager::class)->webhookToken('steadfast')]);
    $payload = ['consignment_id' => 555, 'invoice' => $this->order->order_number, 'status' => 'delivered', 'cod_amount' => 1270, 'updated_at' => '2026-12-05 10:00:00'];

    $this->postJson($url, $payload, ['Authorization' => 'Bearer bearer-123'])->assertStatus(202)->assertJson(['applied' => 1]);
    $this->postJson($url, $payload, ['Authorization' => 'Bearer bearer-123'])->assertStatus(202); // duplicate

    $order = $this->order->fresh();
    expect($order->status)->toBe(OrderStatus::Delivered)
        ->and($order->customer->delivered_count)->toBe(1)
        ->and(Shipment::query()->first()->events()->where('source', 'webhook')->count())->toBe(1);
});

it('rejects webhooks with a wrong URL token or bearer token', function () {
    configureSteadfast();
    $good = app(CourierManager::class)->webhookToken('steadfast');

    $this->postJson(route('webhooks.courier', ['courier' => 'steadfast', 'token' => str_repeat('a', 40)]), [], ['Authorization' => 'Bearer bearer-123'])->assertNotFound();
    $this->postJson(route('webhooks.courier', ['courier' => 'steadfast', 'token' => $good]), [], ['Authorization' => 'Bearer wrong'])->assertUnauthorized();
    $this->postJson(route('webhooks.courier', ['courier' => 'mock', 'token' => app(CourierManager::class)->webhookToken('mock')]), [])->assertUnauthorized();
});

it('books with Pathao using a cached OAuth token', function () {
    Http::fake([
        'courier-api-sandbox.pathao.com/aladdin/api/v1/issue-token' => Http::response(['access_token' => 'tok', 'expires_in' => 432000]),
        'courier-api-sandbox.pathao.com/aladdin/api/v1/orders' => Http::response(['data' => ['consignment_id' => 'DA0601', 'order_status' => 'Pending', 'delivery_fee' => 60]]),
    ]);
    $pathao = new PathaoCourier(['client_id' => 'id', 'client_secret' => 'sec', 'username' => 'm@shop.test', 'password' => 'pw', 'store_id' => '1234', 'sandbox' => true]);

    $first = $pathao->book($this->order);
    $pathao->book($this->order);

    expect($first->consignmentId)->toBe('DA0601')->and($first->courierFee)->toBe(6000);
    Http::assertSentCount(3); // one token + two bookings
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/orders') && $r['store_id'] === 1234 && $r['amount_to_collect'] === (int) ($this->order->total / 100) && $r->hasHeader('Authorization', 'Bearer tok'));
});

it('explains courier errors in plain language', function () {
    Http::fake(['portal.packzy.com/*' => Http::response(['message' => 'Unauthorized'], 401)]);

    expect(fn () => (new SteadfastCourier('bad', 'bad'))->book($this->order))->toThrow(CourierException::class, 'API key or secret is wrong');
});

it('sends Steadfast the fields its guide asks for, within its limits', function () {
    $this->order->forceFill(['shipping_phone' => '01712345678', 'shipping_address' => str_repeat('House 16, Road 7, ', 27)])->save();
    Http::fake(['portal.packzy.com/*' => Http::response(['status' => 200, 'consignment' => ['consignment_id' => 77, 'status' => 'in_review']])]);

    (new SteadfastCourier('k', 's'))->book($this->order->refresh());

    Http::assertSent(function ($r) {
        return str_ends_with($r->url(), '/create_order')
            && $r->hasHeader('Api-Key', 'k') && $r->hasHeader('Secret-Key', 's')
            && $r['invoice'] === $this->order->order_number
            && $r['recipient_phone'] === '01712345678'
            && mb_strlen($r['recipient_address']) <= 490
            && $r['cod_amount'] === $this->order->amountDue() / 100;
    });
});

it('explains Steadfast refusals by field, account problems and server errors', function (int $code, array $body, string $says) {
    Http::fake(['portal.packzy.com/*' => Http::response($body, $code)]);

    expect(fn () => (new SteadfastCourier('k', 's'))->book($this->order))->toThrow(CourierException::class, $says);
})->with([
    'rejected field' => [422, ['errors' => ['recipient_phone' => ['The recipient phone must be 11 digits.']]], 'recipient phone: The recipient phone must be 11 digits.'],
    'inactive account' => [403, ['message' => 'Forbidden'], 'KYC'],
    'server error' => [500, [], 'never booked twice'],
    'failure inside a 200' => [200, ['status' => 400, 'message' => 'Invoice already exists'], 'Invoice already exists'],
]);

it('stops calling Steadfast after repeated 401s so the account is not locked', function () {
    Http::fake([
        'portal.packzy.com/api/v1/ping' => Http::response(['status' => 200, 'message' => 'pong']),
        'portal.packzy.com/*' => Http::response('Unauthorized Access', 401),
    ]);
    $courier = new SteadfastCourier('bad', 'bad');

    foreach (range(1, 4) as $i) {
        expect(fn () => $courier->testConnection())->toThrow(CourierException::class);
    }
    expect(fn () => $courier->book($this->order))->toThrow(CourierException::class, 'paused for 15 minutes');
    Http::assertSentCount(8); // 4 pings + 4 balance checks; nothing after the pause
});

it('moves demo parcels forward on sync and updates the order', function () {
    $shipment = app(ShipmentService::class)->book($this->order, 'mock');
    $service = app(ShipmentService::class);

    foreach (range(1, 4) as $i) {
        $service->sync($shipment->fresh());
    }

    expect($shipment->fresh()->status)->toBe(ShipmentStatus::Delivered)
        ->and($this->order->fresh()->status)->toBe(OrderStatus::Delivered);
});

it('lets sales staff book from the order page but not moderators', function () {
    Livewire::actingAs(staff(Role::Sales))->test(Show::class, ['order' => $this->order])
        ->set('courier', 'mock')->call('bookCourier')->assertHasNoErrors();
    expect(Shipment::query()->count())->toBe(1);

    $this->actingAs(staff(Role::Moderator))->get(adminUrl('settings/couriers'))->assertForbidden();
    $this->actingAs(staff(Role::Admin))->get(adminUrl('settings/couriers'))->assertOk()->assertSee('Webhook URL');
});

it('never shows saved courier secrets back to the browser', function () {
    configureSteadfast();

    $this->actingAs(staff(Role::Admin))->get(adminUrl('settings/couriers'))->assertOk()->assertDontSee('bearer-123');
});

function pathaoSandbox(array $extra = []): PathaoCourier
{
    return new PathaoCourier($extra + ['client_id' => 'id', 'client_secret' => 'sec', 'username' => 'm@shop.test', 'password' => 'pw', 'store_id' => '1234', 'sandbox' => true]);
}

it('logs in to Pathao again once when a saved token stops working', function () {
    Http::fake([
        '*/issue-token' => Http::sequence()
            ->push(['access_token' => 'old', 'refresh_token' => 'r1', 'expires_in' => 432000])
            ->push(['access_token' => 'new', 'refresh_token' => 'r2', 'expires_in' => 432000]),
        '*/orders/DA1/info' => Http::sequence()->push(['message' => 'Unauthenticated'], 401)->push(['data' => ['order_status_slug' => 'Delivered']]),
    ]);
    $shipment = (new Shipment)->forceFill(['consignment_id' => 'DA1']);

    $update = pathaoSandbox()->track($shipment);

    expect($update->status)->toBe(ShipmentStatus::Delivered);
    // The second login used the refresh token, as Pathao's guide describes, not the password.
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/issue-token') && $r['grant_type'] === 'refresh_token' && $r['refresh_token'] === 'r1');
});

it('sends Pathao an 11-digit phone and explains rejected fields', function () {
    Http::fake([
        '*/issue-token' => Http::response(['access_token' => 'tok', 'expires_in' => 432000]),
        '*/orders' => Http::response(['message' => 'Please fix the given errors', 'errors' => ['recipient_address' => ['The recipient address must be at least 10 characters.']]], 422),
    ]);

    expect(fn () => pathaoSandbox()->book($this->order))->toThrow(CourierException::class, 'recipient address: The recipient address must be at least 10');
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/orders') && $r['recipient_phone'] === '01712345675' && ! array_key_exists('special_instruction', $r->data()));
});

it('lists Pathao stores before a store is chosen, but will not book without one', function () {
    Http::fake([
        '*/issue-token' => Http::response(['access_token' => 'tok', 'expires_in' => 432000]),
        '*/stores' => Http::response(['data' => ['data' => [['store_id' => 77, 'store_name' => 'Uttara shop', 'store_address' => 'House 1, Uttara', 'is_active' => 1]]]]),
    ]);
    $pathao = pathaoSandbox(['store_id' => null]);

    expect($pathao->hasLogin())->toBeTrue()->and($pathao->isConfigured())->toBeFalse()
        ->and($pathao->stores())->toBe([['id' => 77, 'name' => 'Uttara shop', 'address' => 'House 1, Uttara', 'active' => true, 'default' => false]])
        ->and(fn () => $pathao->book($this->order))->toThrow(CourierException::class, 'pick your store');
});

function carrybee(array $extra = []): CarrybeeCourier
{
    return new CarrybeeCourier($extra + ['client_id' => 'cid', 'client_secret' => 'csec', 'client_context' => 'ctx', 'store_id' => 'st-9', 'sandbox' => true, 'webhook_secret' => 'cb-secret']);
}

it('books with Carrybee using its three keys, grams and whole taka', function () {
    Http::fake(['sandbox.carrybee.com/api/v2/orders' => Http::response(['error' => false, 'data' => ['order' => ['consignment_id' => 'FX12', 'store_id' => 'st-9', 'delivery_fee' => '60', 'cod_fee' => 12]]], 201)]);

    $result = carrybee()->book($this->order);

    expect($result->consignmentId)->toBe('FX12')->and($result->status)->toBe(ShipmentStatus::Pending)->and($result->courierFee)->toBe(7200);
    Http::assertSent(fn ($r) => $r->hasHeader('Client-ID', 'cid') && $r->hasHeader('Client-Secret', 'csec') && $r->hasHeader('Client-Context', 'ctx')
        && $r['store_id'] === 'st-9' && $r['merchant_order_id'] === $this->order->order_number
        && $r['item_weight'] === 1000 && $r['item_quantity'] === 2 && $r['delivery_type'] === 1 && $r['product_type'] === 1
        && $r['collectable_amount'] === (int) round($this->order->amountDue() / 100) && $r['recipient_phone'] === '01712345675');
});

it('explains Carrybee validation errors and refused keys', function () {
    Http::fake(['*/api/v2/orders' => Http::response(['error' => true, 'message' => 'Validation error', 'causes' => ['recipient_phone' => [['type' => 'phone']]]], 422)]);
    expect(fn () => carrybee()->book($this->order))->toThrow(CourierException::class, 'recipient phone (phone)');

    Http::fake(['*/api/v2/stores' => Http::response(['error' => true, 'message' => 'Unauthorized'], 401)]);
    expect(fn () => carrybee()->stores())->toThrow(CourierException::class, 'refused the API keys');
});

it('tracks and cancels Carrybee parcels', function () {
    Http::fake([
        '*/orders/FX12/details' => Http::response(['error' => false, 'data' => ['transfer_status' => 'delivery-failed', 'reason' => 'Customer not reachable', 'updated_at' => '2026-12-06T10:11:12+06:00']]),
        '*/orders/FX12/cancel' => Http::response(['error' => false, 'message' => 'Cancellation confirmed'], 202),
    ]);
    $shipment = (new Shipment)->forceFill(['consignment_id' => 'FX12']);

    $update = carrybee()->track($shipment);
    carrybee()->cancel($shipment);

    expect($update->status)->toBe(ShipmentStatus::FailedAttempt)->and($update->message)->toBe('Customer not reachable');
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/cancel') && filled($r['cancellation_reason']));
});

it('maps Carrybee webhook events', function (string $event, ShipmentStatus $expected) {
    expect(ShipmentStatus::fromCourierText($event))->toBe($expected);
})->with([
    ['order.created', ShipmentStatus::Pending],
    ['order.picked', ShipmentStatus::Picked],
    ['order.on-the-way-to-central-warehouse', ShipmentStatus::InTransit],
    ['order.received-at-last-mile-hub', ShipmentStatus::InTransit],
    ['order.assigned-for-delivery', ShipmentStatus::OutForDelivery],
    ['order.delivery-on-hold', ShipmentStatus::OnHold],
    ['order.delivered', ShipmentStatus::Delivered],
    ['order.partial-delivery', ShipmentStatus::PartialDelivered],
    ['order.delivery-failed', ShipmentStatus::FailedAttempt],
    ['order.returned-to-merchant', ShipmentStatus::Returned],
    ['order.pickup-cancelled', ShipmentStatus::Cancelled],
]);

it('accepts Carrybee webhooks only with its secret header and echoes it back', function () {
    foreach (['client_id' => 'cid', 'client_secret' => 'csec', 'client_context' => 'ctx', 'store_id' => 'st-9', 'webhook_secret' => 'cb-secret'] as $k => $v) {
        settings()->set('couriers.carrybee_'.$k, $v, secret: true);
    }
    Http::fake(['*/api/v2/orders' => Http::response(['error' => false, 'data' => ['order' => ['consignment_id' => 'FX55']]], 201)]);
    app(ShipmentService::class)->book($this->order, 'carrybee');
    $url = route('webhooks.courier', ['courier' => 'carrybee', 'token' => app(CourierManager::class)->webhookToken('carrybee')]);
    $body = ['event' => 'order.delivered', 'consignment_id' => 'FX55', 'merchant_order_id' => $this->order->order_number, 'timestamptz' => '2026-12-06T10:11:12+06:00', 'collected_amount' => 1200];

    $this->postJson($url, $body, ['X-CB-Webhook-Integration-Header' => 'wrong'])->assertUnauthorized();
    $this->postJson($url, $body, ['X-CB-Webhook-Integration-Header' => 'cb-secret'])
        ->assertStatus(202)->assertHeader('X-CB-Webhook-Integration-Header', 'cb-secret');

    expect($this->order->refresh()->status)->toBe(OrderStatus::Delivered);
});

it('picks the only courier store automatically after a test, and only stores the courier listed', function () {
    foreach (['client_id' => 'cid', 'client_secret' => 'csec', 'client_context' => 'ctx'] as $k => $v) {
        settings()->set('couriers.carrybee_'.$k, $v, secret: true);
    }
    Http::fake(['*/api/v2/stores' => Http::response(['error' => false, 'data' => ['stores' => [['id' => 'st-1', 'name' => 'Main', 'address' => 'Uttara', 'is_active' => true, 'is_approved' => true]]]])]);

    Livewire::actingAs(staff(Role::Admin))->test(Couriers::class)
        ->call('test', 'carrybee')
        ->assertSet('values.carrybee_store_id', 'st-1')
        ->call('useStore', 'carrybee', 'made-up')
        ->assertSet('values.carrybee_store_id', 'st-1');

    expect(settings('couriers.carrybee_store_id'))->toBe('st-1')
        ->and(app(CourierManager::class)->driver('carrybee')->isConfigured())->toBeTrue();
});

it('confirms a new order and sends it to the courier in one step from the order page', function () {
    $pending = app(PlaceOrder::class)->handle(new OrderRequest(
        checkoutToken: (string) Str::uuid(), items: [['product_id' => Product::query()->value('id'), 'variant_id' => null, 'quantity' => 1]],
        name: 'New Customer', phone: '01712345676', address: 'House 9, Road 2, Mirpur',
        districtId: District::query()->where('name', 'Dhaka')->value('id'), thanaId: null,
    ));

    Livewire::actingAs(staff(Role::Sales))->test(Show::class, ['order' => $pending])
        ->assertSee('Confirm & send to Demo courier')
        ->assertSee('Steadfast')->assertSee('Pathao')->assertSee('Carrybee')
        ->set('courier', 'mock')->call('bookCourier')->assertHasNoErrors();

    expect($pending->refresh()->status)->toBe(OrderStatus::ReadyToShip)
        ->and(Shipment::query()->where('order_id', $pending->id)->exists())->toBeTrue()
        ->and($pending->history()->where('to_status', 'confirmed')->exists())->toBeTrue();
});

it('sends one confirmed order from the orders list with the chosen courier', function () {
    Livewire::actingAs(staff(Role::Sales))->test(Index::class)
        ->set('sendCourier', 'mock')
        ->assertSee('Send to Demo courier')
        ->call('bookOne', $this->order->id)
        ->assertDispatched('hs-toast', fn ($name, $params) => str_contains($params['message'], 'booked with') && ! $params['error']);

    expect(Shipment::query()->where('order_id', $this->order->id)->value('courier'))->toBe('mock');
});

it('attaches a courier webhook only when both the consignment ID and the order number match', function () {
    configureSteadfast();
    Http::fake(['portal.packzy.com/*' => Http::response(['consignment' => ['consignment_id' => 777, 'status' => 'in_review']])]);
    app(ShipmentService::class)->book($this->order, 'steadfast');
    $url = route('webhooks.courier', ['courier' => 'steadfast', 'token' => app(CourierManager::class)->webhookToken('steadfast')]);
    $auth = ['Authorization' => 'Bearer bearer-123'];
    $base = ['consignment_id' => 777, 'status' => 'delivered', 'updated_at' => '2026-12-05 10:00:00'];

    // Right consignment, someone else's order number (or none): not written to this order.
    $this->postJson($url, [...$base, 'invoice' => 'HS-SOMEONE-ELSE'], $auth)->assertStatus(202)->assertJson(['applied' => 0]);
    $this->postJson($url, $base, $auth)->assertStatus(202)->assertJson(['applied' => 0]);
    // Right order number, unknown consignment: not written either.
    $this->postJson($url, [...$base, 'consignment_id' => 778, 'invoice' => $this->order->order_number], $auth)->assertJson(['applied' => 0]);
    expect(Shipment::query()->first()->events()->where('source', 'webhook')->count())->toBe(0)
        ->and($this->order->fresh()->status)->not->toBe(OrderStatus::Delivered);

    // Both match (case and spaces do not matter).
    $this->postJson($url, [...$base, 'invoice' => ' '.strtolower($this->order->order_number).' '], $auth)->assertJson(['applied' => 1]);
    expect($this->order->fresh()->status)->toBe(OrderStatus::Delivered);
});

it('keeps Steadfast "where is the parcel" messages without changing the status', function () {
    configureSteadfast();
    Http::fake(['portal.packzy.com/*' => Http::response(['consignment' => ['consignment_id' => 888, 'status' => 'in_review']])]);
    app(ShipmentService::class)->book($this->order, 'steadfast');
    $url = route('webhooks.courier', ['courier' => 'steadfast', 'token' => app(CourierManager::class)->webhookToken('steadfast')]);
    $auth = ['Authorization' => 'Bearer bearer-123'];
    $ids = ['consignment_id' => 888, 'invoice' => $this->order->order_number, 'notification_type' => 'tracking_update', 'updated_at' => '2026-12-05 09:00:00'];

    $this->postJson($url, [...$ids, 'tracking_message' => 'Parcel reached Mirpur hub'], $auth)->assertJson(['applied' => 1]);
    $this->postJson($url, [...$ids, 'tracking_message' => 'Rider picked it up for delivery'], $auth)->assertJson(['applied' => 1]);
    $this->postJson($url, [...$ids, 'tracking_message' => 'Parcel reached Mirpur hub'], $auth); // repeat: stored once

    $shipment = Shipment::query()->first();
    expect($shipment->events()->where('source', 'webhook')->count())->toBe(2)
        ->and($shipment->events()->pluck('message')->all())->toContain('Parcel reached Mirpur hub', 'Rider picked it up for delivery')
        ->and($shipment->status)->toBe(ShipmentStatus::Pending);
});

it('shows courier updates in the one order activity log, newest first, with See more', function () {
    configureSteadfast();
    Http::fake(['portal.packzy.com/*' => Http::response(['consignment' => ['consignment_id' => 999, 'status' => 'in_review']])]);
    app(ShipmentService::class)->book($this->order, 'steadfast');
    $url = route('webhooks.courier', ['courier' => 'steadfast', 'token' => app(CourierManager::class)->webhookToken('steadfast')]);
    $auth = ['Authorization' => 'Bearer bearer-123'];
    $ids = ['consignment_id' => 999, 'invoice' => $this->order->order_number];
    foreach (range(1, 6) as $h) {
        $this->postJson($url, [...$ids, 'notification_type' => 'tracking_update', 'tracking_message' => 'Hub scan '.$h, 'updated_at' => now()->addHours($h)->format('Y-m-d H:i:s')], $auth);
    }
    $this->postJson($url, [...$ids, 'status' => 'delivered', 'tracking_message' => 'Delivered to customer', 'updated_at' => now()->addHours(8)->format('Y-m-d H:i:s')], $auth);

    $html = Livewire::actingAs(staff(Role::Admin))->test(Show::class, ['order' => $this->order->fresh()])
        ->assertSee('Steadfast: Hub scan 3')
        ->assertSee('Steadfast: Delivered')->assertSee('Delivered to customer')
        ->assertSee('sent by Steadfast')
        ->assertSee('See more')
        ->assertSee('Every update from Steadfast shows in Activity above.')
        ->html();

    // Newest first; the order's own "Delivered" step made by the courier is not listed twice.
    expect(strpos($html, 'Steadfast: Delivered'))->toBeLessThan(strpos($html, 'Steadfast: Hub scan 6'))
        ->and(strpos($html, 'Steadfast: Hub scan 6'))->toBeLessThan(strpos($html, 'Steadfast: Hub scan 1'))
        ->and(substr_count($html, 'Steadfast: delivered'))->toBe(0)
        ->and($html)->toContain('tl-xp')->toContain('tl-more');
});

it('SHIP-018 keeps the parcel record when the order cannot be updated after the courier accepted it', function () {
    // The courier says yes, then moving the order fails (e.g. the database drops for a moment).
    $this->mock(OrderStatusService::class, fn ($mock) => $mock->shouldReceive('transition')->andThrow(new RuntimeException('connection lost')));

    $shipment = app(ShipmentService::class)->book($this->order, 'mock', staff(Role::Admin));

    // The parcel exists at the courier, so it must exist here too, and cannot be booked twice.
    expect($shipment->exists)->toBeTrue()
        ->and(Shipment::query()->where('order_id', $this->order->id)->where('is_active', true)->count())->toBe(1)
        ->and($shipment->events()->count())->toBe(1);
    expect(fn () => app(ShipmentService::class)->book($this->order->fresh(), 'mock'))->toThrow(CourierException::class, 'already has a parcel');
});

it('sends the weight typed on the products to Pathao and Carrybee', function () {
    $this->order->loadMissing('items.product');
    $this->order->items->each(fn ($i) => $i->product->update(['weight_grams' => 1230]));
    $this->order->unsetRelation('items');
    Http::fake([
        '*/issue-token' => Http::response(['access_token' => 'tok', 'expires_in' => 432000]),
        'sandbox.carrybee.com/api/v2/orders' => Http::response(['error' => false, 'data' => ['order' => ['consignment_id' => 'FX12']]], 201),
        '*/orders' => Http::response(['data' => ['consignment_id' => 'PT1', 'order_status' => 'Pending']]),
    ]);

    carrybee()->book($this->order);
    pathaoSandbox()->book($this->order);

    Http::assertSent(fn ($r) => ($r['item_weight'] ?? null) === 2460);
    Http::assertSent(fn ($r) => ($r['item_weight'] ?? null) === 2.5); // kg, rounded up
});
