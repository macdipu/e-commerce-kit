<?php

use App\Domain\Access\Permission;
use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Fraud\Models\BlocklistEntry;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Events\OrderStatusChanged;
use App\Domain\Orders\Models\Order;
use App\Domain\Recommendations\Ai\PromptBuilder;
use App\Domain\Shipping\DeliveryCalculator;
use App\Domain\Shipping\Models\DeliveryZone;
use App\Domain\Shipping\Models\District;
use App\Domain\Shipping\Models\Shipment;
use App\Livewire\Admin\Settings\Ai;
use App\Livewire\Admin\Settings\Business;
use App\Livewire\Admin\Settings\CourierRecords;
use App\Livewire\Admin\Settings\Delivery;
use App\Livewire\Admin\Settings\Fraud;
use App\Livewire\Admin\Settings\OrderGeneral;
use App\Livewire\Admin\Settings\Storefront;
use App\Livewire\Admin\Settings\Website;
use App\Livewire\Storefront\ShoppingAssistant;
use Database\Seeders\LocationSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Livewire;

/** A real order placed through checkout (Dhaka), for the courier and fraud tests below. */
function redesignOrder(string $phone = '01712345675'): Order
{
    if (! District::query()->exists()) {
        test()->seed(LocationSeeder::class);
    }
    $product = Product::query()->firstOrCreate(['slug' => 'redesign-honey'], ['type' => 'simple', 'name' => 'Honey', 'price' => 60000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $product->forceFill(['stock' => 50])->save();

    return app(PlaceOrder::class)->handle(new OrderRequest(
        checkoutToken: (string) Str::uuid(), items: [['product_id' => $product->id, 'variant_id' => null, 'quantity' => 1]],
        name: 'Test Customer', phone: $phone, address: 'House 1, Road 2, Mirpur',
        districtId: District::query()->where('name', 'Dhaka')->value('id'), thanaId: null,
    ));
}

// --- Every page opens in the new look -------------------------------------------------

it('opens every settings page with its own header and the save bar', function (string $path, string $title) {
    $this->actingAs(staff(Role::SuperAdmin))->get(adminUrl($path))
        ->assertOk()->assertSee('data-page-head', false)->assertSee($title);
})->with([
    ['settings/business', 'Business'],
    ['settings/website', 'Website & domain'],
    ['settings/storefront', 'Homepage sections'],
    ['settings/delivery', 'Delivery areas'],
    ['settings/order-management', 'Order numbers'],
    ['settings/payments', 'Cash on delivery'],
    ['settings/couriers', 'Carrybee'],
    ['settings/courier-records', 'Parcels'],
    ['settings/fraud', 'Blocked numbers'],
    ['settings/sms', 'Send SMS when'],
    ['settings/email', 'Sending method'],
    ['settings/telegram', 'Notify me about'],
    ['settings/customer-sign-in', 'Sign-in options'],
    ['settings/ai', 'Extra instructions'],
    ['settings/tracking', 'Events sent'],
    ['updates', 'Automatic updates'],
]);

it('shows the real couriers only (RedX was removed)', function () {
    $this->actingAs(staff(Role::Admin))->get(adminUrl('settings/couriers'))
        ->assertSee('Steadfast')->assertSee('Pathao')->assertSee('Carrybee')->assertDontSee('RedX');
});

it('never sends saved secrets back to the settings pages', function () {
    settings()->set('couriers.steadfast_api_key', 'sf-secret-key-123', secret: true);
    settings()->set('telegram.bot_token', '123456:telegram-secret', secret: true);
    settings()->set('ai.api_key', 'sk-ai-secret', secret: true);
    $admin = staff(Role::Admin);
    $this->actingAs($admin)->get(adminUrl('settings/couriers'))->assertOk()->assertDontSee('sf-secret-key-123');
    $this->actingAs($admin)->get(adminUrl('settings/telegram'))->assertOk()->assertDontSee('telegram-secret');
    $this->actingAs($admin)->get(adminUrl('settings/ai'))->assertOk()->assertDontSee('sk-ai-secret');
});

// --- Business: invoice details --------------------------------------------------------

it('saves the invoice name, BIN and footer', function () {
    Livewire::actingAs(staff(Role::Admin))->test(Business::class)
        ->set('form.phone', '01712345678')
        ->set('form.invoice_name', 'Demo Shop Ltd.')
        ->set('form.bin', '000123456-0101')
        ->set('form.invoice_footer', 'Exchange within 7 days with this invoice.')
        ->call('save')->assertHasNoErrors();

    expect(settings('business.invoice_name'))->toBe('Demo Shop Ltd.')
        ->and(settings('business.bin'))->toBe('000123456-0101')
        ->and(settings('business.invoice_footer'))->toBe('Exchange within 7 days with this invoice.');
});

it('rejects a BIN with odd characters', function () {
    Livewire::actingAs(staff(Role::Admin))->test(Business::class)
        ->set('form.bin', '<b>123</b>')->call('save')->assertHasErrors('form.bin');
});

// --- Website: search engines and shop open/closed -------------------------------------

it('saves search engine texts and uses them on the home page', function () {
    Livewire::actingAs(staff(Role::Admin))->test(Website::class)
        ->set('seoTitle', 'Pure Honey Shop | Bangladesh')
        ->set('seoDescription', 'Raw honey delivered across Bangladesh.')
        ->call('save')->assertHasNoErrors();

    $this->get('/')->assertOk()
        ->assertSee('<title>Pure Honey Shop | Bangladesh</title>', false)
        ->assertSee('content="Raw honey delivered across Bangladesh."', false);
});

it('limits the search title length', function () {
    Livewire::actingAs(staff(Role::Admin))->test(Website::class)
        ->set('seoTitle', str_repeat('a', 71))->call('save')->assertHasErrors('seoTitle');
});

it('asks search engines to stay away when indexing is switched off', function () {
    config(['hellosquare.mode' => 'production']); // demo shops are never indexed anyway
    $this->get('/robots.txt')->assertSee('Sitemap:');
    $this->get('/')->assertDontSee('noindex, nofollow');

    settings()->set('seo.allow_indexing', false);

    $this->get('/robots.txt')->assertSee('Disallow: /')->assertDontSee('Sitemap:');
    $this->get('/')->assertSee('<meta name="robots" content="noindex, nofollow">', false);
});

it('shows a coming soon page to visitors while the shop is closed', function () {
    Livewire::actingAs(staff(Role::Admin))->test(Website::class)
        ->set('shopOpen', false)->set('closedMessage', 'Opening on 1 January!')
        ->call('save')->assertHasNoErrors();
    auth()->logout();

    $this->get('/')->assertStatus(503)->assertSee('Opening on 1 January!');
    $this->get('/shop')->assertStatus(503);
    $this->get('/checkout')->assertStatus(503);
    // Still open: the admin sign-in, order tracking, robots.txt and the domain check.
    $this->get(route('login'))->assertOk();
    $this->get(route('orders.track'))->assertOk();
    $this->get('/robots.txt')->assertOk();
    $this->get('/.well-known/hellosquare')->assertOk();
});

it('still shows the closed shop to signed-in staff', function () {
    settings()->set('shop.open', false);

    $this->actingAs(staff(Role::Sales))->get('/')->assertOk();
});

// --- Storefront: sections and product cards -------------------------------------------

it('saves the storefront display options', function () {
    Livewire::actingAs(staff(Role::Admin))->test(Storefront::class)
        ->set('sections.home_reviews', false)->set('sections.home_best_sellers', false)
        ->set('cardsPerRow', 5)->set('imageShape', 'portrait')->set('quickAdd', 'hide')
        ->set('showDiscountBadge', false)->set('showStockLeft', true)->set('showSearch', false)
        ->call('save')->assertHasNoErrors()->assertDispatched('hs-toast');

    expect(settings('storefront.home_reviews'))->toBeFalse()
        ->and(settings('storefront.home_best_sellers'))->toBeFalse()
        ->and(settings('storefront.home_slider'))->toBeTrue()
        ->and(settings('storefront.cards_per_row'))->toBe(5)
        ->and(settings('storefront.image_shape'))->toBe('portrait')
        ->and(settings('storefront.quick_add'))->toBe('hide')
        ->and(settings('storefront.show_discount_badge'))->toBeFalse()
        ->and(settings('storefront.show_stock_left'))->toBeTrue()
        ->and(settings('storefront.show_search'))->toBeFalse();
});

it('rejects unknown card options', function () {
    Livewire::actingAs(staff(Role::Admin))->test(Storefront::class)
        ->set('cardsPerRow', 7)->set('imageShape', 'round')->set('quickAdd', 'hover')
        ->call('save')->assertHasErrors(['cardsPerRow', 'imageShape', 'quickAdd']);
});

it('leaves switched-off sections out of the home page', function () {
    Product::query()->forceCreate(['type' => 'simple', 'name' => 'Mustard Oil', 'slug' => 'mustard-oil', 'price' => 30000, 'status' => 'active', 'published_at' => now()->subDay(), 'sold_count' => 5]);

    $this->get('/')->assertOk()->assertViewHas('topSelling', fn ($c) => $c->isNotEmpty())->assertViewHas('showHero', true);

    settings()->setMany('storefront', ['home_best_sellers' => false, 'home_slider' => false, 'home_all_products' => false]);

    $this->get('/')->assertOk()
        ->assertViewHas('topSelling', fn ($c) => $c->isEmpty())
        ->assertViewHas('more', fn ($c) => $c->isEmpty())
        ->assertViewHas('showHero', false)
        ->assertDontSee('Our products will appear here soon.');
});

it('applies the product card options in the shop', function () {
    Product::query()->forceCreate(['type' => 'simple', 'name' => 'Ghee 1kg', 'slug' => 'ghee', 'price' => 90000, 'compare_at_price' => 120000,
        'status' => 'active', 'published_at' => now()->subDay(), 'track_stock' => true, 'stock' => 2, 'low_stock_threshold' => 5]);

    $this->get('/shop')->assertOk()->assertSee('Save 25%')->assertSee('Add To Cart')->assertDontSee('Only 2 left');

    settings()->setMany('storefront', ['show_discount_badge' => false, 'quick_add' => 'hide', 'show_stock_left' => true, 'show_search' => false]);

    $this->get('/shop')->assertOk()->assertDontSee('Save 25%')->assertDontSee('Add To Cart')->assertSee('Only 2 left')
        ->assertDontSee('id="q-desktop"', false);
});

// --- Delivery: shop-wide free delivery and the order note ------------------------------

it('makes delivery free above the shop-wide limit', function () {
    $zone = new DeliveryZone(['name' => 'Outside Dhaka', 'charge' => 13000, 'free_delivery_over' => null]);
    $calc = app(DeliveryCalculator::class);

    expect($calc->charge($zone, 300000))->toBe(13000);

    settings()->set('checkout.free_delivery_over', 250000);
    expect($calc->charge($zone, 249999))->toBe(13000)
        ->and($calc->charge($zone, 250000))->toBe(0);
});

it('saves the free delivery limit and the order note switch', function () {
    $this->seed(LocationSeeder::class);

    Livewire::actingAs(staff(Role::Admin))->test(Delivery::class)
        ->set('freeOverEnabled', true)->set('freeOver', '2500')->set('showNote', false)
        ->call('save')->assertHasNoErrors();

    expect(settings('checkout.free_delivery_over'))->toBe(250000)
        ->and(settings('checkout.show_note'))->toBeFalse();

    Livewire::actingAs(staff(Role::Admin))->test(Delivery::class)
        ->assertSet('freeOverEnabled', true)->assertSet('freeOver', '2500')
        ->set('freeOverEnabled', false)->call('save')->assertHasNoErrors();
    expect(settings('checkout.free_delivery_over'))->toBe(0);
});

it('asks for the free delivery amount when the limit is switched on', function () {
    $this->seed(LocationSeeder::class);

    Livewire::actingAs(staff(Role::Admin))->test(Delivery::class)
        ->set('freeOverEnabled', true)->set('freeOver', '')->call('save')->assertHasErrors('freeOver');
    Livewire::actingAs(staff(Role::Admin))->test(Delivery::class)
        ->set('freeOverEnabled', true)->set('freeOver', '0')->call('save')->assertHasErrors('freeOver');
});

it('charges no delivery on a real order above the shop-wide limit', function () {
    settings()->set('checkout.free_delivery_over', 50000);

    $order = redesignOrder(); // one item of ৳600

    expect($order->delivery_charge)->toBe(0);
});

it('removes a delivery area when saved', function () {
    $this->seed(LocationSeeder::class);
    $c = Livewire::actingAs(staff(Role::Admin))->test(Delivery::class);
    $count = count($c->get('zones'));
    $c->call('addZone')->set('zones.'.$count.'.name', 'Hill tracts')->set('zones.'.$count.'.charge', '150')->call('save')->assertHasNoErrors();
    expect(DeliveryZone::query()->where('name', 'Hill tracts')->exists())->toBeTrue();

    $c = Livewire::actingAs(staff(Role::Admin))->test(Delivery::class);
    $index = collect($c->get('zones'))->search(fn ($z) => $z['name'] === 'Hill tracts');
    $c->call('removeZone', $index)->call('save')->assertHasNoErrors();
    expect(DeliveryZone::query()->where('name', 'Hill tracts')->exists())->toBeFalse();
});

// --- Order management: general settings ------------------------------------------------

it('saves the order number prefix from order management', function () {
    Livewire::actingAs(staff(Role::Admin))->test(OrderGeneral::class)
        ->set('orderPrefix', 'ds')->call('save')->assertHasNoErrors()->assertDispatched('hs-toast');

    expect(settings('orders.number_prefix'))->toBe('DS');
    expect(redesignOrder()->order_number)->toStartWith('DS-');
});

it('validates the order number prefix', function () {
    Livewire::actingAs(staff(Role::Admin))->test(OrderGeneral::class)
        ->set('orderPrefix', 'AB12')->call('save')->assertHasErrors('orderPrefix');
});

it('keeps general order settings to staff who manage settings', function () {
    Livewire::actingAs(staff(Role::Sales))->test(OrderGeneral::class)->assertForbidden();
});

// --- Fraud rules: auto-block numbers with many returns ----------------------------------

it('blocks a number once it reaches the returned orders limit', function () {
    Livewire::actingAs(staff(Role::Admin))->test(Fraud::class)
        ->set('autoBlockReturns', 2)->call('save')->assertHasNoErrors();
    expect((int) settings('fraud.auto_block_returns'))->toBe(2);

    $first = redesignOrder('01812345678');
    $first->forceFill(['status' => OrderStatus::Returned])->save();
    OrderStatusChanged::dispatch($first, OrderStatus::Returning, OrderStatus::Returned);
    expect(BlocklistEntry::query()->where('value', '01812345678')->exists())->toBeFalse();

    $second = redesignOrder('01812345678');
    $second->forceFill(['status' => OrderStatus::Returned])->save();
    OrderStatusChanged::dispatch($second, OrderStatus::Returning, OrderStatus::Returned);

    $entry = BlocklistEntry::query()->where('type', 'phone')->where('value', '01812345678')->first();
    expect($entry)->not->toBeNull()->and($entry->reason)->toContain('2 returned');
});

it('does not auto-block when the rule is off', function () {
    settings()->set('fraud.auto_block_returns', 0);
    $order = redesignOrder('01912345678');
    $order->forceFill(['status' => OrderStatus::Returned])->save();
    OrderStatusChanged::dispatch($order, OrderStatus::Returning, OrderStatus::Returned);

    expect(BlocklistEntry::query()->count())->toBe(0);
});

it('rejects a negative auto-block limit', function () {
    Livewire::actingAs(staff(Role::Admin))->test(Fraud::class)
        ->set('autoBlockReturns', -1)->call('save')->assertHasErrors('autoBlockReturns');
});

// --- Courier records: parcels list and Sync now ----------------------------------------

it('lists parcels with stats and filters', function () {
    $order = redesignOrder();
    Shipment::query()->forceCreate(['order_id' => $order->id, 'courier' => 'steadfast', 'consignment_id' => '9001', 'tracking_code' => 'SF-TRACK-1',
        'status' => 'in_transit', 'cod_amount' => 66000, 'booked_at' => now()]);
    Shipment::query()->forceCreate(['order_id' => $order->id, 'courier' => 'pathao', 'consignment_id' => '9002', 'tracking_code' => 'PT-TRACK-2',
        'status' => 'delivered', 'cod_amount' => 50000, 'booked_at' => now(), 'is_active' => false]);

    Livewire::actingAs(staff(Role::Admin))->test(CourierRecords::class)
        ->assertSee('SF-TRACK-1')->assertSee('PT-TRACK-2')->assertSee($order->order_number)
        ->assertViewHas('stats', fn ($s) => $s['sent'] === 2 && $s['delivered'] === 100 && $s['cod'] === 66000)
        ->set('parcelCourier', 'pathao')->assertDontSee('SF-TRACK-1')->assertSee('PT-TRACK-2')
        ->set('parcelCourier', '')->set('parcelSearch', 'SF-TRACK')->assertSee('SF-TRACK-1')->assertDontSee('PT-TRACK-2');
});

it('syncs open parcels with the courier on Sync now', function () {
    settings()->set('couriers.steadfast_api_key', 'k', secret: true);
    settings()->set('couriers.steadfast_secret_key', 's', secret: true);
    Http::fake(['portal.packzy.com/api/v1/status_by_cid/*' => Http::response(['status' => 200, 'delivery_status' => 'in_review'])]);
    $order = redesignOrder();
    $parcel = Shipment::query()->forceCreate(['order_id' => $order->id, 'courier' => 'steadfast', 'consignment_id' => '7001', 'status' => 'pending', 'cod_amount' => 66000, 'booked_at' => now()]);

    Livewire::actingAs(staff(Role::Admin))->test(CourierRecords::class)
        ->call('syncNow')->assertSet('syncOk', true)->assertSee('Updated 1 parcel');

    expect($parcel->fresh()->last_synced_at)->not->toBeNull();
    Http::assertSent(fn ($r) => str_contains($r->url(), 'status_by_cid/7001'));
});

it('hides parcels from staff who cannot see orders', function () {
    $user = staff();
    $user->givePermissionTo(Permission::ManageFraudRules->value);

    Livewire::actingAs($user)->test(CourierRecords::class)->assertViewHas('parcels', null)->call('syncNow')->assertForbidden();
});

// --- AI assistant: tone, notes, limits, WhatsApp ------------------------------------------

it('saves the assistant tone, notes and limits', function () {
    Livewire::actingAs(staff(Role::Admin))->test(Ai::class)
        ->set('tone', 'formal')->set('instructions', 'Suggest gift boxes for presents.')->set('dailyLimit', 5)->set('whatsappHandover', false)
        ->call('save')->assertHasNoErrors();

    expect(settings('ai.tone'))->toBe('formal')
        ->and(settings('ai.instructions'))->toBe('Suggest gift boxes for presents.')
        ->and(settings('ai.daily_limit_per_customer'))->toBe(5)
        ->and(settings('ai.whatsapp_handover'))->toBeFalse();

    Livewire::actingAs(staff(Role::Admin))->test(Ai::class)->set('tone', 'pirate')->set('instructions', str_repeat('x', 501))
        ->call('save')->assertHasErrors(['tone', 'instructions']);
});

it('adds the tone and the owner notes to the assistant instructions', function () {
    $prompt = PromptBuilder::system('Demo Shop', 'short', 'Suggest gift boxes for presents.');

    expect($prompt)->toContain('Recommend only products from that list')
        ->toContain('one short sentence')
        ->toContain('Suggest gift boxes for presents.');
    expect(PromptBuilder::system('Demo Shop'))->toContain('friendly')->not->toContain('Notes from the shop owner');
});

it('stops a customer after the daily question limit', function () {
    settings()->setMany('ai', ['provider' => 'mock', 'daily_limit_per_customer' => 1]);
    RateLimiter::clear('assistant-day:127.0.0.1');

    $c = Livewire::test(ShoppingAssistant::class);
    $c->set('question', 'honey for breakfast')->call('ask')->assertHasNoErrors('question');
    $c->set('question', 'something else')->call('ask')->assertHasErrors('question');
});
