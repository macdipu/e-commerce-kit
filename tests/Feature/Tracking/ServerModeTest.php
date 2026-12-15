<?php

use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderSource;
use App\Domain\Shipping\Models\District;
use App\Domain\Tracking\Ga4Session;
use App\Domain\Tracking\Models\TrackingEvent;
use App\Domain\Tracking\ServerMode;
use App\Domain\Tracking\Tracking;
use App\Livewire\Admin\Settings\TrackingSettings;
use Database\Seeders\LocationSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(LocationSeeder::class);
    $this->product = Product::query()->create(['type' => 'simple', 'name' => 'Honey', 'slug' => 'honey', 'sku' => 'HNY-1', 'price' => 50000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $this->product->forceFill(['stock' => 20])->save();
    config(['hellosquare.mode' => 'production']);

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

    Http::fake([
        'graph.facebook.com/*' => Http::response(['events_received' => 1]),
        'www.google-analytics.com/*' => Http::response('', 204),
        'business-api.tiktok.com/*' => Http::response(['code' => 0, 'message' => 'OK']),
    ]);
});

function modeOrder(array $context = []): Order
{
    return app(PlaceOrder::class)->handle(new OrderRequest(
        checkoutToken: (string) Str::uuid(),
        items: [['product_id' => test()->product->id, 'variant_id' => null, 'quantity' => 1]],
        name: 'Rahim Uddin', phone: '01712345678', address: 'House 1, Road 1',
        districtId: District::query()->where('name', 'Dhaka')->value('id'), thanaId: null,
        trackingContext: $context,
    ));
}

it('reads the GA4 session id from both cookie formats', function () {
    expect(Ga4Session::id('GS1.1.1700000000.3.1.1700000900.0.0.0'))->toBe('1700000000')
        ->and(Ga4Session::id('GS2.1.s1765000000$o3$g1$t1765000900$j60$l0$h0'))->toBe('1765000000')
        ->and(Ga4Session::id('nonsense'))->toBeNull()
        ->and(Ga4Session::cookieName('G-ABC1234'))->toBe('_ga_ABC1234');

    $this->withHeader('Cookie', '_ga_ABC1234=GS2.1.s1765000000$o3$g1; other=1')->get('/');
    expect(Ga4Session::current())->toBe('1765000000');
});

it('sends the GA4 purchase with the visitor session, IP and browser', function () {
    modeOrder(['ga' => 'GA1.1.987654.1700000000', 'ga_session' => '1765000000', 'ip' => '203.0.113.5', 'user_agent' => 'Mozilla/5.0 Test']);

    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'google-analytics.com/mp/collect')
        && $r['client_id'] === '987654.1700000000'
        && $r['ip_override'] === '203.0.113.5'
        && $r['user_agent'] === 'Mozilla/5.0 Test'
        && isset($r['timestamp_micros'])
        && $r['events'][0]['params']['session_id'] === '1765000000');
});

it('sends nothing from the shop server when a server GTM container does the sending, or when it is off', function (string $mode) {
    settings()->set('tracking.server_mode', $mode);
    settings()->set('tracking.sgtm_url', 'https://ss.myshop.com');

    expect(ServerMode::sendsDirect())->toBeFalse()->and(Tracking::serverEnabled('meta'))->toBeFalse();
    modeOrder();
    $this->get('/products/honey')->assertOk();

    expect(TrackingEvent::query()->count())->toBe(0);
    Http::assertNothingSent();
})->with(['sgtm', 'off']);

it('loads Google scripts from the server container and fills the dataLayer in server GTM mode', function () {
    settings()->set('tracking.server_mode', 'sgtm');
    settings()->set('tracking.sgtm_url', 'https://ss.myshop.com');
    settings()->set('tracking.gtm_id', 'GTM-ABCD123');
    settings()->set('tracking.gtm_enabled', true);

    $this->get('/')->assertOk()
        ->assertSee("j.src='https://ss.myshop.com/gtm.js?id='", false)
        ->assertSee('https://ss.myshop.com/gtag/js?id=G-ABC1234', false)
        ->assertSee("server_container_url:'https://ss.myshop.com'", false)
        ->assertSee('"ga4Purchase":true', false)
        ->assertDontSee('www.googletagmanager.com', false);
});

it('loads Google scripts through the Cloudflare gateway path, and still sends from the shop server', function () {
    settings()->set('tracking.server_mode', 'cloudflare');
    settings()->set('tracking.gateway_path', '/metrics');
    settings()->set('tracking.gtm_id', 'GTM-ABCD123');
    settings()->set('tracking.gtm_enabled', true);

    $this->get('/')->assertOk()
        ->assertSee("j.src='/metrics/?id='", false)
        ->assertSee('<script async src="/metrics/"></script>', false)
        ->assertSee('"ga4Purchase":false', false);
    expect(Tracking::serverEnabled('meta'))->toBeTrue();

    settings()->set('tracking.gateway_path', null); // Cloudflare changes the scripts itself
    $this->get('/')->assertSee('https://www.googletagmanager.com/gtag/js?id=G-ABC1234', false);
});

it('copies shop events to TikTok from the server with the browser event id', function () {
    $this->withHeader('User-Agent', 'Mozilla/5.0 (Linux; Android 14) Chrome/130')->withUnencryptedCookie('_ttp', 'ttp123')->get('/products/honey')->assertOk();

    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'tiktok.com/open_api/v1.3/event/track')
        && $r->header('Access-Token') === ['tt-token']
        && $r['event_source_id'] === 'CABCDEFGHIJ123'
        && $r['data'][0]['event'] === 'ViewContent'
        && str_starts_with($r['data'][0]['event_id'], 'viewcontent.')
        && $r['data'][0]['user']['ttp'] === 'ttp123'
        && $r['data'][0]['properties']['contents'][0]['content_id'] === 'HNY-1');
});

it('sends no TikTok copies when the switch is off', function () {
    settings()->set('tracking.tiktok_events_all', false);
    $this->withHeader('User-Agent', 'Mozilla/5.0 (Linux; Android 14) Chrome/130')->get('/products/honey')->assertOk();
    Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'tiktok.com'));
});

it('gives Google only hashed shopper details', function () {
    $this->withSession(['hs_match' => ['phone' => '01712345678', 'email' => 'Rahim@Example.com', 'name' => 'Md. Rahim Uddin']])->get('/')
        ->assertOk()
        ->assertSee(hash('sha256', '+8801712345678'), false)
        ->assertSee(hash('sha256', 'rahim@example.com'), false)
        ->assertDontSee('01712345678', false)->assertDontSee('ahim@', false);
});

it('labels an order placed in an AI agent browser', function () {
    $this->withHeader('User-Agent', 'Mozilla/5.0 Chrome/130 Claude-Agent/1.0')->get('/');
    $order = modeOrder(Tracking::context());

    expect(OrderSource::of($order)['label'])->toBe('AI agent · Claude');
    expect(OrderSource::of(modeOrder(['utm' => []]))['key'])->toBe('web');
});

it('lets permitted staff choose the server mode and checks the addresses', function () {
    $page = Livewire::actingAs(staff(Role::Admin))->test(TrackingSettings::class);

    $page->set('serverMode', 'sgtm')->set('sgtmUrl', 'javascript:alert(1)')->call('save')->assertHasErrors('sgtmUrl');
    $page->set('sgtmUrl', 'ss.myshop.com/')->set('tiktokAll', false)->call('save')->assertHasNoErrors();
    expect(settings('tracking.server_mode'))->toBe('sgtm')->and(settings('tracking.sgtm_url'))->toBe('https://ss.myshop.com')
        ->and(settings('tracking.tiktok_events_all'))->toBeFalse();

    $page->set('serverMode', 'cloudflare')->set('gatewayPath', '/bad path"')->call('save')->assertHasErrors('gatewayPath');
    $page->set('gatewayPath', 'metrics')->call('save')->assertHasNoErrors();
    expect(settings('tracking.gateway_path'))->toBe('/metrics')->and(ServerMode::current())->toBe('cloudflare');

    $page->set('serverMode', 'nonsense')->call('save')->assertHasErrors('serverMode');
    Livewire::actingAs(staff(Role::Sales))->test(TrackingSettings::class)->assertForbidden();
});
