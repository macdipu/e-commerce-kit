<?php

use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Content\Models\Banner;
use App\Domain\Content\Models\Page;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderStatusService;
use App\Domain\Shipping\Models\District;
use App\Livewire\Admin\Content\Banners;
use App\Livewire\Admin\Content\PageEdit;
use App\Livewire\Admin\Content\Pages;
use App\Livewire\Admin\Settings\Storefront;
use App\Livewire\Storefront\TrackOrder;
use Database\Seeders\ContentSeeder;
use Database\Seeders\LocationSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(LocationSeeder::class);
    $this->product = Product::query()->create(['type' => 'simple', 'name' => 'Honey', 'slug' => 'honey', 'sku' => 'HNY-1', 'price' => 50000, 'compare_at_price' => 60000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $this->product->forceFill(['stock' => 5])->save();
});

function placeTrackable(): Order
{
    return app(PlaceOrder::class)->handle(new OrderRequest(
        checkoutToken: (string) Str::uuid(),
        items: [['product_id' => test()->product->id, 'variant_id' => null, 'quantity' => 1]],
        name: 'Rahim', phone: '01712345678', address: 'House 1, Road 1',
        districtId: District::query()->where('name', 'Dhaka')->value('id'), thanaId: null,
    ));
}

// ---- Pages --------------------------------------------------------------------

it('seeds starter pages and links them in the footer with shop details filled in', function () {
    settings()->set('business.phone', '01700000000');
    $this->seed(ContentSeeder::class);

    expect(Page::query()->count())->toBe(8);
    $this->get('/')->assertSee(route('pages.show', 'privacy-policy'), false);
    $this->get(route('pages.show', 'contact'))->assertOk()->assertSee('01700000000')->assertDontSee('{phone}');

    // Re-running keeps the owner's edits.
    Page::query()->where('slug', 'about')->update(['title' => 'Our story']);
    $this->seed(ContentSeeder::class);
    expect(Page::query()->where('slug', 'about')->value('title'))->toBe('Our story');
});

it('sanitises page HTML and hides drafts', function () {
    Livewire::actingAs(staff(Role::Admin))->test(PageEdit::class)
        ->set('title', 'Warranty')
        ->set('body', '<p>One year</p><script>alert(1)</script><a href="javascript:alert(2)">x</a>')
        ->call('save')->assertHasNoErrors();

    $page = Page::query()->where('slug', 'warranty')->sole();
    expect($page->body)->toContain('One year')->not->toContain('<script>')->not->toContain('javascript:');
    $this->get('/pages/warranty')->assertOk()->assertSee('One year');

    $page->update(['is_published' => false]);
    $this->get('/pages/warranty')->assertNotFound();
});

it('does not let shop details inject HTML into pages', function () {
    settings()->set('business.name', '<img src=x onerror=alert(1)>');
    Page::query()->create(['title' => 'About', 'slug' => 'about', 'body' => '<p>Welcome to {shop_name}</p>']);

    $this->get('/pages/about')->assertOk()->assertDontSee('<img src=x onerror', false);
});

it('restricts content management to permitted staff', function () {
    Livewire::actingAs(staff(Role::Sales))->test(Pages::class)->assertForbidden();
    Livewire::actingAs(staff(Role::Sales))->test(PageEdit::class)->assertForbidden();
    $this->actingAs(staff(Role::Sales))->get('/admin/content/pages/new')->assertForbidden();
    Livewire::actingAs(staff(Role::Sales))->test(Banners::class)->assertForbidden();
    Livewire::actingAs(staff(Role::Sales))->test(Storefront::class)->assertForbidden();
});

// ---- Banners ------------------------------------------------------------------

it('shows active home banners and rejects unsafe links', function () {
    Storage::fake(config('hellosquare.media_disk'));
    $admin = staff(Role::Admin);

    Livewire::actingAs($admin)->test(Banners::class)->call('create')
        ->set('image', UploadedFile::fake()->image('b.jpg', 1600, 600))
        ->set('link', 'javascript:alert(1)')->call('save')->assertHasErrors('link');

    Livewire::actingAs($admin)->test(Banners::class)->call('create')
        ->set('image', UploadedFile::fake()->image('b.jpg', 1600, 600))
        ->set('title', 'Eid offer')->set('link', '/category/honey')->call('save')->assertHasNoErrors();

    $this->get('/')->assertOk()->assertSee('Eid offer')->assertSee('/category/honey', false);

    Banner::query()->update(['ends_at' => now()->subMinute()]);
    $this->get('/')->assertDontSee('Eid offer');
});

// ---- SEO ----------------------------------------------------------------------

it('blocks all crawlers in demo mode and lists the sitemap in production', function () {
    $this->get('/robots.txt')->assertOk()->assertSee('Disallow: /')->assertDontSee('Sitemap:');

    config(['hellosquare.mode' => 'production']);
    $this->get('/robots.txt')->assertOk()->assertSee('Disallow: /checkout')->assertSee('Sitemap: '.route('seo.sitemap'));
});

it('builds a valid sitemap with products and pages only when visible', function () {
    Page::query()->create(['title' => 'About', 'slug' => 'about', 'body' => '<p>x</p>']);
    Page::query()->create(['title' => 'Draft', 'slug' => 'draft', 'body' => '<p>x</p>', 'is_published' => false]);
    Product::query()->create(['type' => 'simple', 'name' => 'Hidden', 'slug' => 'hidden', 'price' => 100, 'status' => 'draft']);

    $xml = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8')->getContent();

    $doc = simplexml_load_string($xml);
    expect($doc)->not->toBeFalse();
    $locs = [];
    foreach ($doc->url as $u) {
        $locs[] = (string) $u->loc;
    }
    expect($locs)->toContain($this->product->url(), route('pages.show', 'about'))
        ->not->toContain(route('pages.show', 'draft'), route('products.show', 'hidden'));
});

it('publishes a catalogue feed whose ids match the pixel ids', function () {
    $this->product->images()->create(['path' => 'p/a-large.webp', 'sizes' => ['large' => 'p/a-large.webp'], 'position' => 0]);

    $var = Product::query()->create(['type' => 'variable', 'name' => 'Rice', 'slug' => 'rice', 'price' => 10000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $var->images()->create(['path' => 'p/r-large.webp', 'sizes' => ['large' => 'p/r-large.webp'], 'position' => 0]);
    $v = (new ProductVariant)->forceFill(['product_id' => $var->id, 'title' => '5 kg', 'price' => 45000, 'stock' => 0, 'is_active' => true]);
    $v->save();

    $xml = $this->get('/feeds/products.xml')->assertOk()->getContent();
    $doc = simplexml_load_string($xml);
    expect($doc)->not->toBeFalse();

    $items = collect();
    foreach ($doc->channel->item as $i) {
        $items->push($i->children('g', true));
    }
    $honey = $items->first(fn ($g) => (string) $g->id === 'HNY-1');
    expect((string) $honey->price)->toBe('600.00 BDT')->and((string) $honey->sale_price)->toBe('500.00 BDT')
        ->and((string) $honey->availability)->toBe('in_stock');

    $rice = $items->first(fn ($g) => (string) $g->id === 'P'.$var->id.'-V'.$v->id);
    expect($rice)->not->toBeNull()->and((string) $rice->item_group_id)->toBe('P'.$var->id)
        ->and((string) $rice->link)->toEndWith('?variant='.$v->id);
});

// ---- Order tracking -----------------------------------------------------------

it('shows an order to someone with the order number and the right phone', function () {
    $order = placeTrackable();
    app(OrderStatusService::class)->transition($order, OrderStatus::Confirmed);

    Livewire::test(TrackOrder::class)
        ->set('orderNumber', strtolower($order->order_number))->set('phone', '+8801712345678')
        ->call('find')
        ->assertHasNoErrors()
        ->assertSet('stage', 'result')
        ->assertSee('Honey');
});

it('does not reveal orders for a wrong phone and rate limits guessing', function () {
    $order = placeTrackable();

    $c = Livewire::test(TrackOrder::class)->set('orderNumber', $order->order_number)->set('phone', '01999999999');
    foreach (range(1, 5) as $i) {
        $c->call('find')->assertHasErrors('orderNumber')->assertSet('stage', 'form')->assertDontSee('Honey');
    }

    // Even the right phone is refused while the order number is locked.
    $c->set('phone', '01712345678')->call('find')->assertHasErrors('orderNumber')->assertSet('stage', 'form');
});

it('requires an SMS code when the shop switches it on', function () {
    settings()->set('storefront.track_requires_otp', true);
    $order = placeTrackable();

    $c = Livewire::test(TrackOrder::class)->set('orderNumber', $order->order_number)->set('phone', '01712345678')
        ->call('find')->assertSet('stage', 'otp')->assertDontSee('Honey');

    $code = $c->get('demoCode');
    $c->set('code', '000000')->call('verify')->assertHasErrors('code')->assertSet('stage', 'otp');
    $c->set('code', $code)->call('verify')->assertSet('stage', 'result')->assertSee('Honey');
});

it('opens the order directly from the secret thank-you link only with the right key', function () {
    $order = placeTrackable();

    $this->get(route('orders.track', ['order' => $order->order_number, 'key' => $order->tracking_key]))->assertOk()->assertSee('Honey');
    $this->get(route('orders.track', ['order' => $order->order_number, 'key' => 'wrong']))->assertOk()->assertDontSee('Honey');
});

// ---- Storefront settings -------------------------------------------------------

it('saves storefront texts', function () {
    Livewire::actingAs(staff(Role::Admin))->test(Storefront::class)
        ->set('announcement', 'Free delivery this week')
        ->set('heroTitle', 'Fresh honey from the Sundarbans')
        ->call('save')->assertHasNoErrors();

    $this->get('/')->assertSee('Free delivery this week')->assertSee('Fresh honey from the Sundarbans');
});
