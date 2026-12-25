<?php

// Home page builder (Settings → Storefront → Homepage sections): order, on/off, headings and
// counts chosen by the owner, checked on the server and safe against bad saved values.

use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Content\HomeLayout;
use App\Livewire\Admin\Settings\Storefront;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;

function homeProducts(int $n): void
{
    for ($i = 1; $i <= $n; $i++) {
        Product::query()->forceCreate(['type' => 'simple', 'name' => "Item {$i}", 'slug' => "item-{$i}", 'price' => 10000 + $i,
            'status' => 'active', 'published_at' => now()->subDays($i), 'sold_count' => 100 - $i]);
    }
}

// --- Order rules -------------------------------------------------------------------------

it('keeps every section exactly once, in the chosen order', function () {
    $default = array_keys(HomeLayout::SECTIONS);

    expect(HomeLayout::sanitizeOrder(null))->toBe($default)
        ->and(HomeLayout::sanitizeOrder('not a list'))->toBe($default)
        ->and(HomeLayout::sanitizeOrder(array_reverse($default)))->toBe(array_reverse($default));

    // Unknown keys, repeats and non-strings are dropped.
    $order = HomeLayout::sanitizeOrder(['reviews', 'hacker', 'reviews', 42, ['x'], 'hero']);
    expect($order)->toHaveCount(count($default))
        ->and(array_unique($order))->toHaveCount(count($default))
        ->and(array_slice($order, 0, 2))->toBe(['reviews', 'hero']);
});

it('puts a section missing from the saved list back next to its default neighbour', function () {
    // As if an update added "wide_banner" after the owner had saved an order without it.
    $saved = ['reviews', 'hero', 'categories', 'best_sellers', 'assistant', 'category_rows', 'all_products'];

    expect(HomeLayout::sanitizeOrder($saved))
        ->toBe(['reviews', 'hero', 'categories', 'window', 'best_sellers', 'assistant', 'category_rows', 'wide_banner', 'all_products']);

    // Missing the first default section: it goes to the top.
    expect(HomeLayout::sanitizeOrder(['categories', 'reviews'])[0])->toBe('hero');
});

it('cleans headings and counts', function () {
    expect(HomeLayout::sanitizeTitles(['categories' => '  <b>Shop by type</b> ', 'hero' => 'no title here', 'all_products' => '', 'reviews' => ['x']]))
        ->toBe(['categories' => 'Shop by type'])
        ->and(mb_strlen(HomeLayout::sanitizeTitles(['categories' => str_repeat('অ', 200)])['categories']))->toBe(HomeLayout::TITLE_MAX)
        ->and(HomeLayout::sanitizeCounts(['best_sellers' => 6, 'all_products' => 999]))->toBe(['best_sellers' => 6, 'all_products' => 20])
        ->and(HomeLayout::sanitizeCounts('junk'))->toBe(['best_sellers' => 4, 'all_products' => 20]);
});

// --- Admin -------------------------------------------------------------------------------

it('moves sections by drag or arrows and saves order, headings and counts', function () {
    $c = Livewire::actingAs(staff(Role::Admin))->test(Storefront::class)
        ->assertSet('order', array_keys(HomeLayout::SECTIONS));

    $c->call('moveSection', 0, 8) // hero to the bottom (drag)
        ->assertSet('order.8', 'hero')->assertSet('order.0', 'categories')
        ->call('moveSection', 8, 7) // and one up (arrow)
        ->assertSet('order.7', 'hero')
        ->set('titles.categories', 'Shop by type')->set('counts.best_sellers', 2)->set('sections.home_assistant', false)
        ->call('save')->assertHasNoErrors();

    expect(settings('storefront.home_order'))->toBe(['categories', 'window', 'best_sellers', 'assistant', 'category_rows', 'wide_banner', 'all_products', 'hero', 'reviews'])
        ->and(HomeLayout::title('categories'))->toBe('Shop by type')
        ->and(HomeLayout::count('best_sellers'))->toBe(2)
        ->and(HomeLayout::on('assistant'))->toBeFalse()
        ->and(HomeLayout::on('hero'))->toBeTrue();

    $c->call('resetOrder')->call('save');
    expect(settings('storefront.home_order'))->toBe(array_keys(HomeLayout::SECTIONS));
});

it('ignores moves that make no sense', function () {
    $default = array_keys(HomeLayout::SECTIONS);
    Livewire::actingAs(staff(Role::Admin))->test(Storefront::class)
        ->call('moveSection', -1, 2)->assertSet('order', $default)
        ->call('moveSection', 99, 0)->assertSet('order', $default)
        ->call('moveSection', 'x', 'y')->assertSet('order', $default)
        ->call('moveSection', 3, 3)->assertSet('order', $default)
        ->call('moveSection', 0, 500)->assertSet('order.8', 'hero'); // past the end = last place
});

it('rejects counts that are not on the list and saves nothing', function () {
    Livewire::actingAs(staff(Role::Admin))->test(Storefront::class)
        ->set('counts.all_products', 500)->set('titles.categories', str_repeat('x', 61))
        ->call('save')->assertHasErrors(['counts.all_products', 'titles.categories']);

    expect(settings('storefront.home_counts'))->toBeNull();
});

it('stores a clean order even when the browser sends a broken one', function () {
    Livewire::actingAs(staff(Role::Admin))->test(Storefront::class)
        ->set('order', ['evil', ...array_reverse(array_keys(HomeLayout::SECTIONS)), 'reviews'])
        ->call('save')->assertHasNoErrors();

    expect(settings('storefront.home_order'))->toBe(array_reverse(array_keys(HomeLayout::SECTIONS)));
});

it('lets only staff who manage content change the home page', function () {
    $this->actingAs(staff(Role::Sales))->get(route('admin.settings.storefront'))->assertForbidden();
    $this->actingAs(staff(Role::Moderator))->get(route('admin.settings.storefront'))->assertOk()
        ->assertSee('Drag to move Banner slider')->assertSee('Move Customer reviews up');
});

// --- Shop --------------------------------------------------------------------------------

it('shows the home sections in the saved order with the owner’s headings and counts', function () {
    homeProducts(12);
    Category::query()->create(['name' => 'Oils', 'slug' => 'oils']);

    // Default: categories, then best sellers, then all products.
    $html = $this->get('/')->assertOk()->getContent();
    expect(strpos($html, 'id="cat-heading"'))->toBeLessThan(strpos($html, 'id="top-heading"'))
        ->and(strpos($html, 'id="top-heading"'))->toBeLessThan(strpos($html, 'id="all-heading"'));

    settings()->setMany('storefront', [
        'home_order' => ['all_products', 'best_sellers', 'categories'],
        'home_titles' => ['all_products' => 'Everything we sell', 'categories' => 'Browse'],
        'home_counts' => ['best_sellers' => 2, 'all_products' => 10],
    ]);

    $res = $this->get('/')->assertOk()->assertSee('Everything we sell')->assertSee('Browse')->assertDontSee('Featured Categories')
        ->assertViewHas('topSelling', fn ($c) => $c->count() === 2)
        ->assertViewHas('more', fn ($c) => $c->count() === 10);
    $html = $res->getContent();
    expect(strpos($html, 'id="all-heading"'))->toBeLessThan(strpos($html, 'id="top-heading"'))
        ->and(strpos($html, 'id="top-heading"'))->toBeLessThan(strpos($html, 'id="cat-heading"'));
});

it('opens the home page whatever junk is saved in the layout settings', function () {
    homeProducts(3);
    foreach ([['oops'], 'string', 12, ['hero' => 'x'], null] as $junk) {
        settings()->setMany('storefront', ['home_order' => $junk, 'home_titles' => $junk, 'home_counts' => $junk]);
        $this->get('/')->assertOk()->assertSee('id="top-heading"', false);
    }
});

it('leaves out a section that fails and still opens the rest of the home page', function () {
    // A broken copy of the reviews section, found before the real one.
    $dir = storage_path('framework/testing/broken-views');
    File::ensureDirectoryExists($dir.'/storefront/home');
    File::put($dir.'/storefront/home/reviews.blade.php', '{{ $missingVariable->boom() }}');
    View::getFinder()->prependLocation($dir);
    app()->instance('env', 'production'); // outside tests, errors are logged instead of thrown

    try {
        expect(HomeLayout::render('reviews', []))->toBe('')
            ->and(HomeLayout::render('not-a-section', []))->toBe('');
    } finally {
        app()->instance('env', 'testing');
        File::deleteDirectory($dir);
    }
});

it('loads nothing for switched-off sections', function () {
    homeProducts(3);
    settings()->setMany('storefront', ['home_best_sellers' => false, 'home_all_products' => false, 'home_categories' => false]);

    $this->get('/')->assertOk()
        ->assertViewHas('topSelling', fn ($c) => $c->isEmpty())
        ->assertViewHas('more', fn ($c) => $c->isEmpty())
        ->assertViewHas('order', fn ($o) => ! in_array('best_sellers', $o, true) && ! in_array('categories', $o, true));
});
