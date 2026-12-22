<?php

use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductDetail;
use App\Domain\Catalog\Models\ProductImage;
use App\Domain\Catalog\Models\SizeChart;
use App\Domain\Content\Models\Banner;
use App\Domain\Landing\Models\LandingPage;
use App\Domain\Orders\Models\Order;
use App\Domain\Promotions\Models\Coupon;
use App\Domain\Promotions\Models\Promotion;
use App\Domain\Reviews\Models\Review;
use App\Domain\Shipping\Models\Shipment;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\Demo\DemoShop;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

const DEMO_SHOP_WORDS = [
    'food' => '/\b(honey|mustard|ghee|oil|rice|dates|spices?|turmeric|pickles?|nuts|kitchen|grocer\w*|dal|gur)\b|মধু|তেল|সরিষা|ঘানি|খেজুর|বাজার|বাগান|ভেজাল|দানা/iu',
    'toys' => '/\b(toys?|teddy|puzzle|ludo|kite|rattle|crayons?|blocks)\b|খেলনা|টেডি|ব্লক/iu',
    'clothing' => '/\b(sarees?|panjabi|kurti|t-shirts?|trousers|sneakers|frock|handbag)\b|শাড়ি|পাঞ্জাবি|পোশাক/iu',
];

/** Everything the seeders wrote that a customer or the owner reads. */
function demoShopTexts(): string
{
    $rows = collect([
        'products' => ['name', 'brand', 'short_description', 'description', 'unit_label'], 'categories' => ['name', 'description'],
        'product_variants' => ['title'], 'product_images' => ['alt'], 'tags' => ['name'], 'reviews' => ['body'],
        'banners' => ['title', 'subtitle', 'button_text', 'link'], 'promotions' => ['name'], 'coupons' => ['description'],
        'landing_pages' => ['title', 'slug', 'seo_title', 'seo_description'], 'landing_page_designs' => ['html'], 'order_items' => ['name'],
        'settings' => ['value'],
    ])->flatMap(fn (array $columns, string $table) => DB::table($table)->get($columns)->map(fn ($row) => implode("\n", (array) $row)));
    $sections = DB::table('landing_page_sections')->pluck('data')->map(fn ($json) => json_encode(json_decode($json), JSON_UNESCAPED_UNICODE));

    return $rows->concat($sections)->implode("\n");
}

function demoShopCounts(): array
{
    return array_map(fn (string $model) => $model::query()->count(), array_combine(
        $models = [Product::class, ProductImage::class, Category::class, ProductDetail::class, SizeChart::class, Banner::class, LandingPage::class,
            Promotion::class, Coupon::class, Review::class, Order::class, Shipment::class], $models));
}

beforeEach(function () {
    Storage::fake(config('hellosquare.media_disk'));
    config(['hellosquare.mode' => 'demo']);
});

it('loads a complete demo shop', function (string $shop, string $product, string $category) {
    config(['hellosquare.demo_shop' => $shop]);
    $this->seed(DatabaseSeeder::class);

    $counts = demoShopCounts();
    expect(min(array_diff_key($counts, [ProductDetail::class => 0, SizeChart::class => 0])))->toBeGreaterThan(0)
        ->and($counts[Product::class])->toBeGreaterThanOrEqual(10)
        ->and($counts[Order::class])->toBe(12)
        ->and(Product::query()->doesntHave('images')->count())->toBe(0)
        ->and(Category::query()->whereNull('image_path')->count())->toBe(0);
    Storage::disk(config('hellosquare.media_disk'))->assertExists(ProductImage::query()->pluck('path')->all());

    // Nothing from another shop.
    $texts = demoShopTexts();
    expect(preg_match(DEMO_SHOP_WORDS[$shop], $texts))->toBe(1);
    foreach (array_diff_key(DEMO_SHOP_WORDS, [$shop => '']) as $pattern) {
        preg_match_all($pattern, $texts, $found);
        expect(array_values(array_unique($found[0])))->toBe([]);
    }

    $this->get('/')->assertOk()->assertSee(Banner::query()->where('placement', 'home_middle')->orderBy('position')->value('title'));
    $this->get('/category/'.$category)->assertOk()->assertSee(Product::query()->where('slug', $product)->value('name'));
    $this->get('/products/'.$product)->assertOk()->assertSee('Sample review');
    foreach ([...Banner::query()->pluck('link'), ...LandingPage::query()->pluck('slug')->map(fn ($slug) => '/landing/'.$slug)] as $link) {
        $this->get($link)->assertOk();
    }

    // Again: nothing is added.
    $this->seed(DatabaseSeeder::class);
    expect(demoShopCounts())->toBe($counts);
})->with([
    'food' => ['food', 'cold-pressed-mustard-oil', 'oil-ghee'],
    'toys' => ['toys', 'little-racer-toy-car', 'cars-vehicles'],
    'clothing' => ['clothing', 'everyday-cotton-t-shirt', 't-shirts'],
]);

it('shows every kind of product in the toys and clothing shops', function (string $shop, int $colourProducts) {
    config(['hellosquare.demo_shop' => $shop]);
    $this->seed(DatabaseSeeder::class);

    $data = DemoShop::current()->products();
    $products = Product::query()->with(['images', 'variants.optionValues.option', 'detailValues', 'categories'])->get();
    expect($products)->toHaveCount(count($data))
        ->and($products->where('type.value', 'bundle'))->not->toBeEmpty()
        ->and($products->whereNotNull('compare_at_price'))->not->toBeEmpty()
        ->and($products->where('type.value', 'simple')->where('stock', 0))->not->toBeEmpty()
        ->and($products->where('type.value', 'simple')->whereBetween('stock', [1, 5]))->not->toBeEmpty();

    foreach ($data as $row) {
        $product = $products->firstWhere('sku', $row['sku']);
        expect($product->cost_price)->toBeLessThan($product->price)
            ->and($product->categories)->toHaveCount(count($row['categories']))
            ->and($product->detailValues->pluck('product_detail_id')->unique())->toHaveCount(count($row['details']))
            ->and($product->detailValues)->toHaveCount(collect($row['details'])->sum(fn ($answer) => is_array($answer) ? count($answer) : 1));
    }

    // Each colour has its own photo and circle, and all sizes of a colour share it.
    $withColours = $products->filter(fn (Product $p) => $p->variants->contains('image_id', '!=', null));
    expect($withColours->count())->toBeGreaterThanOrEqual($colourProducts);
    foreach ($withColours as $product) {
        $photos = $product->variants->groupBy(fn ($v) => $v->optionValues->firstWhere('option.name', 'Colour')->value)->map(fn ($v) => $v->pluck('image_id')->unique()->values());
        expect($photos->every(fn ($ids) => $ids->count() === 1 && $ids[0] !== null))->toBeTrue()
            ->and($photos->flatten()->unique())->toHaveCount($product->images->count())
            ->and($product->variants->flatMap->optionValues->where('option.name', 'Colour')->whereNull('colour'))->toBeEmpty();
    }
})->with([['toys', 1], ['clothing', 3]]);

it('fills in the clothing size charts with sample sizes and says so', function () {
    config(['hellosquare.demo_shop' => 'clothing']);
    $this->seed(DatabaseSeeder::class);

    $charts = SizeChart::query()->get();
    expect($charts)->toHaveCount(4);
    foreach ($charts as $chart) {
        expect($chart->note)->toContain('Sample sizes')
            ->and(collect($chart->rows)->every(fn ($row) => count($row) === count($chart->columns) && ! in_array('', $row, true)))->toBeTrue();
    }
    $this->get('/products/everyday-cotton-t-shirt')->assertOk()->assertSee('Sample sizes');
});

it('falls back to the food shop for an unknown name', function () {
    config(['hellosquare.demo_shop' => 'spaceships']);
    expect(DemoShop::current())->toBeNull();
    config(['hellosquare.demo_shop' => ' Toys ']);
    expect(DemoShop::current()?->type())->toBe('toys');
});
