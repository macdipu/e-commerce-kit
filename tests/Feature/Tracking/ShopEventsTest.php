<?php

use App\Domain\Cart\CartService;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Landing\LandingPages;
use App\Domain\Shipping\Models\District;
use App\Domain\Tracking\Tracking;
use App\Livewire\Storefront\CartPage;
use App\Livewire\Storefront\Checkout;
use App\Livewire\Storefront\LandingOrder;
use Database\Seeders\LocationSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(LocationSeeder::class);
    $this->product = Product::query()->create(['type' => 'simple', 'name' => 'Honey', 'slug' => 'honey', 'sku' => 'HNY-1', 'price' => 50000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $this->product->forceFill(['stock' => 20])->save();
    $this->dhaka = District::query()->where('name', 'Dhaka')->firstOrFail();
});

function adsLive(): void
{
    config(['hellosquare.mode' => 'production']);
    $s = settings();
    $s->set('tracking.meta_pixel_id', '123456789012');
    $s->set('tracking.meta_capi_token', 'test_key_123', secret: true);
    $s->set('tracking.meta_enabled', true);
    $s->set('tracking.ga4_measurement_id', 'G-ABC1234');
    $s->set('tracking.ga4_enabled', true);
    $s->set('tracking.tiktok_pixel_id', 'CABCDEFGHIJ123');
    $s->set('tracking.tiktok_access_token', 'test_key_456', secret: true);
    $s->set('tracking.tiktok_enabled', true);
    Http::fake([
        'graph.facebook.com/*' => Http::response(['events_received' => 1]),
        'business-api.tiktok.com/*' => Http::response(['code' => 0, 'message' => 'OK']),
    ]);
}

/** @return Collection<string, array<string, mixed>> Meta events sent so far, by name */
function metaEvents()
{
    return Http::recorded()->map(fn ($pair) => $pair[0])
        ->filter(fn (Request $r) => str_contains($r->url(), 'graph.facebook.com'))
        ->flatMap(fn (Request $r) => $r['data'])->keyBy('event_name');
}

/** @return Collection<string, array<string, mixed>> TikTok events sent so far, by name */
function tiktokEvents()
{
    return Http::recorded()->map(fn ($pair) => $pair[0])
        ->filter(fn (Request $r) => str_contains($r->url(), 'business-api.tiktok.com'))
        ->flatMap(fn (Request $r) => $r['data'])->keyBy('event');
}

it('keeps one list of shop events with a name for every platform (TRK-070)', function () {
    foreach (Tracking::EVENTS as $name => $names) {
        expect($names)->toHaveCount(3, $name);
    }
    // Meta's own standard events are sent as standard, everything else as a custom event.
    expect(array_diff(Tracking::META_STANDARD, array_column(Tracking::EVENTS, 0)))->toBe([])
        ->and(Tracking::EVENTS['Lead'])->toBe(['Lead', 'generate_lead', 'SubmitForm'])
        ->and(Tracking::EVENTS['OrderPlaced'][2])->toBeNull();

    adsLive();
    $page = $this->get('/products/honey')->assertOk()->getContent();
    // The browser gets the same list, tells Google that consent is given, and names the shopper to TikTok only as hashes.
    expect($page)->toContain('"view_item_list"')->toContain('"metaStandard"')
        ->toContain("gtag('consent','default',{ad_storage:'granted',ad_user_data:'granted',ad_personalization:'granted',analytics_storage:'granted'})")
        ->not->toContain('ttq.identify(');

    session(['hs_match' => ['phone' => '01712345678']]);
    $page = $this->get('/products/honey')->getContent();
    expect($page)->toContain('ttq.identify({"phone_number":"'.hash('sha256', '+8801712345678').'"})')->not->toContain('01712345678');
});

it('reports the product list and the cart a shopper looks at, and what they take out (TRK-071)', function () {
    adsLive();
    $page = $this->get('/shop')->assertOk()->getContent();
    $list = metaEvents()['ViewCategory'];
    expect($page)->toContain($list['event_id'])
        ->and($list['custom_data']['content_ids'])->toBe(['HNY-1'])
        ->and($list['custom_data']['content_category'])->toBe('All products')
        ->and($list['custom_data'])->not->toHaveKey('value');

    $item = app(CartService::class)->add($this->product, null, 2);
    $page = $this->get('/cart')->assertOk()->getContent();
    $cart = metaEvents()['ViewCart'];
    expect($page)->toContain($cart['event_id'])
        ->and($cart['custom_data']['value'])->toEqual(1000)
        ->and($cart['custom_data']['contents'][0])->toMatchArray(['id' => 'HNY-1', 'quantity' => 2, 'item_price' => 500]);

    Livewire::test(CartPage::class)->call('remove', $item->id)
        ->assertDispatched('hs-track', fn ($event, $params) => $params['name'] === 'RemoveFromCart' && $params['data']['items'][0]['id'] === 'HNY-1');
    expect(metaEvents())->toHaveKey('RemoveFromCart')
        ->and(tiktokEvents())->not->toHaveKey('RemoveFromCart')->not->toHaveKey('ViewCart'); // TikTok has no such events
});

it('takes wishlist and contact taps from the browser, with the price from the shop’s own records (TRK-072)', function () {
    adsLive();

    $track = $this->postJson('/shop-event', ['name' => 'AddToWishlist', 'product' => $this->product->id, 'value' => 1, 'price' => 1])
        ->assertOk()->json('track');
    expect($track['name'])->toBe('AddToWishlist')
        ->and($track['data']['value'])->toEqual(500)
        ->and($track['data']['items'][0]['id'])->toBe('HNY-1');
    $sent = metaEvents()['AddToWishlist'];
    expect($sent['event_id'])->toBe($track['eventId'])
        ->and($sent['custom_data']['value'])->toEqual(500)
        ->and(tiktokEvents())->toHaveKey('AddToWishlist');

    $this->postJson('/shop-event', ['name' => 'Contact', 'method' => 'whatsapp', 'event_id' => 'contact.abc12345xyz'])->assertOk();
    $contact = metaEvents()['Contact'];
    expect($contact['event_id'])->toBe('contact.abc12345xyz')
        ->and($contact['custom_data']['content_category'])->toBe('whatsapp');

    // Nothing else can be asked for through this door.
    $this->postJson('/shop-event', ['name' => 'Purchase', 'value' => 99999])->assertStatus(422);
    $this->postJson('/shop-event', ['name' => 'Contact', 'method' => 'x'])->assertStatus(422);
    $this->postJson('/shop-event', ['name' => 'Contact', 'method' => 'call', 'event_id' => 'purchase.HS-1'])->assertStatus(422);
    expect($this->postJson('/shop-event', ['name' => 'AddToWishlist', 'product' => 999999])->json('track'))->toBeNull();
    expect(metaEvents())->not->toHaveKey('Purchase');

    // Demo mode: no event at all.
    config(['hellosquare.mode' => 'demo']);
    $before = Http::recorded()->count();
    expect($this->postJson('/shop-event', ['name' => 'AddToWishlist', 'product' => $this->product->id])->json('track'))->toBeNull()
        ->and(Http::recorded()->count())->toBe($before);
});

it('sends a Lead once per phone number and the delivery step at checkout, never a Purchase (TRK-073)', function () {
    adsLive();
    app(CartService::class)->add($this->product, null, 1);

    $form = Livewire::test(Checkout::class)
        ->set('phone', '0171')
        ->assertNotDispatched('hs-track')
        ->set('phone', '01712345678')
        ->assertDispatched('hs-track', fn ($event, $params) => $params['name'] === 'Lead' && $params['data']['value'] == 500);

    $lead = metaEvents()['Lead'];
    expect($lead['user_data']['ph'])->toBe([hash('sha256', '8801712345678')])   // the number just typed already matches
        ->and($lead['custom_data']['content_ids'])->toBe(['HNY-1'])
        ->and(tiktokEvents())->toHaveKey('SubmitForm');

    // (In tests one app serves every request, so after-response sends repeat: count ids.)
    $leads = fn () => Http::recorded()->filter(fn ($pair) => str_contains($pair[0]->url(), 'graph.facebook.com') && $pair[0]['data'][0]['event_name'] === 'Lead')
        ->map(fn ($pair) => $pair[0]['data'][0]['event_id'])->unique()->count();
    $before = $leads();
    $form->set('name', 'Karim Mia')->set('address', 'House 1');
    expect($leads())->toBe($before);

    $form->set('districtId', $this->dhaka->id)
        ->assertDispatched('hs-track', fn ($event, $params) => $params['name'] === 'AddShippingInfo');
    expect(metaEvents())->toHaveKey('AddShippingInfo')->not->toHaveKey('Purchase');
});

it('follows a landing page order form: start of the form, then the phone number; nothing when the page’s tracking is off (TRK-074)', function () {
    adsLive();
    $page = app(LandingPages::class)->blank('Honey offer', $this->product);
    $page->update(['status' => 'active']);   // an offer price counts only on a published page
    $page->products()->update(['offer_price' => 45000, 'is_preselected' => true, 'default_quantity' => 1]);

    Livewire::test(LandingOrder::class, ['pageId' => $page->id])
        ->set('name', 'Karim Mia')
        ->assertDispatched('hs-track', fn ($event, $params) => $params['name'] === 'InitiateCheckout' && $params['data']['value'] == 450)
        ->set('phone', '01812345678')
        ->assertDispatched('hs-track', fn ($event, $params) => $params['name'] === 'Lead');
    expect(metaEvents())->toHaveKey('InitiateCheckout')->toHaveKey('Lead')->not->toHaveKey('Purchase')
        ->and(metaEvents()['InitiateCheckout']['custom_data']['value'])->toEqual(450);   // the page's offer price

    $quiet = app(LandingPages::class)->blank('Quiet offer', $this->product);
    $quiet->update(['settings' => ['tracking' => 'off'] + (array) $quiet->settings]);
    // (In tests one app serves every request, so after-response sends repeat: count ids.)
    $ids = fn () => Http::recorded()->map(fn ($pair) => $pair[0]['data'][0]['event_id'])->unique()->count();
    $before = $ids();
    Livewire::test(LandingOrder::class, ['pageId' => $quiet->id])
        ->set('name', 'Karim Mia')->set('phone', '01912345678')
        ->assertNotDispatched('hs-track');
    expect($ids())->toBe($before);
});

it('says an order came in when it is not a Purchase yet, and fires a kept event on the next page (TRK-075)', function () {
    adsLive();
    settings()->set('tracking.purchase_trigger', 'confirmed');
    $order = app(PlaceOrder::class)->handle(new OrderRequest(
        checkoutToken: (string) Str::uuid(),
        items: [['product_id' => $this->product->id, 'variant_id' => null, 'quantity' => 1]],
        name: 'Rahim Uddin', phone: '01712345678', address: 'House 1, Road 1', districtId: $this->dhaka->id, thanaId: null,
    ));

    $page = $this->get(route('orders.thanks', ['order' => $order->order_number, 'key' => $order->tracking_key]))->assertOk()->getContent();
    expect($page)->toContain('"OrderPlaced"')->toContain('placed.'.$order->order_number)->not->toContain('purchase.'.$order->order_number);
    expect(metaEvents())->toHaveKey('OrderPlaced')->not->toHaveKey('Purchase')
        ->and(metaEvents()['OrderPlaced']['event_id'])->toBe('placed.'.$order->order_number);

    // An event kept for the next page (sign-up) is printed once, then forgotten.
    $kept = ['name' => 'CompleteRegistration', 'eventId' => 'completeregistration.abc', 'data' => ['method' => 'phone']];
    $this->withSession(['hs_track_next' => [$kept]])->get('/products/honey')->assertSee('completeregistration.abc', false);
    $this->get('/products/honey')->assertDontSee('completeregistration.abc', false);
});

it('remembers Google’s newer ad click ids next to gclid (TRK-076)', function () {
    $this->get('/products/honey?gbraid=GB-123&wbraid=WB-456&utm_source=google')->assertOk();
    expect(session('utm'))->toMatchArray(['gbraid' => 'GB-123', 'wbraid' => 'WB-456', 'utm_source' => 'google']);
});
