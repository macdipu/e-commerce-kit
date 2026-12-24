<?php

use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Livewire\Storefront\ProductPurchase;
use Livewire\Livewire;

function product(array $attributes = [], int $stock = 10): Product
{
    $product = Product::query()->create(array_merge([
        'type' => 'simple', 'name' => 'Mustard Oil', 'slug' => 'mustard-oil', 'price' => 85000,
        'status' => 'active', 'published_at' => now()->subDay(),
    ], $attributes));
    $product->forceFill(['stock' => $stock])->save();

    return $product;
}

it('renders the home page with products', function () {
    product(['is_featured' => true]);

    $this->get('/')->assertOk()->assertSee('Mustard Oil')->assertSee('৳850');
});

it('shows a visible product with structured data', function () {
    product();

    $this->get('/products/mustard-oil')
        ->assertOk()
        ->assertSee('Mustard Oil')
        ->assertSee('"@type":"Product"', false)
        ->assertSee('"priceCurrency":"BDT"', false);
});

it('hides draft, archived, future and deleted products', function (array $attributes) {
    $product = product($attributes);
    if (($attributes['_delete'] ?? false) === true) {
        $product->delete();
    }

    $this->get('/products/mustard-oil')->assertNotFound();
})->with([
    'draft' => [['status' => 'draft']],
    'archived' => [['status' => 'archived']],
    'scheduled' => [['published_at' => now()->addDay()]],
]);

it('hides trashed products', function () {
    product()->delete();

    $this->get('/products/mustard-oil')->assertNotFound();
});

it('lists category products and respects sorting', function () {
    $category = Category::query()->create(['name' => 'Oils', 'slug' => 'oils']);
    product(['name' => 'Cheap Oil', 'slug' => 'cheap', 'price' => 10000])->categories()->attach($category);
    product(['name' => 'Fancy Oil', 'slug' => 'fancy', 'price' => 90000])->categories()->attach($category);
    product(['name' => 'Rice', 'slug' => 'rice']);

    $this->get('/category/oils?sort=price_asc')
        ->assertOk()
        ->assertSeeInOrder(['Cheap Oil', 'Fancy Oil'])
        ->assertDontSee('Rice');
});

it('returns 404 for hidden categories', function () {
    Category::query()->create(['name' => 'Hidden', 'slug' => 'hidden', 'is_active' => false]);

    $this->get('/category/hidden')->assertNotFound();
});

it('searches products with fulltext and short terms', function () {
    product(['name' => 'Sundarbans Honey', 'slug' => 'honey']);
    product(['name' => 'Red Lentils', 'slug' => 'dal']);

    $this->get('/search?q=honey')->assertOk()->assertSee('Sundarbans Honey')->assertDontSee('Red Lentils');
    $this->get('/search?q=Re')->assertOk()->assertSee('Red Lentils');
    $this->get('/search?q='.urlencode('"><script>'))->assertOk()->assertDontSee('<script>', false);
});

it('shows the storefront in Bangla by default', function () {
    app()->setLocale('bn');
    product();

    $this->get('/products/mustard-oil')->assertSee('এখনই কিনুন');
});

it('blocks buying more than available stock', function () {
    $product = product([], 2);

    Livewire::test(ProductPurchase::class, ['productId' => $product->id])
        ->set('quantity', 5)
        ->call('addToCart')
        ->assertSet('message', __('Only :count left in stock.', ['count' => 2]));
});

it('does not allow buying hidden products through the component', function () {
    $product = product(['status' => 'draft']);

    Livewire::test(ProductPurchase::class, ['productId' => $product->id])->assertNotFound();
});

it('shows a Product Video tab and video box only when the product has a YouTube link', function () {
    product();
    $this->get('/products/mustard-oil')->assertOk()->assertDontSee('Product Video')->assertDontSee('youtube-nocookie.com', false);

    Product::query()->where('slug', 'mustard-oil')->update(['video_url' => 'https://www.youtube.com/watch?v=aqz-KE-bpKQ']);
    $this->get('/products/mustard-oil')->assertOk()->assertSee('Product Video')
        ->assertSee('youtube-nocookie.com/embed/aqz-KE-bpKQ', false)->assertSee('i.ytimg.com/vi/aqz-KE-bpKQ', false);
});
