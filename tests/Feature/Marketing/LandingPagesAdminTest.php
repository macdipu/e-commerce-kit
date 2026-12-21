<?php

use App\Domain\Access\Permission as P;
use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Product;
use App\Domain\Customers\Models\Customer;
use App\Domain\Landing\Models\LandingPage;
use App\Domain\Orders\Models\Order;
use App\Domain\Shipping\Models\District;
use App\Livewire\Admin\Landing\Create as LandingCreate;
use App\Livewire\Admin\Landing\Edit as LandingEdit;
use App\Livewire\Admin\Landing\Index as LandingIndex;
use App\Livewire\Storefront\LandingOrder;
use App\Models\User;
use Database\Seeders\LocationSeeder;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(LocationSeeder::class);
    $this->product = Product::query()->create(['type' => 'simple', 'name' => 'Panjabi', 'slug' => 'panjabi-'.Str::random(4), 'price' => 200000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $this->product->forceFill(['stock' => 20])->save();
});

function landingPageFor(Product $product, array $attrs = []): LandingPage
{
    $page = LandingPage::query()->create(array_merge(['title' => 'Eid panjabi offer', 'slug' => 'eid-'.Str::lower(Str::random(4)), 'status' => 'active'], $attrs));
    $page->products()->create(['product_id' => $product->id, 'default_quantity' => 1, 'is_preselected' => true]);

    return $page;
}

it('creates a page from a ready-made template', function () {
    Livewire::actingAs(staff(Role::Manager))->test(LandingCreate::class)
        ->set('title', 'Flash sale')
        ->set('template', 'flash')
        ->call('create')
        ->assertHasNoErrors()
        ->assertRedirect();

    $page = LandingPage::query()->where('title', 'Flash sale')->sole();
    expect($page->status)->toBe('draft')
        ->and($page->sections()->pluck('type')->all())->toBe(['notice', 'hero', 'countdown', 'products', 'order_form', 'cta'])
        ->and($page->sections()->where('type', 'countdown')->first()->data['ends_at'])->not->toBe('');

    Livewire::actingAs(staff(Role::Manager))->test(LandingCreate::class)
        ->set('title', 'Coming soon')->set('template', 'preorder')->call('create')->assertHasNoErrors();
    expect(LandingPage::query()->where('title', 'Coming soon')->sole()->setting('preorder_mode'))->toBe('waitlist');

    Livewire::actingAs(staff(Role::Manager))->test(LandingCreate::class)
        ->set('title', 'Bad')->set('template', 'nope')->call('create')->assertHasErrors('template');
});

it('starts a new page as a copy of an existing one', function () {
    $source = landingPageFor($this->product);
    $source->sections()->create(['type' => 'hero', 'data' => ['heading' => 'Big Eid offer'], 'position' => 0]);
    $source->forceFill(['views' => 500])->save();

    Livewire::actingAs(staff(Role::Manager))->test(LandingCreate::class)
        ->set('title', 'Puja offer')->set('template', 'copy')->call('create')->assertHasErrors('copyFrom')
        ->set('copyFrom', $source->id)->call('create')->assertHasNoErrors();

    $copy = LandingPage::query()->where('title', 'Puja offer')->sole();
    expect($copy->status)->toBe('draft')
        ->and($copy->views)->toBe(0)
        ->and($copy->slug)->not->toBe($source->slug)
        ->and($copy->sections()->first()->data['heading'])->toBe('Big Eid offer')
        ->and($copy->products()->count())->toBe(1);
});

it('counts real visits once per session and skips bots and staff', function () {
    $page = landingPageFor($this->product);

    $this->get('/landing/'.$page->slug)->assertOk();
    $this->get('/landing/'.$page->slug)->assertOk(); // same session
    expect($page->fresh()->views)->toBe(1);

    $this->flushSession();
    $this->withHeader('User-Agent', 'facebookexternalhit/1.1')->get('/landing/'.$page->slug)->assertOk();
    $this->flushSession();
    $this->withHeader('User-Agent', 'Mozilla/5.0 (compatible; Googlebot/2.1)')->get('/landing/'.$page->slug)->assertOk();
    expect($page->fresh()->views)->toBe(1);

    $this->flushSession();
    $this->withHeader('User-Agent', 'Mozilla/5.0 (Linux; Android 14) Chrome/120 Mobile')->actingAs(staff(Role::Manager))->get('/landing/'.$page->slug)->assertOk();
    expect($page->fresh()->views)->toBe(1);
});

it('shows visits, orders and conversion on the cards', function () {
    $page = landingPageFor($this->product);
    $page->forceFill(['views' => 40])->save();
    $customer = Customer::query()->create(['phone' => '01711111111']);
    foreach (range(1, 2) as $i) {
        (new Order)->forceFill([
            'customer_id' => $customer->id, 'order_number' => 'HS-LP000'.$i, 'tracking_key' => Str::random(10), 'checkout_token' => (string) Str::uuid(), 'landing_page_id' => $page->id, 'source' => 'landing',
            'subtotal' => 200000, 'total' => 200000, 'shipping_name' => 'x', 'shipping_phone' => '0171111111'.$i, 'shipping_address' => 'x', 'placed_at' => now(),
        ])->save();
    }

    Livewire::actingAs(staff(Role::Manager))->test(LandingIndex::class)
        ->assertSee('Eid panjabi offer')
        ->assertSee('for Panjabi')
        ->assertSeeHtml('<b>40</b> <span class="k">visits</span>')
        ->assertSeeHtml('<b>2</b> <span class="k">orders</span>')
        ->assertSeeHtml('<b>5%</b> <span class="k">convert</span>')
        ->assertSee('Copy link')
        ->assertSee($page->url());
});

it('exports landing page results only with the export permission', function () {
    landingPageFor($this->product);

    $user = User::factory()->create();
    $user->givePermissionTo(P::ManageLandingPages->value);
    Livewire::actingAs($user)->test(LandingIndex::class)->call('export')->assertForbidden();

    Livewire::actingAs(staff(Role::Manager))->test(LandingIndex::class)->call('export')->assertFileDownloaded();
    $this->assertDatabaseHas('audit_logs', ['action' => 'landing.exported']);
});

it('reorders, hides and saves sections and publishes the page', function () {
    $page = landingPageFor($this->product, ['status' => 'draft']);
    $page->sections()->create(['type' => 'cta', 'data' => ['heading' => 'Order today'], 'position' => 0]);
    $page->sections()->create(['type' => 'faq', 'data' => ['items' => [['question' => 'Q?', 'answer' => 'A.']]], 'position' => 1]);

    Livewire::actingAs(staff(Role::Manager))->test(LandingEdit::class, ['landingPage' => $page])
        ->assertSet('openSection', 0)
        ->call('moveSection', 1, -1)
        ->set('sections.1.is_visible', false)
        ->call('publish')
        ->assertHasNoErrors();

    $page->refresh();
    expect($page->status)->toBe('active')
        ->and($page->sections()->pluck('type')->all())->toBe(['faq', 'cta'])
        ->and($page->sections()->where('type', 'cta')->value('is_visible'))->toBeFalse();
    $this->get('/landing/'.$page->slug)->assertOk()->assertDontSee('Order today');
});

it('keeps the page a draft when publishing fails validation and opens the broken section', function () {
    $page = landingPageFor($this->product, ['status' => 'draft']);
    $page->sections()->create(['type' => 'faq', 'data' => [], 'position' => 0]);
    $page->sections()->create(['type' => 'cta', 'data' => ['heading' => ''], 'position' => 1]);

    Livewire::actingAs(staff(Role::Manager))->test(LandingEdit::class, ['landingPage' => $page])
        ->call('publish')
        ->assertHasErrors('sections.1.data.heading')
        ->assertSet('status', 'draft')
        ->assertSet('openSection', 1);

    expect($page->fresh()->status)->toBe('draft');
});

it('turns tracking off for one page: no pixels and no purchase event for its orders', function () {
    config(['hellosquare.mode' => 'production']);
    settings()->set('tracking.meta_pixel_id', '123456789012');
    settings()->set('tracking.meta_enabled', true);
    $page = landingPageFor($this->product);

    $this->get('/landing/'.$page->slug)->assertOk()->assertSee('fbevents.js', false);

    Livewire::actingAs(staff(Role::Manager))->test(LandingEdit::class, ['landingPage' => $page])
        ->set('tracking', 'off')->call('save')->assertHasNoErrors();
    expect($page->fresh()->setting('tracking'))->toBe('off');
    auth()->logout();

    $this->get('/landing/'.$page->slug)->assertOk()->assertDontSee('fbevents.js', false)->assertSee('Tracking is off for this landing page', false);

    $offer = $page->products()->first();
    Livewire::test(LandingOrder::class, ['pageId' => $page->id])
        ->assertSet("quantities.{$offer->id}", 1)
        ->set('name', 'Landing Buyer')->set('phone', '01812345678')->set('address', 'House 5')
        ->set('districtId', District::query()->where('name', 'Dhaka')->value('id'))
        ->call('placeOrder')->assertHasNoErrors();

    $order = Order::query()->sole();
    expect($order->tracking_context['consent'])->toBeFalse()
        ->and($order->tracking_context['tracking_off'])->toBeTrue();
    $this->get(route('orders.thanks', ['order' => $order->order_number, 'key' => $order->tracking_key]))->assertOk()->assertDontSee("hsTrack('Purchase'", false);

    Livewire::actingAs(staff(Role::Manager))->test(LandingEdit::class, ['landingPage' => $page])
        ->set('tracking', 'maybe')->call('save')->assertHasErrors('tracking');
});

it('LND-018 opens "New landing page" as a page of its own, not a popup', function () {
    $manager = staff(Role::Manager);

    $this->actingAs($manager)->get(route('admin.landing.index'))->assertOk()
        ->assertSee(route('admin.landing.create'), false)
        ->assertDontSee('role="dialog"', false);
    $this->actingAs($manager)->get(route('admin.landing.create'))->assertOk()
        ->assertSee('New landing page')->assertSee('Choose a design');
    // "Copy a page" opens the same page with that choice made.
    $this->actingAs($manager)->get(route('admin.landing.create', ['start' => 'copy']))->assertOk()->assertSee('Page to copy');

    $this->actingAs(staff(Role::Support))->get(route('admin.landing.create'))->assertForbidden();
});

it('LND-019 connects the chosen product when the page is created, one line per size or colour', function () {
    $simple = Product::query()->create(['type' => 'simple', 'name' => 'Honey', 'slug' => 'honey-'.Str::lower(Str::random(4)), 'price' => 60000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $shirt = Product::query()->create(['type' => 'variable', 'name' => 'Panjabi', 'slug' => 'panjabi-'.Str::lower(Str::random(4)), 'price' => 150000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $red = $shirt->variants()->create(['title' => 'Red', 'price' => 150000]);
    $blue = $shirt->variants()->create(['title' => 'Blue', 'price' => 150000]);

    Livewire::actingAs(staff(Role::Manager))->test(LandingCreate::class)
        ->set('title', 'Honey offer')->set('productId', $simple->id)->call('create')->assertHasNoErrors()->assertRedirect();
    $rows = LandingPage::query()->where('title', 'Honey offer')->sole()->products;
    expect($rows)->toHaveCount(1)
        ->and($rows[0]->product_id)->toBe($simple->id)
        ->and($rows[0]->is_preselected)->toBeTrue();

    Livewire::actingAs(staff(Role::Manager))->test(LandingCreate::class)
        ->set('title', 'Panjabi offer')->set('productId', $shirt->id)->call('create')->assertHasNoErrors();
    $rows = LandingPage::query()->where('title', 'Panjabi offer')->sole()->products;
    expect($rows->pluck('product_variant_id')->all())->toBe([$red->id, $blue->id])
        ->and($rows->pluck('is_preselected')->all())->toBe([true, false]);

    // A product that does not exist is refused; no product at all is fine.
    Livewire::actingAs(staff(Role::Manager))->test(LandingCreate::class)
        ->set('title', 'Nothing yet')->set('productId', 999999)->call('create')->assertHasErrors('productId')
        ->set('productId', null)->call('create')->assertHasNoErrors();
    expect(LandingPage::query()->where('title', 'Nothing yet')->sole()->products)->toHaveCount(0);
});
