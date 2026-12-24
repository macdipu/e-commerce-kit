<?php

use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Shipping\Models\District;
use App\Domain\Shipping\Models\Thana;
use App\Domain\Support\Money;
use App\Domain\Tracking\MetaUserData;
use App\Domain\Tracking\Models\TrackingEvent;
use Database\Seeders\LocationSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(LocationSeeder::class);
    $this->product = Product::query()->create(['type' => 'simple', 'name' => 'Honey', 'slug' => 'honey', 'sku' => 'HNY-1', 'price' => 50000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $this->product->forceFill(['stock' => 20])->save();
    $this->dhaka = District::query()->where('name', 'Dhaka')->firstOrFail();
});

function metaLive(): void
{
    config(['ecom.mode' => 'production']);
    settings()->set('tracking.meta_pixel_id', '123456789012');
    settings()->set('tracking.meta_capi_token', 'meta-token', secret: true);
    settings()->set('tracking.meta_enabled', true);
    Http::fake(['graph.facebook.com/*' => Http::response(['events_received' => 1])]);
}

/** @return list<array<string, mixed>> Meta events sent so far */
function metaSent(): array
{
    return Http::recorded()->map(fn ($pair) => $pair[0])
        ->filter(fn (Request $r) => str_contains($r->url(), 'graph.facebook.com'))
        ->flatMap(fn (Request $r) => $r['data'])->values()->all();
}

it('splits Bangladeshi names the way Facebook profiles may hold them', function () {
    expect(MetaUserData::nameParts('Md. Rahim Uddin'))->toBe([['md', 'rahim'], 'uddin'])
        ->and(MetaUserData::nameParts('Mst Sharmin Akter'))->toBe([['mst', 'sharmin'], 'akter'])
        ->and(MetaUserData::nameParts('Tanvir'))->toBe([['tanvir'], null])
        ->and(MetaUserData::nameParts('মোঃ করিম মিয়া'))->toBe([['মোঃ', 'করিম'], 'মিয়া'])
        ->and(MetaUserData::token('  Cox\'s Bazar '))->toBe('coxsbazar');
});

it('sends every matching detail with a Purchase: names, city, division, country, ids, fbc from the ad click time', function () {
    metaLive();
    $thana = Thana::query()->where('district_id', $this->dhaka->id)->firstOrFail();
    $clickedAt = now()->subHours(3)->startOfSecond(); // kept as an ISO time (seconds)

    $order = app(PlaceOrder::class)->handle(new OrderRequest(
        checkoutToken: (string) Str::uuid(),
        items: [['product_id' => $this->product->id, 'variant_id' => null, 'quantity' => 2]],
        name: 'Md. Rahim Uddin', phone: '01712345678', address: 'House 1', districtId: $this->dhaka->id, thanaId: $thana->id,
        email: 'Rahim@Example.com',
        trackingContext: ['ip' => '2001:db8::1', 'user_agent' => 'Mozilla/5.0', 'fbp' => 'fb.1.1700000000000.123', 'vid' => 'abc123',
            'utm' => ['fbclid' => 'IwAR2F4-dbP0l7Mn', 'captured_at' => $clickedAt->toIso8601String()]],
    ));

    $e = TrackingEvent::query()->where(['order_id' => $order->id, 'platform' => 'meta'])->sole()->payload['data'][0];
    $u = $e['user_data'];
    $h = fn (string $v) => hash('sha256', $v);

    expect($u['ph'])->toBe([$h('8801712345678')])
        ->and($u['em'])->toBe([$h('rahim@example.com')])
        ->and($u['fn'])->toBe([$h('md'), $h('rahim')])
        ->and($u['ln'])->toBe([$h('uddin')])
        ->and($u['ct'])->toContain($h('dhaka'))
        ->and($u['st'])->toBe([$h('dhaka')])
        ->and($u['country'])->toBe([$h('bd')])
        ->and($u['external_id'])->toBe([$h((string) $order->customer_id), $h('v:abc123')])
        ->and($u['client_ip_address'])->toBe('2001:db8::1')
        ->and($u['fbc'])->toBe('fb.1.'.$clickedAt->getTimestampMs().'.IwAR2F4-dbP0l7Mn')
        ->and($e['customer_segmentation'])->toBe('new_customer_to_business')
        ->and($e['custom_data']['contents'][0])->toMatchArray(['id' => 'HNY-1', 'quantity' => 2, 'title' => 'Honey', 'delivery_category' => 'home_delivery'])
        ->and($e['custom_data']['content_name'])->toBe('Honey');
});

it('sets _fbc from a Facebook ad click, creates _fbp and a visitor id, only when live', function () {
    $this->get('/?fbclid=IwAR2F4-dbP0l7Mn')->assertCookieMissing('_fbc'); // demo mode

    metaLive();
    $response = $this->get('/?fbclid=IwAR2F4-dbP0l7Mn');
    $fbc = collect($response->headers->getCookies())->keyBy(fn ($c) => $c->getName());

    expect($fbc['_fbc']->getValue())->toMatch('/^fb\.1\.\d{13}\.IwAR2F4-dbP0l7Mn$/')
        ->and($fbc['_fbc']->isHttpOnly())->toBeFalse()
        ->and($fbc['_fbp']->getValue())->toMatch('/^fb\.1\.\d{13}\.\d{10}$/')
        ->and($fbc['hs_uid']->getValue())->toMatch('/^[0-9a-z]{26}$/');

    // The same click again does not replace the cookie.
    $again = $this->withUnencryptedCookie('_fbc', $fbc['_fbc']->getValue())->withUnencryptedCookie('_fbp', 'fb.1.1700000000000.5')
        ->withUnencryptedCookie('hs_uid', 'v1')->get('/?fbclid=IwAR2F4-dbP0l7Mn');
    expect(collect($again->headers->getCookies())->map(fn ($c) => $c->getName())->all())->not->toContain('_fbc')->not->toContain('hs_uid');
});

it('copies ViewContent to the Conversions API with the browser event id and the shopper details it knows', function () {
    metaLive();
    session(['hs_match' => ['phone' => '01712345678', 'name' => 'Karim Mia', 'district_id' => $this->dhaka->id]]);

    $page = $this->withUnencryptedCookie('_fbp', 'fb.1.1700000000000.5')->withUnencryptedCookie('hs_uid', 'v1')
        ->get('/products/honey')->assertOk()->getContent();

    $events = collect(metaSent())->keyBy('event_name');
    expect($events)->toHaveKey('ViewContent')->not->toHaveKey('PageView'); // page views from the server are off by default
    $vc = $events['ViewContent'];
    expect($page)->toContain($vc['event_id']) // same id as the pixel event: Meta keeps one
        ->and($vc['action_source'])->toBe('website')
        ->and($vc['event_source_url'])->toContain('/products/honey')
        ->and($vc['user_data']['ph'])->toBe([hash('sha256', '8801712345678')])
        ->and($vc['user_data']['fbp'])->toBe('fb.1.1700000000000.5')
        ->and($vc['user_data']['external_id'])->toBe([hash('sha256', 'v:v1')])
        ->and($vc['custom_data']['content_ids'])->toBe(['HNY-1'])
        ->and($vc['custom_data']['currency'])->toBe(Money::currency());

    // The browser pixel gets the same details, hashed, for advanced matching.
    expect($page)->toContain(hash('sha256', '8801712345678'))->not->toContain('01712345678');
});

it('sends page views from the server only when switched on, and never for bots', function () {
    metaLive();
    settings()->set('tracking.meta_capi_pageview', true);
    $this->get('/products/honey')->assertOk();
    expect(collect(metaSent())->pluck('event_name')->all())->toContain('PageView', 'ViewContent');

    // (In tests one app serves both requests, so the first page's after-response sends repeat: count ids.)
    $ids = fn () => collect(metaSent())->pluck('event_id')->unique()->count();
    $before = $ids();
    $this->withServerVariables(['HTTP_USER_AGENT' => 'facebookexternalhit/1.1'])->get('/products/honey')->assertOk();
    expect($ids())->toBe($before);
});

it('sends no server copies when shop events are switched off or there is no consent', function () {
    metaLive();
    settings()->set('tracking.meta_capi_all_events', false);
    $this->get('/products/honey')->assertOk();
    expect(metaSent())->toBe([]);

    settings()->set('tracking.meta_capi_all_events', true);
    settings()->set('tracking.consent_required', true);
    $this->get('/products/honey')->assertOk();
    expect(metaSent())->toBe([]);
});

it('remembers what a shopper typed at checkout only in their own session, never for staff orders', function () {
    metaLive();
    app(PlaceOrder::class)->handle(new OrderRequest(
        checkoutToken: (string) Str::uuid(),
        items: [['product_id' => $this->product->id, 'variant_id' => null, 'quantity' => 1]],
        name: 'Staff Entered', phone: '01812345678', address: 'House 1', districtId: $this->dhaka->id, thanaId: null,
        createdBy: staff()->id,
    ));
    expect(session('hs_match'))->toBeNull();

    app(PlaceOrder::class)->handle(new OrderRequest(
        checkoutToken: (string) Str::uuid(),
        items: [['product_id' => $this->product->id, 'variant_id' => null, 'quantity' => 1]],
        name: 'Rina Akter', phone: '01912345678', address: 'House 2', districtId: $this->dhaka->id, thanaId: null,
    ));
    expect(session('hs_match'))->toMatchArray(['phone' => '01912345678', 'name' => 'Rina Akter']);
});
