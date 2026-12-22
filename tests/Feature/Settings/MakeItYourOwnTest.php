<?php

use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Content\HomeBlocks;
use App\Domain\Content\HomeLayout;
use App\Domain\Content\Models\Page;
use App\Domain\Content\ShopLink;
use App\Domain\Content\ShopMenu;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderWords;
use App\Domain\Shipping\Models\District;
use App\Livewire\Admin\Orders\Index;
use App\Livewire\Admin\Orders\Show;
use App\Livewire\Admin\Settings\OrderGeneral;
use App\Livewire\Admin\Settings\Storefront;
use App\Livewire\Admin\Settings\TopMenu;
use Database\Seeders\LocationSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;

function ownProduct(string $name): Product
{
    $product = Product::query()->create(['type' => 'simple', 'name' => $name, 'slug' => Str::slug($name), 'price' => 60000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $product->forceFill(['stock' => 50])->save();

    return $product;
}

function ownOrder(): Order
{
    if (! District::query()->exists()) {
        test()->seed(LocationSeeder::class);
    }

    return app(PlaceOrder::class)->handle(new OrderRequest(
        checkoutToken: (string) Str::uuid(), items: [['product_id' => ownProduct('Toy '.Str::random(6))->id, 'variant_id' => null, 'quantity' => 1]],
        name: 'Test Customer', phone: '0171234'.random_int(1000, 9999), address: 'House 1, Road 2, Mirpur',
        districtId: District::query()->where('name', 'Dhaka')->value('id'), thanaId: null,
    ));
}

beforeEach(function () {
    $this->admin = staff(Role::Admin);
});

// --- Order labels and cancel reasons -------------------------------------------------------

it('saves own labels and cancel reasons, also text typed but not added', function () {
    expect(OrderWords::labels())->toBe([])->and(OrderWords::reasons())->toBe(OrderWords::DEFAULT_REASONS);

    Livewire::actingAs($this->admin)->test(OrderGeneral::class)
        ->set('newLabel', ' Gift  packed ')->call('add', 'labels')->assertSet('newLabel', '')
        ->set('newLabel', 'gift packed')->call('add', 'labels')
        ->set('newLabel', 'দর্জির কাছে')
        ->call('remove', 'reasons', 0)
        ->set('newReason', 'Too expensive')
        ->call('save')->assertHasNoErrors();

    expect(OrderWords::labels())->toBe(['Gift packed', 'দর্জির কাছে'])
        ->and(OrderWords::reasons())->toBe(['Out of stock', 'Fake order', 'Wrong address', 'Too expensive']);
});

it('puts labels on an order without touching its status, and filters by them', function () {
    settings()->set(OrderWords::LABELS, ['Gift packed', 'দর্জির কাছে']);
    $order = ownOrder();
    $other = ownOrder();

    Livewire::actingAs($this->admin)->test(Show::class, ['order' => $order])
        ->assertSee('Gift packed')
        ->call('toggleLabel', 'Gift packed')->call('toggleLabel', 'দর্জির কাছে')->call('toggleLabel', 'Gift packed')
        ->call('toggleLabel', 'Not a label')->assertStatus(422);
    expect($order->refresh()->labels)->toBe(['দর্জির কাছে'])->and($order->status)->toBe(OrderStatus::Pending);

    Livewire::actingAs($this->admin)->test(Index::class)->set('label', 'দর্জির কাছে')
        ->assertSee($order->order_number)->assertDontSee($other->order_number);

    // A deleted label stays on old orders and can still be taken off.
    settings()->set(OrderWords::LABELS, []);
    Livewire::actingAs($this->admin)->test(Show::class, ['order' => $order])->call('toggleLabel', 'দর্জির কাছে')->assertOk();
    expect($order->refresh()->labels)->toBeNull();
});

it('asks why when cancelling and keeps the reason in the history', function () {
    $order = ownOrder();

    $page = Livewire::actingAs($this->admin)->test(Show::class, ['order' => $order])
        ->call('askCancel')->assertSee('Cancel this order?')->assertSee('Out of stock');
    expect($order->refresh()->status)->toBe(OrderStatus::Pending);

    $page->set('cancelReason', 'Made up')->call('changeStatus', 'cancelled')->assertHasErrors('cancelReason');
    expect($order->refresh()->status)->toBe(OrderStatus::Pending);

    $page->set('cancelReason', 'Out of stock')->call('changeStatus', 'cancelled')->assertHasNoErrors();
    expect($order->refresh()->status)->toBe(OrderStatus::Cancelled)
        ->and($order->history()->reorder('id', 'desc')->first()->note)->toBe('Reason: Out of stock.');
});

it('does not need a reason to cancel', function () {
    $order = ownOrder();
    Livewire::actingAs($this->admin)->test(Show::class, ['order' => $order])->call('askCancel')->call('changeStatus', 'cancelled')->assertHasNoErrors();
    expect($order->refresh()->status)->toBe(OrderStatus::Cancelled);
});

// --- Top menu --------------------------------------------------------------------------------

it('keeps the automatic menu until the owner makes one', function () {
    Category::query()->create(['name' => 'Puzzles', 'slug' => strtolower('Puzzles'), 'is_active' => true]);
    expect(ShopMenu::isOwn())->toBeFalse();
    $this->get('/')->assertOk()->assertSeeInOrder(['id="category-bar"', 'Offer Zone', 'Puzzles'], false);
});

it('shows the own menu in the own order and with own texts', function () {
    $puzzles = Category::query()->create(['name' => 'Puzzles', 'slug' => strtolower('Puzzles'), 'is_active' => true]);
    $cars = Category::query()->create(['name' => 'Cars', 'slug' => strtolower('Cars'), 'is_active' => true]);
    $page = Page::query()->create(['title' => 'Our story', 'slug' => 'our-story', 'body' => 'x', 'is_published' => true]);

    Livewire::actingAs($this->admin)->test(TopMenu::class)
        ->call('start')->assertCount('items', 3)
        ->call('remove', 0)
        ->set('items.0.label', 'Brain games')
        ->set('kind', 'page')->set('ref', (string) $page->id)->call('add')
        ->set('kind', 'link')->set('ref', 'https://facebook.com/groups/x')->set('label', 'Our group')->call('add')
        ->call('move', 3, -1)
        ->call('save')->assertHasNoErrors();

    $bar = fn () => str($this->get('/')->assertOk()->getContent())->betweenFirst('id="category-bar"', '</nav>')->toString();
    $html = $bar();
    expect($html)->toContain('Brain games', 'https://facebook.com/groups/x', '/pages/our-story')->not->toContain('Offer Zone')
        ->and(strpos($html, 'Our group'))->toBeLessThan(strpos($html, 'Our story'));

    // Hidden or deleted things leave the menu by themselves.
    $page->update(['is_published' => false]);
    Category::query()->whereIn('id', [$cars->id, $puzzles->id])->get()->first(fn ($c) => $c->name === 'Cars')->delete();
    expect($bar())->not->toContain('Our story')->not->toContain('Brain games');

    Livewire::actingAs($this->admin)->test(TopMenu::class)->call('automatic');
    expect($bar())->toContain('Offer Zone');
});

it('never accepts a script link', function (string $bad) {
    expect(ShopLink::clean($bad))->toBeNull();
    Livewire::actingAs($this->admin)->test(TopMenu::class)->call('start')
        ->set('kind', 'link')->set('label', 'X')->set('ref', $bad)->call('add')->assertHasErrors('ref');
})->with(['javascript:alert(1)', '//evil.test', '/\\evil.test', 'data:text/html,x', 'https://', "java\nscript:alert(1)", 'shop']);

it('cleans menu links sent straight from the browser', function () {
    Livewire::actingAs($this->admin)->test(TopMenu::class)->set('own', true)
        ->set('items', [['kind' => 'link', 'ref' => 'javascript:alert(1)', 'label' => 'Bad'], ['kind' => 'evil'], 'x', ['kind' => 'shop']])
        ->call('save')->assertHasNoErrors();
    expect(settings(ShopMenu::KEY))->toBe([['kind' => 'shop', 'ref' => null, 'label' => null]]);
});

// --- Own home page sections ------------------------------------------------------------------

it('adds own sections to the home page, in any place, only after saving', function () {
    Storage::fake(config('hellosquare.media_disk'));
    $a = ownProduct('Wooden train');
    $b = ownProduct('Kite');

    $page = Livewire::actingAs($this->admin)->test(Storefront::class)
        ->call('newBlock')->set('blockTitle', 'Why shop with us')->set('blockBody', "Made by hand\n<script>x</script>")->set('blockButton', 'See all')->call('keepBlock')->assertHasErrors('blockUrl')
        ->set('blockUrl', '/shop')->call('keepBlock')->assertHasNoErrors()->assertSet('blockKey', null)
        ->call('newBlock')->set('blockKind', 'products')->set('blockTitle', 'Eid picks')->call('keepBlock')->assertHasErrors('blockSearch')
        ->set('blockSearch', 'train')->assertSee('Wooden train')->call('addBlockProduct', $b->id)->call('addBlockProduct', $a->id)->call('keepBlock')->assertHasNoErrors()
        ->call('newBlock')->set('blockKind', 'photo')->call('keepBlock')->assertHasErrors('blockPhoto')
        ->set('blockPhoto', UploadedFile::fake()->image('p.jpg', 800, 300))->set('blockTitle', 'Our workshop')->call('keepBlock')->assertHasNoErrors();
    expect(HomeBlocks::all())->toBe([]);

    $page->call('moveSection', count(HomeLayout::SECTIONS), 0)->call('save')->assertHasNoErrors();
    [$text, $products, $photo] = array_keys(HomeBlocks::all());
    expect(HomeLayout::order())->toBe([$text, ...array_keys(HomeLayout::SECTIONS), $products, $photo]);

    $html = $this->get('/')->assertOk()->assertSee('Why shop with us')->assertSee('Eid picks')->assertSee('Our workshop')
        ->assertDontSee('<script>x</script>', false)->getContent();
    $row = substr($html, strpos($html, 'id="'.$products.'"'));
    expect(strpos($row, 'Kite'))->toBeLessThan(strpos($row, 'Wooden train'));

    // Switched off, then removed: gone from the shop, and the photo file is deleted.
    $image = HomeBlocks::all()[$photo]['image'];
    Storage::disk(config('hellosquare.media_disk'))->assertExists($image);
    Livewire::actingAs($this->admin)->test(Storefront::class)->call('toggleBlock', $text)->call('removeBlock', $photo)->call('save')->assertHasNoErrors();
    $this->get('/')->assertOk()->assertDontSee('Why shop with us')->assertDontSee('Our workshop')->assertSee('Eid picks');
    Storage::disk(config('hellosquare.media_disk'))->assertMissing($image);
});

it('previews an own section without saving it', function () {
    Livewire::actingAs($this->admin)->test(Storefront::class)->call('newBlock')->set('blockTitle', 'Secret plan')->call('keepBlock')->call('preview')->assertReturned(true);
    $this->actingAs($this->admin)->get('/')->assertSee('Secret plan');
    expect(HomeBlocks::all())->toBe([]);
});

it('drops broken own sections instead of showing them', function () {
    expect(HomeBlocks::sanitize(['own_abcd1234' => ['kind' => 'photo', 'image' => '../../.env', 'url' => 'javascript:x'], 'evil' => ['kind' => 'text'], 'own_zzzz9999' => ['kind' => 'html']]))
        ->toHaveCount(1)->and(HomeBlocks::sanitize(['own_abcd1234' => ['kind' => 'photo', 'image' => '../../.env', 'url' => 'javascript:x']])['own_abcd1234'])->toMatchArray(['image' => null, 'url' => null]);
});

// --- Who may do it ---------------------------------------------------------------------------

it('keeps these pages to staff with the right permission', function () {
    $sales = staff(Role::Sales);
    $this->actingAs($sales)->get(adminUrl('settings/menu'))->assertForbidden();
    Livewire::actingAs($sales)->test(TopMenu::class)->assertForbidden();
    $this->actingAs($this->admin)->get(adminUrl('settings/menu'))->assertOk();
    $this->actingAs($this->admin)->get(adminUrl('settings/shop-setup'))->assertOk()->assertSee('You are not limited to these')->assertSee('Top menu');
});
