<?php

use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Content\Models\Banner;
use App\Domain\Landing\Models\LandingPage;
use Database\Seeders\Demo\DemoBannerSeeder;
use Database\Seeders\Demo\DemoCatalogSeeder;
use Database\Seeders\Demo\DemoMarketingSeeder;
use Illuminate\Support\Facades\Storage;

it('seeds demo products with real photos and home banners', function () {
    Storage::fake(config('hellosquare.media_disk'));
    config(['hellosquare.mode' => 'demo']);

    $this->seed(DemoCatalogSeeder::class);
    $this->seed(DemoMarketingSeeder::class);
    $this->seed(DemoBannerSeeder::class);

    // Every product and category has a picture (real photos are shared between pack sizes).
    expect(Product::query()->doesntHave('images')->count())->toBe(0)
        ->and(Category::query()->whereNull('image_path')->count())->toBe(0);

    expect(Banner::query()->where('placement', 'home_hero')->count())->toBe(2)
        ->and(Banner::query()->where('placement', 'home_side')->count())->toBe(1)
        ->and(Banner::query()->where('placement', 'home_middle')->count())->toBe(3);

    $this->get('/')->assertOk()->assertSee('ঘরে বসেই বাজার');

    // A landing page built from blocks, and one drawn from an "own AI" design with its photo places filled.
    $own = LandingPage::query()->where('slug', 'sundarban-honey-own-design')->firstOrFail();
    expect($own->usesOwnDesign())->toBeTrue()->and($own->design->emptySlots())->toBe([]);
    $this->get('/landing/sundarban-honey-own-design')->assertOk()->assertSee('shadowrootmode="open"', false)->assertSee('৳600')->assertSeeLivewire('storefront.landing-order');
    $this->get('/landing/mustard-oil-5-ltr-offer')->assertOk();

    // Running it again never duplicates banners.
    $this->seed(DemoBannerSeeder::class);
    expect(Banner::query()->count())->toBe(6);
});

it('credits every demo photo', function () {
    $credits = file_get_contents(base_path('database/seeders/Demo/photos/CREDITS.md'));
    foreach (glob(base_path('database/seeders/Demo/photos/*/*.jpg')) as $photo) {
        expect($credits)->toContain(basename(dirname($photo)).'/'.basename($photo));
    }
});
