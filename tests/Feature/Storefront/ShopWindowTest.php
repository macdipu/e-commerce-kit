<?php

// The shop window on the home page (App\Domain\Content\ShopWindow).

use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Product;
use App\Domain\Content\Models\Banner;
use App\Domain\Content\ShopWindow;
use App\Livewire\Admin\Settings\Storefront;
use Livewire\Livewire;

function windowProduct(string $name, int $price, array $extra = [], bool $photo = true): Product
{
    $product = Product::query()->forceCreate($extra + ['type' => 'simple', 'name' => $name, 'slug' => str($name)->slug(), 'price' => $price,
        'status' => 'active', 'published_at' => now()->subDay(), 'track_stock' => true, 'stock' => 5]);
    if ($photo) {
        $product->images()->create(['path' => 'products/x.webp', 'position' => 0]);
    }

    return $product;
}

function windowNames(string $tab): array
{
    return (ShopWindow::tabs()[$tab]['products'] ?? collect())->pluck('name')->all();
}

/** @return string a white picture with a blue box on it */
function pictureWithBox(int $left, int $top, int $right, int $bottom): string
{
    $image = imagecreatetruecolor(240, 240);
    imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
    imagefilledrectangle($image, $left, $top, $right, $bottom, imagecolorallocate($image, 20, 40, 200));
    ob_start();
    imagepng($image);

    return (string) ob_get_clean();
}

it('shows chosen products in the chosen order and leaves out what cannot be bought', function () {
    windowProduct('Cheap toy', 9000);
    $a = windowProduct('Abacus', 56000);
    $b = windowProduct('Blocks', 165000);
    $hidden = windowProduct('Hidden toy', 60000, ['status' => 'draft']);
    $soldOut = windowProduct('Sold out toy', 60000, ['stock' => 0]);
    settings()->setMany('storefront', ['window_products' => [$b->id, $hidden->id, $soldOut->id, $a->id]]);

    expect(windowNames('picks'))->toBe(['Blocks', 'Abacus']);
    $this->get('/')->assertOk()->assertSeeInOrder(['Our picks', 'Blocks', 'Abacus'])->assertSee('৳1,650');
});

it('fills itself in when nothing is chosen and needs a photo', function () {
    windowProduct('Drum', 70000);
    windowProduct('No photo', 70000, photo: false);

    expect(windowNames('picks'))->toBe(['Drum']);
});

it('puts only cheaper products in the price tab, chosen ones first', function () {
    foreach (range(1, 6) as $i) {
        windowProduct("Cheap {$i}", 10000 + $i);
    }
    $dear = windowProduct('Dear', 90000);
    $mine = windowProduct('My cheap one', 20000);
    settings()->setMany('storefront', ['window_products' => [$dear->id, $mine->id], 'window_under' => 50000]);

    expect(windowNames('under'))->toHaveCount(ShopWindow::SHOWN)->not->toContain('Dear')
        ->and(windowNames('under')[0])->toBe('My cheap one');
    $this->get('/')->assertSee('Under ৳500');

    settings()->setMany('storefront', ['window_under' => 0]);
    expect(ShopWindow::tabs())->not->toHaveKey('under');
});

it('falls back to the headline without the window when it is off or the shop is empty', function () {
    $this->get('/')->assertOk()->assertDontSee('shop-window-shelf', false);
    windowProduct('Drum', 70000);
    $this->get('/')->assertSee('shop-window-shelf', false);
    settings()->setMany('storefront', ['window_on' => false]);
    $this->get('/')->assertOk()->assertDontSee('shop-window-shelf', false);
});

it('shows the slider first and the headline once, in the window', function () {
    windowProduct('Drum', 70000);
    Banner::query()->forceCreate(['placement' => 'home_hero', 'title' => 'A slide', 'image_path' => 'banners/x.webp', 'link' => '/shop', 'is_active' => true]);

    settings()->setMany('storefront', ['hero_title' => 'Play and learn']);
    $page = $this->get('/')->assertOk()->assertSeeInOrder(['A slide', 'shop-door-title', 'Drum'], false);
    expect(substr_count(str($page->getContent())->after('</h1>')->toString(), 'Play and learn'))->toBe(1);

    // The owner moves it to the top.
    settings()->setMany('storefront', ['home_order' => ['window', 'hero']]);
    $this->get('/')->assertSeeInOrder(['shop-door-title', 'Drum', 'A slide'], false);

    // No banners: the hero shows the headline, the window only its shelf.
    Banner::query()->delete();
    $this->get('/')->assertSee('shop-window-shelf', false)->assertDontSee('shop-door-title', false);
});

it('finds where the product stands in its photo', function () {
    $frame = ShopWindow::measure(pictureWithBox(60, 120, 179, 179));

    expect($frame['ratio'])->toEqualWithDelta(2.0, 0.12)
        ->and($frame['width'])->toEqualWithDelta(200, 8)->and($frame['left'])->toEqualWithDelta(-50, 5)
        ->and($frame['height'])->toEqualWithDelta(400, 30)->and($frame['top'])->toEqualWithDelta(-200, 15)
        ->and(ShopWindow::measure(''))->toBeNull()
        ->and(ShopWindow::measure('not a picture'))->toBeNull()
        ->and(ShopWindow::measure(pictureWithBox(300, 300, 301, 301)))->toBeNull();
});

it('lets the owner choose the products and the price, checked on the server', function () {
    $drum = windowProduct('Drum', 70000);
    $draft = windowProduct('Draft toy', 70000, ['status' => 'draft']);

    Livewire::actingAs(staff(Role::SuperAdmin))->test(Storefront::class)
        ->assertSet('windowUnder', '500')
        ->set('windowSearch', 'dru')->assertSee('Drum')
        ->call('addWindowProduct', $drum->id)->call('addWindowProduct', $drum->id)->call('addWindowProduct', $draft->id)
        ->set('windowUnder', 'cheap')->call('save')->assertHasErrors('windowUnder')
        ->set('windowUnder', '৩০০')->call('save')->assertHasNoErrors();

    expect(ShopWindow::chosen())->toBe([$drum->id])->and(ShopWindow::under())->toBe(30000)
        ->and(ShopWindow::sanitizeProducts(['x', '7', 7, -1, ['a'], 9]))->toBe([7, 9]);
});
