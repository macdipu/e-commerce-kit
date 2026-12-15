<?php

use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderStatusService;
use App\Domain\Payments\Events\RefundIssued;
use App\Domain\Shipping\Models\District;
use App\Domain\Tracking\Models\TrackingEvent;
use App\Domain\Tracking\PurchaseRules;
use App\Domain\Tracking\ServerTracker;
use App\Livewire\Admin\Settings\TrackingSettings;
use App\Livewire\Storefront\Checkout;
use Database\Seeders\LocationSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(LocationSeeder::class);
    $this->product = Product::query()->create(['type' => 'simple', 'name' => 'Honey', 'slug' => 'honey', 'sku' => 'HNY-1', 'price' => 50000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $this->product->forceFill(['stock' => 20])->save();
    $this->dhakaId = District::query()->where('name', 'Dhaka')->value('id');
});

function trackingOn(): void
{
    $s = settings();
    $s->set('tracking.meta_pixel_id', '123456789012');
    $s->set('tracking.meta_capi_token', 'meta-token', secret: true);
    $s->set('tracking.meta_enabled', true);
    $s->set('tracking.ga4_measurement_id', 'G-ABC1234');
    $s->set('tracking.ga4_api_secret', 'ga-secret', secret: true);
    $s->set('tracking.ga4_enabled', true);
    $s->set('tracking.tiktok_pixel_id', 'CABCDEFGHIJ123');
    $s->set('tracking.tiktok_access_token', 'tt-token', secret: true);
    $s->set('tracking.tiktok_enabled', true);
}

function trackedOrder(array $extra = []): Order
{
    return app(PlaceOrder::class)->handle(new OrderRequest(...array_merge([
        'checkoutToken' => (string) Str::uuid(),
        'items' => [['product_id' => test()->product->id, 'variant_id' => null, 'quantity' => 2]],
        'name' => 'Rahim Uddin', 'phone' => '01712345678', 'address' => 'House 1, Road 1',
        'districtId' => test()->dhakaId, 'thanaId' => null,
        'trackingContext' => ['ga' => 'GA1.1.987654.1700000000', 'fbp' => 'fb.1.1700000000.111', 'ip' => '203.0.113.5', 'user_agent' => 'Test'],
    ], $extra)));
}

function fakePlatforms(): void
{
    Http::fake([
        'graph.facebook.com/*' => Http::response(['events_received' => 1, 'fbtrace_id' => 'x']),
        'www.google-analytics.com/*' => Http::response('', 204),
        'business-api.tiktok.com/*' => Http::response(['code' => 0, 'message' => 'OK']),
    ]);
}

it('records purchase events as skipped in demo mode and sends nothing', function () {
    trackingOn();
    Http::fake();

    $order = trackedOrder();

    expect(TrackingEvent::query()->where('order_id', $order->id)->pluck('status')->unique()->all())->toBe(['skipped']);
    expect(TrackingEvent::query()->count())->toBe(3);
    Http::assertNothingSent();
});

it('sends a cash on delivery purchase to Meta, GA4 and TikTok in production with the shared event id', function () {
    config(['hellosquare.mode' => 'production']);
    trackingOn();
    fakePlatforms();

    $order = trackedOrder();

    expect(TrackingEvent::query()->where('status', 'sent')->count())->toBe(3);

    Http::assertSent(function (Request $r) use ($order) {
        if (! str_contains($r->url(), 'graph.facebook.com/v27.0/123456789012/events')) {
            return false;
        }
        $e = $r['data'][0];

        return $e['event_id'] === 'purchase.'.$order->order_number
            && $e['user_data']['ph'] === [hash('sha256', '8801712345678')]
            && $e['user_data']['fbp'] === 'fb.1.1700000000.111'
            && (float) $e['custom_data']['value'] === round($order->total / 100, 2)
            && $e['custom_data']['content_ids'] === ['HNY-1']
            && $r['access_token'] === 'meta-token';
    });
    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'google-analytics.com/mp/collect')
        && str_contains($r->url(), 'api_secret=ga-secret')
        && $r['client_id'] === '987654.1700000000'
        && $r['events'][0]['name'] === 'purchase'
        && $r['events'][0]['params']['transaction_id'] === $order->order_number);
    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'tiktok.com')
        && $r->header('Access-Token') === ['tt-token']
        && $r['data'][0]['event_id'] === 'purchase.'.$order->order_number
        && $r['data'][0]['user']['phone'] === hash('sha256', '+8801712345678'));
});

it('never reports the same purchase twice', function () {
    config(['hellosquare.mode' => 'production']);
    trackingOn();
    fakePlatforms();
    $order = trackedOrder();

    app(ServerTracker::class)->purchase($order);

    expect(TrackingEvent::query()->count())->toBe(3);
    Http::assertSentCount(3);
});

it('does not report a prepaid order until the payment is verified', function () {
    trackingOn();
    $order = trackedOrder(['awaitingPayment' => true, 'paymentMethod' => 'mock']);

    expect(PurchaseRules::qualifies($order))->toBeFalse();
    expect(TrackingEvent::query()->count())->toBe(0);

    $order->forceFill(['paid_amount' => $order->total])->save();
    expect(PurchaseRules::qualifies($order->fresh()))->toBeTrue();
});

it('waits for staff confirmation when the trigger is "confirmed"', function () {
    trackingOn();
    settings()->set('tracking.purchase_trigger', 'confirmed');

    $order = trackedOrder();
    expect(TrackingEvent::query()->count())->toBe(0);

    app(OrderStatusService::class)->transition($order, OrderStatus::Confirmed, staff(Role::Admin));
    expect(TrackingEvent::query()->where('event_name', 'Purchase')->count())->toBe(3);
});

it('never tracks incomplete checkouts or cancelled orders', function () {
    trackingOn();
    $order = trackedOrder();
    $order->forceFill(['status' => OrderStatus::Cancelled])->save();

    expect(PurchaseRules::qualifies($order->fresh()))->toBeFalse();
    expect(TrackingEvent::query()->whereNull('order_id')->count())->toBe(0);
});

it('sends refunds to GA4 (standard) and Meta (custom Refund event), not TikTok', function () {
    config(['hellosquare.mode' => 'production']);
    trackingOn();
    fakePlatforms();
    $order = trackedOrder();

    event(new RefundIssued($order, 20000, 'R-1'));

    $refunds = TrackingEvent::query()->where('event_name', 'Refund')->get()->keyBy('platform');
    expect($refunds->keys()->sort()->values()->all())->toBe(['ga4', 'meta'])
        ->and($refunds['ga4']->payload['events'][0]['params']['value'])->toEqual(200)
        ->and($refunds['meta']->payload['data'][0]['custom_data']['value'])->toEqual(200)
        ->and($refunds['meta']->payload['data'][0]['action_source'])->toBe('system_generated');
});

it('skips server events when the visitor declined consent', function () {
    config(['hellosquare.mode' => 'production']);
    trackingOn();
    Http::fake();

    trackedOrder(['trackingContext' => ['consent' => false]]);

    expect(TrackingEvent::query()->pluck('status')->unique()->all())->toBe(['skipped']);
    Http::assertNothingSent();
});

it('never loads pixels in demo mode', function () {
    trackingOn();

    $this->get('/')->assertOk()->assertDontSee('fbq(', false)->assertSee('Tracking pixels are disabled in demo mode', false);
});

it('loads pixels in production, and only after consent when consent is required', function () {
    config(['hellosquare.mode' => 'production']);
    trackingOn();

    $this->get('/')->assertOk()->assertSee('connect.facebook.net', false)->assertSee('123456789012', false);

    settings()->set('tracking.consent_required', true);
    $this->get('/')->assertOk()->assertDontSee('connect.facebook.net', false)->assertSee('hs_consent=granted', false);
    $this->withUnencryptedCookie('hs_consent', 'granted')->get('/')->assertSee('connect.facebook.net', false);
});

it('lets permitted staff save tracking settings without exposing secrets', function () {
    Livewire::actingAs(staff(Role::Admin))
        ->test(TrackingSettings::class)
        ->set('values.meta_pixel_id', '123456789012')
        ->set('values.meta_capi_token', 'secret-token')
        ->set('enabled.meta', true)
        ->set('purchaseTrigger', 'confirmed')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('values.meta_capi_token', '');

    expect(settings('tracking.meta_capi_token'))->toBe('secret-token')
        ->and(settings('tracking.meta_enabled'))->toBeTrue()
        ->and(settings('tracking.purchase_trigger'))->toBe('confirmed');

    Livewire::actingAs(staff(Role::Admin))->test(TrackingSettings::class)
        ->assertDontSee('secret-token')
        ->set('values.gtm_id', 'not a gtm id')->call('save')->assertHasErrors('values.gtm_id');
});

it('forbids tracking settings without the permission', function () {
    Livewire::actingAs(staff(Role::Sales))->test(TrackingSettings::class)->assertForbidden();
    $this->actingAs(staff(Role::Sales))->get(route('admin.settings.tracking'))->assertForbidden();
});

it('remembers a declined consent on normal checkout so server events are skipped', function () {
    settings()->set('tracking.consent_required', true);

    $context = (fn () => $this->trackingContext())->call(new Checkout);

    expect($context)->toHaveKey('consent')->and($context['consent'])->toBeFalse();
});
