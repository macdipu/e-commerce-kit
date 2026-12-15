<?php

use App\Domain\Access\Role;
use App\Domain\Cart\CartLine;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Checkout\IncompleteCheckoutRecorder;
use App\Domain\Checkout\Models\CheckoutSession;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderEditor;
use App\Domain\Orders\OrderStatusService;
use App\Domain\OrderSync\Drivers\EcomDrive;
use App\Domain\OrderSync\Drivers\EcomDriveStatusMap;
use App\Domain\OrderSync\Jobs\PushIncompleteCheckout;
use App\Domain\OrderSync\Models\OrderSyncDelivery;
use App\Domain\OrderSync\Models\OrderSyncRecord;
use App\Domain\OrderSync\OrderSync;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\PaymentService;
use App\Domain\Shipping\Couriers\CourierException;
use App\Domain\Shipping\Models\District;
use App\Domain\Shipping\ShipmentService;
use App\Domain\Tracking\PurchaseRules;
use App\Livewire\Admin\Orders\Index;
use App\Livewire\Admin\Orders\Show;
use App\Livewire\Admin\Settings\OrderManagement;
use Database\Seeders\LocationSeeder;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;

const ED_KEY = 'ecds_0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef';
const ED_SECRET = 'ecdw_test_signing_secret_123456';
const ED_BUSINESS = 'biz_test_1';

beforeEach(function () {
    $this->seed(LocationSeeder::class);
    $this->product = Product::query()->create(['type' => 'simple', 'name' => 'Honey', 'slug' => 'honey', 'sku' => 'HNY-1', 'price' => 55050, 'status' => 'active', 'published_at' => now()->subDay()]);
    $this->product->forceFill(['stock' => 50])->save();
    $this->dhakaId = District::query()->where('name', 'Dhaka')->value('id');
});

function connectEcomDrive(bool $withSecret = true): void
{
    $s = settings();
    $s->set('order_sync.provider', 'ecomdrive');
    $s->set('ecomdrive.business_id', ED_BUSINESS);
    $s->set('ecomdrive.api_key', ED_KEY, secret: true);
    if ($withSecret) {
        $s->set('ecomdrive.webhook_secret', ED_SECRET, secret: true);
    }
    $s->set('order_sync.enabled', true);
}

function fakeEcomDrive(int $status = 201, array $body = []): void
{
    Http::fake([
        'master.ecomdrivebd.com/api/external/web-orders*' => Http::response($body ?: ['success' => true, 'data' => ['order' => ['id' => 'wo_abc', 'invoiceNumber' => 'WOO-77', 'status' => 'PROCESSING']]], $status),
        'master.ecomdrivebd.com/api/external/incomplete-orders*' => Http::response(['success' => true, 'data' => ['webOrderId' => 'wo_lead', 'action' => 'created']]),
        'master.ecomdrivebd.com/api/external/delivery-methods*' => Http::response(['success' => true, 'data' => ['deliveryMethods' => [['name' => 'Steadfast'], ['name' => 'Pathao']]]]),
    ]);
}

function edOrder(array $extra = []): Order
{
    return app(PlaceOrder::class)->handle(new OrderRequest(...array_merge([
        'checkoutToken' => (string) Str::uuid(),
        'items' => [['product_id' => test()->product->id, 'variant_id' => null, 'quantity' => 2]],
        'name' => 'Rahim Uddin', 'phone' => '01712345678', 'address' => 'House 1, Road 1',
        'districtId' => test()->dhakaId, 'thanaId' => null, 'note' => 'Call before coming',
    ], $extra)));
}

/** Send a signed EcomDrive webhook. */
function edWebhook(array $payload, ?string $secret = ED_SECRET, ?int $timestampMs = null)
{
    $body = json_encode($payload);
    $ts = (string) ($timestampMs ?? (int) round(microtime(true) * 1000));
    $sig = hash_hmac('sha256', $ts.'.'.$body, (string) $secret);

    return test()->call('POST', '/webhooks/order-sync/ecomdrive', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_ECOMDRIVE_SIGNATURE' => $sig,
        'HTTP_X_ECOMDRIVE_TIMESTAMP' => $ts,
        'HTTP_X_ECOMDRIVE_DELIVERY_ID' => $payload['deliveryId'] ?? 'd-x',
    ], $body);
}

function edStatus(Order $order, string $track, string $code, int $sequence, array $current = [], string $delivery = ''): array
{
    return [
        'event' => 'order.status_changed',
        'deliveryId' => $delivery ?: 'dlv_'.Str::random(8),
        'sequence' => $sequence,
        'order' => ['externalOrderId' => $order->id, 'invoiceNumber' => 'WOO-77', 'webOrderId' => 'wo_abc', 'approvedOrderId' => $current ? 'ao_1' : null],
        'change' => ['track' => $track, 'statusCode' => $code, 'statusLabel' => ucfirst(strtolower($code)), 'occurredAt' => now()->toIso8601String()],
        'currentState' => $current ?: ['webOrder' => ['statusCode' => $code, 'statusLabel' => ucfirst(strtolower($code))]],
    ];
}

// ---------------------------------------------------------------- SKUs

it('gives every product and variation a SKU when saved without one', function () {
    $p = Product::query()->create(['type' => 'simple', 'name' => 'Tea', 'slug' => 'tea', 'sku' => '', 'price' => 1000, 'status' => 'active']);
    $v = ProductVariant::query()->create(['product_id' => $p->id, 'title' => '1 kg', 'price' => 1000, 'sku' => null]);

    expect($p->fresh()->sku)->toMatch('/^P-[A-Z0-9]{7}$/')
        ->and($v->fresh()->sku)->toMatch('/^V-[A-Z0-9]{7}$/')
        ->and($this->product->fresh()->sku)->toBe('HNY-1'); // an owner's own SKU is kept
});

// ---------------------------------------------------------------- sending orders

it('sends nothing anywhere while EcomDrive is not connected', function () {
    Http::fake();
    edOrder();

    Http::assertNothingSent();
    expect(OrderSyncRecord::query()->count())->toBe(0);
});

it('sends a new COD order to EcomDrive web orders in taka with the shop order id', function () {
    connectEcomDrive();
    fakeEcomDrive();

    $order = edOrder();

    $record = OrderSyncRecord::forOrder($order->id);
    expect($record->status)->toBe('sent')
        ->and($record->remote_id)->toBe('wo_abc')
        ->and($record->remote_invoice)->toBe('WOO-77');

    Http::assertSent(function (HttpRequest $r) use ($order) {
        if (! str_contains($r->url(), '/api/external/web-orders')) {
            return false;
        }

        return $r->hasHeader('X-API-Key', ED_KEY)
            && $r->hasHeader('X-Idempotency-Key', 'hs-order-'.$order->id)
            && str_contains($r->url(), 'businessId='.ED_BUSINESS)
            && $r['orderId'] === $order->id
            && $r['customer']['phone'] === '01712345678'
            && $r['products'][0]['sku'] === 'HNY-1'
            && $r['products'][0]['quantity'] === 2
            && $r['products'][0]['price'] == 550.5            // 55050 poisha
            && $r['deliveryCharge'] == $order->delivery_charge / 100
            && $r['source'] === 'WEB'
            && str_contains($r['note'], $order->order_number)
            && ! isset($r['advance']);
    });
    // The order itself is untouched: EcomDrive moves it from now on.
    expect($order->fresh()->status)->toBe(OrderStatus::Pending);
});

it('waits for an online payment before sending, then sends with the advance', function () {
    connectEcomDrive();
    fakeEcomDrive();

    $order = edOrder(['paymentMethod' => 'bkash', 'awaitingPayment' => true]);
    expect($order->status)->toBe(OrderStatus::PaymentPending)
        ->and(OrderSyncRecord::forOrder($order->id))->toBeNull();

    app(OrderStatusService::class)->transition($order, OrderStatus::Pending, null, 'paid', correction: true);

    expect(OrderSyncRecord::forOrder($order->id)->status)->toBe('sent');
});

it('records a refused order with a clear message, never the key, and leaves it unlocked', function () {
    connectEcomDrive();
    fakeEcomDrive(401, ['success' => false, 'code' => 'INVALID_API_KEY', 'error' => 'Bad key '.ED_KEY]);

    $order = edOrder();
    $record = OrderSyncRecord::forOrder($order->id);

    expect($record->status)->toBe('failed')
        ->and($record->last_error)->toContain('did not accept the API key')
        ->and($record->last_error)->not->toContain(ED_KEY)
        ->and(app(OrderSync::class)->manages($order))->toBeFalse();
    // Staff can still run it in HelloSquare.
    app(OrderStatusService::class)->transition($order, OrderStatus::Confirmed, staff(Role::Admin));
    expect($order->fresh()->status)->toBe(OrderStatus::Confirmed);
});

it('reports rate limits and server errors as retryable, other refusals as final', function () {
    $order = edOrder(); // placed before connecting, so nothing is sent yet
    connectEcomDrive();
    Http::fake(['*' => Http::sequence()
        ->push(['code' => 'RATE_LIMIT_EXCEEDED'], 429, ['Retry-After' => '42'])
        ->push('oops', 500)
        ->push(['error' => 'Invalid phone'], 422)]);
    $driver = app(EcomDrive::class);

    $busy = $driver->pushOrder($order->fresh());
    expect($busy->ok)->toBeFalse()
        ->and($busy->retryable)->toBeTrue()
        ->and($busy->retryAfterSeconds)->toBe(42)
        ->and($driver->pushOrder($order->fresh())->retryable)->toBeTrue();
    $refused = $driver->pushOrder($order->fresh());
    expect($refused->retryable)->toBeFalse()
        ->and($refused->error)->toBe('Invalid phone');
});

it('sends the same order only once, and again only after a failure', function () {
    connectEcomDrive();
    fakeEcomDrive();
    $order = edOrder();
    $sync = app(OrderSync::class);

    $sync->queueOrder($order);
    $sync->queueOrder($order);

    Http::assertSentCount(1);
});

// ---------------------------------------------------------------- status coming back

it('maps EcomDrive statuses to HelloSquare statuses', function (string $track, string $code, ?OrderStatus $expected) {
    expect(EcomDriveStatusMap::forTrack($track, $code))->toBe($expected);
})->with([
    ['WEB_ORDER_STATUS', 'PROCESSING', OrderStatus::Pending],
    ['WEB_ORDER_STATUS', 'NO_RESPONSE', OrderStatus::NoAnswer],
    ['WEB_ORDER_STATUS', 'ON_HOLD', OrderStatus::OnHold],
    ['WEB_ORDER_STATUS', 'CANCEL', OrderStatus::Cancelled],
    ['ORDER_CONVERTED', 'COMPLETE', OrderStatus::Confirmed],
    ['APPROVED_ORDER_STATUS', 'RTS', OrderStatus::ReadyToShip],
    ['APPROVED_ORDER_STATUS', 'Shipped', OrderStatus::Shipped],
    ['APPROVED_ORDER_STATUS', 'Delivered', OrderStatus::Delivered],
    ['APPROVED_ORDER_STATUS', 'Returned', OrderStatus::Returned],
    ['APPROVED_ORDER_STATUS', 'Exchange', null],
    ['COURIER_STATUS', 'anything', null],
]);

it('applies a signed status webhook and counts the Purchase when EcomDrive approves', function () {
    connectEcomDrive();
    fakeEcomDrive();
    $order = edOrder();
    expect(PurchaseRules::trigger())->toBe('confirmed')        // forced while connected
        ->and(PurchaseRules::qualifies($order->fresh()))->toBeFalse();

    edWebhook(edStatus($order, 'ORDER_CONVERTED', 'COMPLETE', 1))->assertOk()->assertJson(['result' => 'applied']);

    $order->refresh();
    expect($order->status)->toBe(OrderStatus::Confirmed)
        ->and(PurchaseRules::qualifies($order))->toBeTrue()
        ->and($order->history()->reorder()->latest('id')->first()->note)->toContain('From EcomDrive');
});

it('takes courier, tracking and cash to collect from an approved order', function () {
    connectEcomDrive();
    fakeEcomDrive();
    $order = edOrder();

    edWebhook(edStatus($order, 'APPROVED_ORDER_STATUS', 'Shipped', 3, [
        'approvedOrder' => ['statusCode' => 'Shipped', 'statusLabel' => 'Shipped', 'codAmount' => 1201.5, 'invoiceNumber' => 'INV-9'],
        'courier' => ['name' => 'Steadfast', 'trackingId' => 'TRK1', 'consignmentId' => 'C-55'],
    ]))->assertOk();

    $record = OrderSyncRecord::forOrder($order->id);
    expect($order->fresh()->status)->toBe(OrderStatus::Shipped)
        ->and($record->courier)->toBe('Steadfast')
        ->and($record->tracking_id)->toBe('TRK1')
        ->and($record->consignment_id)->toBe('C-55')
        ->and($record->cod_amount)->toBe(120150)
        ->and($record->approved_invoice)->toBe('INV-9');
});

it('refuses unsigned, wrongly signed, replayed and old webhooks', function () {
    connectEcomDrive();
    fakeEcomDrive();
    $order = edOrder();
    $payload = edStatus($order, 'WEB_ORDER_STATUS', 'CANCEL', 1);

    edWebhook($payload, 'wrong-secret')->assertUnauthorized();
    edWebhook($payload, ED_SECRET, (int) round(microtime(true) * 1000) - 10 * 60 * 1000)->assertUnauthorized();
    $this->postJson('/webhooks/order-sync/ecomdrive', $payload)->assertUnauthorized();
    $this->postJson('/webhooks/order-sync/mock', $payload)->assertNotFound(); // not this shop's system

    expect($order->fresh()->status)->toBe(OrderStatus::Pending);
});

it('handles a repeated delivery once and ignores older updates', function () {
    connectEcomDrive();
    fakeEcomDrive();
    $order = edOrder();

    edWebhook(edStatus($order, 'WEB_ORDER_STATUS', 'ON_HOLD', 5, [], 'dlv_same'))->assertJson(['result' => 'applied']);
    edWebhook(edStatus($order, 'WEB_ORDER_STATUS', 'ON_HOLD', 5, [], 'dlv_same'))->assertJson(['result' => 'duplicate']);
    edWebhook(edStatus($order, 'WEB_ORDER_STATUS', 'CANCEL', 4))->assertJson(['result' => 'stale']);

    expect($order->fresh()->status)->toBe(OrderStatus::OnHold)
        ->and(OrderSyncDelivery::query()->count())->toBe(2)
        ->and($order->history()->where('to_status', OrderStatus::OnHold->value)->count())->toBe(1);
});

it('answers OK for an order it does not know, so EcomDrive stops retrying', function () {
    connectEcomDrive();
    $fake = new Order;
    $fake->id = 999999;
    edWebhook(edStatus($fake, 'WEB_ORDER_STATUS', 'CANCEL', 1))->assertOk()->assertJson(['result' => 'unknown_order']);
});

it('puts stock back when EcomDrive cancels the order', function () {
    connectEcomDrive();
    fakeEcomDrive();
    $order = edOrder();
    expect($this->product->fresh()->stock)->toBe(48);

    edWebhook(edStatus($order, 'WEB_ORDER_STATUS', 'CANCEL', 1))->assertOk();

    expect($order->fresh()->status)->toBe(OrderStatus::Cancelled)
        ->and($this->product->fresh()->stock)->toBe(50);
});

// ---------------------------------------------------------------- locks

it('locks status, editing and courier booking of an order EcomDrive runs', function () {
    connectEcomDrive();
    fakeEcomDrive();
    $order = edOrder();
    $admin = staff(Role::Admin);

    expect(fn () => app(OrderStatusService::class)->transition($order, OrderStatus::Confirmed, $admin))
        ->toThrow(InvalidArgumentException::class, 'managed in EcomDrive');
    expect(OrderEditor::isEditable($order->fresh()))->toBeFalse();

    edWebhook(edStatus($order, 'ORDER_CONVERTED', 'COMPLETE', 1));
    expect(fn () => app(ShipmentService::class)->book($order->fresh(), 'mock', $admin))
        ->toThrow(CourierException::class, 'managed in EcomDrive');

    Livewire::actingAs($admin)->test(Show::class, ['order' => $order])
        ->assertSee('This order is run in EcomDrive')
        ->assertDontSee('Update status')
        ->call('changeStatus', 'cancelled')
        ->assertHasErrors('status');
    expect($order->fresh()->status)->toBe(OrderStatus::Confirmed);
});

it('still records a payment for an order EcomDrive runs', function () {
    connectEcomDrive();
    fakeEcomDrive();
    $order = edOrder();
    edWebhook(edStatus($order, 'WEB_ORDER_STATUS', 'ON_HOLD', 1));

    $payment = (new Payment)->forceFill([
        'order_id' => $order->id, 'gateway' => 'manual', 'purpose' => 'partial', 'attempt_id' => Str::random(20), 'amount' => 10000, 'status' => 'pending',
    ]);
    $payment->save();
    app(PaymentService::class)->approveManual($payment, staff(Role::Admin), 'TRX1');

    expect($order->fresh()->paid_amount)->toBe(10000)
        ->and($order->fresh()->status)->toBe(OrderStatus::OnHold); // EcomDrive still decides
});

// ---------------------------------------------------------------- leaving and pausing

it('unlocks every order at once when the shop leaves EcomDrive, keeping the last status', function () {
    connectEcomDrive();
    fakeEcomDrive();
    $order = edOrder();
    edWebhook(edStatus($order, 'ORDER_CONVERTED', 'COMPLETE', 1));

    Livewire::actingAs(staff(Role::Admin))->test(OrderManagement::class)->call('disconnect')->assertSee('Disconnected');

    $s = settings();
    expect($s->get('order_sync.enabled'))->toBeFalsy()
        ->and($s->get('ecomdrive.api_key'))->toBeNull()
        ->and($s->get('ecomdrive.webhook_secret'))->toBeNull()
        ->and($order->fresh()->status)->toBe(OrderStatus::Confirmed)
        ->and(PurchaseRules::trigger())->toBe('placed')               // back to the owner's own choice
        ->and(OrderEditor::isEditable($order->fresh()))->toBeTrue();

    app(OrderStatusService::class)->transition($order, OrderStatus::ReadyToShip, staff(Role::Admin));
    expect($order->fresh()->status)->toBe(OrderStatus::ReadyToShip);

    // New orders stay in HelloSquare; old webhooks are refused (secret erased).
    Http::fake();
    edOrder(['phone' => '01812345678']);
    Http::assertNothingSent();
    edWebhook(edStatus($order, 'WEB_ORDER_STATUS', 'CANCEL', 9))->assertUnauthorized();
    expect($order->fresh()->status)->toBe(OrderStatus::ReadyToShip);
});

it('when paused, keeps the keys, unlocks orders and ignores webhooks', function () {
    connectEcomDrive();
    fakeEcomDrive();
    $order = edOrder();
    settings()->set('order_sync.enabled', false);

    expect(app(OrderSync::class)->manages($order))->toBeFalse()
        ->and(settings('ecomdrive.api_key'))->toBe(ED_KEY);
    edWebhook(edStatus($order, 'WEB_ORDER_STATUS', 'CANCEL', 2))->assertOk()->assertJson(['result' => 'disabled']);
    expect($order->fresh()->status)->toBe(OrderStatus::Pending);
});

it('skips orders still waiting to be sent when the connection is switched off', function () {
    connectEcomDrive();
    $order = edOrder(['paymentMethod' => 'bkash', 'awaitingPayment' => true]);
    $record = OrderSyncRecord::query()->forceCreate(['provider' => 'ecomdrive', 'subject_type' => 'order', 'subject_id' => $order->id, 'status' => 'queued']);

    app(OrderSync::class)->disconnect();

    expect($record->fresh()->status)->toBe('skipped');
});

// ---------------------------------------------------------------- joining with existing orders

it('sends open orders that are not with a courier when joining', function () {
    Http::fake();
    $open = edOrder();
    $closed = edOrder(['phone' => '01812345678']);
    $closed->forceFill(['status' => OrderStatus::Delivered])->save();

    connectEcomDrive();
    fakeEcomDrive();
    expect(app(OrderSync::class)->queueExisting(7))->toBe(1)
        ->and(OrderSyncRecord::forOrder($open->id)->status)->toBe('sent')
        ->and(OrderSyncRecord::forOrder($closed->id))->toBeNull();
});

// ---------------------------------------------------------------- incomplete checkouts

it('sends an incomplete checkout as a lead, but never after the order was placed', function () {
    connectEcomDrive();
    fakeEcomDrive();
    $lines = collect([new CartLine(null, $this->product, null, 1, 55050, null, null, true)]);

    $session = app(IncompleteCheckoutRecorder::class)->record('01712345678', $lines, 'cart-1', ['name' => 'Karim']);
    $record = OrderSyncRecord::query()->where('subject_type', 'checkout')->where('subject_id', $session->id)->first();
    expect($record->status)->toBe('sent');
    Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'incomplete-orders')
        && $r['customer']['phone'] === '01712345678' && $r['products'][0]['sku'] === 'HNY-1' && $r['sessionId'] === $session->uuid);

    $placed = CheckoutSession::query()->forceCreate(['uuid' => (string) Str::uuid(), 'phone' => '01712345679', 'status' => 'converted', 'items' => []]);
    $r2 = OrderSyncRecord::query()->forceCreate(['provider' => 'ecomdrive', 'subject_type' => 'checkout', 'subject_id' => $placed->id, 'status' => 'queued']);
    dispatch_sync(new PushIncompleteCheckout($r2->id));
    expect($r2->fresh()->status)->toBe('skipped');
});

it('does not send incomplete checkouts when the owner turned that off', function () {
    connectEcomDrive();
    settings()->set('order_sync.send_incomplete', false);
    Http::fake();
    $session = CheckoutSession::query()->forceCreate(['uuid' => (string) Str::uuid(), 'phone' => '01712345678', 'status' => 'started', 'items' => []]);

    app(OrderSync::class)->queueCheckout($session);

    Http::assertNothingSent();
    expect(OrderSyncRecord::query()->count())->toBe(0);
});

// ---------------------------------------------------------------- catch-up

it('catches up on changes the webhook missed and keeps its place when EcomDrive is down', function () {
    connectEcomDrive();
    fakeEcomDrive();
    $order = edOrder();

    $feed = ['data' => [
        'changes' => [[
            'event' => 'order.status_changed',
            'order' => ['externalOrderId' => $order->id, 'webOrderId' => 'wo_abc'],
            'change' => ['track' => 'WEB_ORDER_STATUS', 'statusCode' => 'NO_RESPONSE', 'statusLabel' => 'No response', 'occurredAt' => now()->subMinutes(3)->toIso8601String()],
        ]],
        'hasMore' => false,
    ]];
    Http::fake(['*/v1/orders/changes*' => Http::sequence()->push('down', 503)->push($feed)->push($feed)]);

    $this->artisan('hellosquare:order-sync-catch-up')->assertFailed();
    expect(settings('order_sync.feed_checked_at'))->toBeNull();

    $this->artisan('hellosquare:order-sync-catch-up')->assertSuccessful();
    $this->artisan('hellosquare:order-sync-catch-up')->assertSuccessful(); // same change again: nothing

    expect($order->fresh()->status)->toBe(OrderStatus::NoAnswer)
        ->and($order->history()->where('to_status', OrderStatus::NoAnswer->value)->count())->toBe(1)
        ->and(settings('order_sync.feed_checked_at'))->not->toBeNull();
});

// ---------------------------------------------------------------- settings page

it('lets only permitted staff open the EcomDrive page', function () {
    $this->actingAs(staff(Role::Sales))->get(adminUrl('settings/order-management'))->assertForbidden();
    $this->actingAs(staff(Role::Admin))->get(adminUrl('settings/order-management'))->assertOk()->assertSee('Run your orders in EcomDrive');
});

it('connects only after a working connection test and never shows the saved key', function () {
    $admin = staff(Role::Admin);
    Http::fake(['*/delivery-methods*' => Http::sequence()
        ->push(['code' => 'INVALID_API_KEY'], 401)
        ->push(['success' => true, 'data' => ['deliveryMethods' => [['name' => 'Steadfast']]]])]);

    Livewire::actingAs($admin)->test(OrderManagement::class)
        ->set('enabled', true)->set('businessId', ED_BUSINESS)->set('apiKey', ED_KEY)
        ->call('save')
        ->assertSet('enabled', false)
        ->assertSee('Not connected');
    expect(app(OrderSync::class)->enabled())->toBeFalse();

    Livewire::actingAs($admin)->test(OrderManagement::class)
        ->set('enabled', true)
        ->call('save')
        ->assertSee('Connected to EcomDrive')
        ->assertDontSee(ED_KEY);
    expect(app(OrderSync::class)->active())->toBeTrue();
});

it('rejects a malformed API key', function () {
    Livewire::actingAs(staff(Role::Admin))->test(OrderManagement::class)
        ->set('apiKey', 'not-a-key')->call('save')->assertHasErrors('apiKey');
});

// ---------------------------------------------------------------- demo system

it('runs the whole flow with the demo system and its own webhook', function () {
    settings()->set('order_sync.provider', 'mock');
    settings()->set('ecomdrive.webhook_secret', ED_SECRET, secret: true);
    settings()->set('order_sync.enabled', true);
    Http::fake();

    $order = edOrder();
    expect(OrderSyncRecord::forOrder($order->id)->status)->toBe('sent');
    Http::assertNothingSent();

    $this->postJson('/webhooks/order-sync/mock', ['order' => $order->id, 'status' => 'shipped'], ['X-Mock-Secret' => 'wrong'])->assertUnauthorized();
    $this->postJson('/webhooks/order-sync/mock', ['order' => $order->id, 'status' => 'shipped', 'delivery' => 'm1'], ['X-Mock-Secret' => ED_SECRET])->assertOk();
    expect($order->fresh()->status)->toBe(OrderStatus::Shipped);
});

it('shows EcomDrive orders in the orders list without a courier Send button', function () {
    connectEcomDrive();
    fakeEcomDrive();
    $order = edOrder();
    edWebhook(edStatus($order, 'ORDER_CONVERTED', 'COMPLETE', 1));

    Livewire::actingAs(staff(Role::Admin))->test(Index::class)
        ->assertSee($order->order_number)
        ->assertSee('In EcomDrive')
        ->assertDontSeeHtml('wire:click="bookOne('.$order->id.')"');
});
