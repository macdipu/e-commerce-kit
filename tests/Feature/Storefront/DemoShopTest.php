<?php

use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductDetail;
use App\Domain\Catalog\Models\ProductImage;
use App\Domain\Content\Models\Banner;
use App\Domain\Landing\Models\LandingPage;
use App\Domain\Orders\Models\Order;
use App\Domain\Promotions\Models\Coupon;
use App\Domain\Promotions\Models\Promotion;
use App\Domain\Reviews\Models\Review;
use App\Domain\Shipping\Models\Shipment;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\Demo\DemoOrderSeeder;
use Database\Seeders\Demo\DemoShop;
use Illuminate\Support\Facades\Storage;

function demoShopCounts(): array
{
    return array_map(fn (string $model) => $model::query()->count(), array_combine(
        $models = [Product::class, ProductImage::class, Category::class, ProductDetail::class, Banner::class, LandingPage::class,
            Promotion::class, Coupon::class, Review::class, Order::class, Shipment::class], $models));
}

beforeEach(function () {
    Storage::fake(config('ecom.media_disk'));
    config(['ecom.mode' => 'demo']);
    $this->seed(DatabaseSeeder::class);
});

it('loads a complete demo shop, once', function () {
    $counts = demoShopCounts();
    expect(min($counts))->toBeGreaterThan(0)
        ->and($counts[Product::class])->toBe(count(DemoShop::products()))
        ->and($counts[Category::class])->toBe(count(DemoShop::categories()))
        ->and($counts[Order::class])->toBe(DemoOrderSeeder::ORDERS)
        ->and($counts[Review::class])->toBe(array_sum(array_map(count(...), DemoShop::reviews())))
        ->and($counts[Banner::class])->toBe(4)
        ->and(Order::query()->distinct()->count('status'))->toBeGreaterThanOrEqual(5)
        ->and(Product::query()->doesntHave('images')->count())->toBe(0)
        ->and(Category::query()->whereNull('image_path')->count())->toBe(0)
        ->and(settings()->get('business.site_name'))->toBe('Kiddoze')
        ->and(settings()->get('business.primary_color'))->toBe('#6d28d9');
    Storage::disk(config('ecom.media_disk'))->assertExists(ProductImage::query()->pluck('path')->unique()->all());

    $this->get('/')->assertOk()->assertSee('Kiddoze')->assertSee(Banner::query()->where('placement', 'home_middle')->value('title'));
    $this->get('/category/cars-vehicles')->assertOk()->assertSee('Dump Truck');
    $this->get('/products/tea-party-play-set')->assertOk()->assertSee('Sample review');
    foreach ([...Banner::query()->pluck('link'), ...LandingPage::query()->pluck('slug')->map(fn ($slug) => '/landing/'.$slug)] as $link) {
        $this->get($link)->assertOk();
    }

    // Again: nothing is added.
    $this->seed(DatabaseSeeder::class);
    expect(demoShopCounts())->toBe($counts);
});

it('shows every kind of product', function () {
    $products = Product::query()->with(['images', 'variants.optionValues.option', 'detailValues', 'categories'])->get()->keyBy('sku');
    expect($products->where('type.value', 'bundle'))->toHaveCount(4)
        ->and($products->whereNotNull('compare_at_price'))->not->toBeEmpty()
        ->and($products->where('type.value', 'simple')->where('stock', 0))->not->toBeEmpty()
        ->and($products->where('type.value', 'simple')->whereBetween('stock', [1, 5]))->not->toBeEmpty();

    foreach (DemoShop::products() as $row) {
        $product = $products[$row['sku']];
        expect($product->cost_price)->toBeLessThan($product->price)
            ->and($product->categories)->toHaveCount(count($row['categories']))
            ->and($product->detailValues->pluck('product_detail_id')->unique())->toHaveCount(count($row['details']))
            ->and($product->detailValues)->toHaveCount(collect($row['details'])->sum(fn ($answer) => is_array($answer) ? count($answer) : 1));
    }

    // Each colour has its own picture and circle; each size has its own price.
    $colours = $products['KDZ-N0403'];
    expect($colours->variants->pluck('image_id')->filter()->unique())->toHaveCount(3)
        ->and($colours->images)->toHaveCount(3)
        ->and($colours->variants->flatMap->optionValues->whereNull('colour'))->toBeEmpty()
        ->and($products['KDZ-N0463']->variants->pluck('price', 'title')->all())->toBe(['3x3' => 26000, '4x4' => 52000, '6x6' => 112000]);
});

it('has a landing page made of blocks and one from an own design', function () {
    $own = LandingPage::query()->where('slug', 'elephant-own-design')->firstOrFail();
    expect($own->usesOwnDesign())->toBeTrue()->and($own->design->emptySlots())->toBe([]);
    $this->get('/landing/elephant-own-design')->assertOk()->assertSee('shadowrootmode="open"', false)->assertSee('৳2,300')
        ->assertDontSee('বাগান')->assertSeeLivewire('storefront.landing-order');
    $this->get('/landing/big-building-blocks-offer')->assertOk()->assertSee('৳2,500');
});
