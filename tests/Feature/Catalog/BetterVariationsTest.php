<?php

use App\Domain\Access\Role;
use App\Domain\Cart\CartService;
use App\Domain\Catalog\Actions\SaveProduct;
use App\Domain\Catalog\ColourNames;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\InventoryMovement;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\SizeChart;
use App\Domain\Catalog\Services\InventoryService;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Reports\DashboardStats;
use App\Domain\Shipping\ParcelWeight;
use App\Livewire\Admin\Categories\Index as Categories;
use App\Livewire\Admin\Products\Form;
use App\Livewire\Admin\Products\StockHistory;
use App\Livewire\Admin\SizeCharts\Index as SizeCharts;
use App\Livewire\Storefront\ProductPurchase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/* | Variations: photo, colour circle, cost, weight and stock alert each; size charts; stock history. */

beforeEach(function () {
    Storage::fake(config('hellosquare.media_disk'));
    $this->admin = staff(Role::Admin);
    $this->clothes = Category::query()->create(['name' => 'Clothes', 'slug' => 'clothes', 'is_active' => true]);
    $this->shirts = Category::query()->create(['name' => 'Shirts', 'slug' => 'shirts', 'is_active' => true, 'parent_id' => $this->clothes->id]);
    $row = fn (string $colour, string $size, int $stock = 10) => ['title' => "$colour / $size", 'values' => [$colour, $size], 'price' => 50000, 'stock' => $stock];
    $this->shirt = app(SaveProduct::class)->handle(null, [
        'attributes' => ['type' => 'variable', 'name' => 'Shirt', 'slug' => 'shirt', 'status' => 'active', 'published_at' => now()->subDay(), 'low_stock_threshold' => 5, 'weight_grams' => 200],
        'category_ids' => [$this->shirts->id],
        'options' => [['name' => 'Colour', 'values' => ['Red', 'Sunrise'], 'colours' => ['Sunrise' => '#ff8800']], ['name' => 'Size', 'values' => ['M', 'L']]],
        'variants' => [$row('Red', 'M'), $row('Red', 'L'), $row('Sunrise', 'M')], // no Sunrise / L
    ]);
    $photo = fn (string $name, int $i) => $this->shirt->images()->create(['path' => "p/$name.webp", 'sizes' => ['thumb' => "p/$name-thumb.webp", 'large' => "p/$name.webp"], 'position' => $i]);
    $this->cover = $photo('cover', 0);
    $this->red = $photo('red', 1);
    $this->sunrise = $photo('sunrise', 2);
    $this->variant = fn (string $title) => $this->shirt->variants()->where('title', $title)->sole();
    $this->form = fn () => Livewire::actingAs($this->admin)->test(Form::class, ['product' => $this->shirt->fresh()]);
});

it('saves photo, cost, weight and alert for each variation and keeps them on the next save', function () {
    ($this->form)()
        ->call('setPhotoFor', 0, 'Red', (string) $this->red->id)
        ->set('variants.2.photo', (string) $this->sunrise->id)
        ->set('variants.0.costPrice', '৳ 300')->set('variants.0.weight', '250')->set('variants.0.lowStock', '3')
        ->call('save')->assertHasNoErrors();
    ($this->form)()->assertSet('variants.0.costPrice', '300')->call('save')->assertHasNoErrors();

    $m = ($this->variant)('Red / M');
    expect([$m->image_id, $m->cost_price, $m->weight_grams, $m->low_stock_threshold])->toBe([$this->red->id, 30000, 250, 3])
        ->and(($this->variant)('Red / L')->image_id)->toBe($this->red->id)
        ->and(($this->variant)('Red / L')->cost_price)->toBeNull()
        ->and(($this->variant)('Sunrise / M')->image_id)->toBe($this->sunrise->id)
        ->and($this->shirt->options()->first()->values()->pluck('colour', 'value')->all())->toBe(['Red' => null, 'Sunrise' => '#ff8800']);
});

it('refuses photos of another product, bad colours and unknown charts', function () {
    $other = app(SaveProduct::class)->handle(null, ['attributes' => ['type' => 'simple', 'name' => 'Cap', 'slug' => 'cap', 'price' => 100, 'status' => 'active'], 'stock' => 1]);
    $foreign = $other->images()->create(['path' => 'p/x.webp', 'sizes' => ['large' => 'p/x.webp'], 'position' => 0]);

    ($this->form)()->set('variants.0.photo', (string) $foreign->id)->call('save')->assertHasErrors('variants.0.photo');
    ($this->form)()->set('options.0.colours', ['Red' => 'red;background:url(x)'])->call('save')->assertHasErrors('options.0.colours.Red');
    ($this->form)()->set('sizeChartId', '999')->call('save')->assertHasErrors('sizeChartId');
    ($this->form)()->call('setColour', 0, 'Red', 'javascript')->assertSet('options.0.colours', ['Sunrise' => '#ff8800'])
        ->call('setColour', 0, 'Red', '#AA0000')->assertSet('options.0.colours.Red', '#aa0000');
});

it('links a photo added in the same save, also after another new photo is removed', function () {
    ($this->form)()
        ->set('uploads', [UploadedFile::fake()->image('a.jpg', 300, 300), UploadedFile::fake()->image('b.jpg', 300, 300)])
        ->call('setPhotoFor', 0, 'Red', 'n1')->set('variants.2.photo', 'n0')
        ->call('removeUpload', 0)->assertSet('variants.0.photo', 'n0')->assertSet('variants.2.photo', '')
        ->call('save')->assertHasNoErrors();

    $new = $this->shirt->images()->reorder()->latest('id')->first();
    expect($new->id)->toBeGreaterThan($this->sunrise->id)
        ->and(($this->variant)('Red / M')->image_id)->toBe($new->id)
        ->and(($this->variant)('Sunrise / M')->image_id)->toBeNull();
});

it('goes back to the cover when the photo of a variation is removed', function () {
    ($this->variant)('Red / M')->update(['image_id' => $this->red->id]);
    ($this->form)()->call('removeImage', 1)->assertSet('variants.0.photo', '')->call('save')->assertHasNoErrors();
    expect(($this->variant)('Red / M')->image_id)->toBeNull();
});

it('skips an unfinished option when setting one photo for a colour', function () {
    ($this->form)()->set('options', [['name' => '', 'values' => ''], ['name' => 'Colour', 'values' => 'Red, Sunrise'], ['name' => 'Size', 'values' => 'M, L']])
        ->call('setPhotoFor', 1, 'Red', (string) $this->red->id)
        ->assertSet('variants.0.photo', (string) $this->red->id)->assertSet('variants.2.photo', '');
});

it('knows colour names in English and Bangla', function () {
    expect(ColourNames::swatch('Color', 'Navy Blue', null))->toBe('#1e2a5a')
        ->and(ColourNames::swatch('Color', 'Deep blue', null))->toBe('#2563eb')
        ->and(ColourNames::swatch('রং', 'লাল', null))->toBe('#e02424')
        ->and(ColourNames::swatch('Colour', 'Red & Blue', null))->toBeNull()
        ->and(ColourNames::swatch('Flavour', 'Orange', null))->toBeNull()
        ->and(ColourNames::swatch('Flavour', 'Orange', '#FFAA00'))->toBe('#ffaa00')
        ->and(ColourNames::swatch('Colour', 'Red', 'url(x)'))->toBe('#e02424');
});

it('shows colour circles and moves the gallery to the chosen colour', function () {
    $this->shirt->variants()->where('title', 'like', 'Red%')->update(['image_id' => $this->red->id]);
    ($this->variant)('Sunrise / M')->update(['image_id' => $this->sunrise->id]);
    $colour = $this->shirt->options()->where('name', 'Colour')->sole()->id;
    $size = $this->shirt->options()->where('name', 'Size')->sole()->id;

    Livewire::test(ProductPurchase::class, ['productId' => $this->shirt->id])
        ->assertSeeHtml('background:#e02424')->assertSeeHtml('background:#ff8800')
        ->call('select', $size, 'L')->assertDispatched('hs-variation-photo', id: $this->red->id)
        // Sunrise / L is not sold: its colour is shown anyway.
        ->call('select', $colour, 'Sunrise')->assertDispatched('hs-variation-photo', id: $this->sunrise->id);
    // A colour without its own photo goes back to the cover, not the last colour's photo.
    ($this->variant)('Sunrise / M')->update(['image_id' => null]);
    Livewire::test(ProductPurchase::class, ['productId' => $this->shirt->id])
        ->call('select', $colour, 'Sunrise')->assertDispatched('hs-variation-photo', id: 0);
    ($this->variant)('Sunrise / M')->update(['image_id' => $this->sunrise->id]);

    $this->get('/products/shirt?variant='.($this->variant)('Sunrise / M')->id)->assertOk()->assertSee('active: 2,', false);
    $this->get('/products/shirt')->assertOk()->assertSee('active: 0,', false);
    $this->get('/category/shirts')->assertOk()->assertSee('background:#ff8800', false);
});

it('shows the photo of the chosen variation in the cart', function () {
    ($this->variant)('Red / M')->update(['image_id' => $this->red->id]);
    $cart = app(CartService::class);
    $cart->add($this->shirt, ($this->variant)('Red / M'), 1);
    $cart->add($this->shirt, ($this->variant)('Sunrise / M'), 1);
    expect($cart->lines()->map(fn ($l) => $l->photo()?->id)->all())->toBe([$this->red->id, $this->cover->id]);
    $this->get('/cart')->assertOk()->assertSee('p/red-thumb.webp', false);
});

it('warns when one variation is low although the product has plenty', function () {
    $low = fn () => Product::query()->lowStock()->count();
    expect($low())->toBe(0);
    ($this->variant)('Red / M')->update(['low_stock_threshold' => 10]);
    expect($low())->toBe(1)->and(app(DashboardStats::class)->stock()['low'])->toBe(1)
        ->and($this->shirt->fresh('variants')->lowVariations()->pluck('title')->all())->toBe(['Red / M']);
    $this->actingAs($this->admin)->get(adminUrl('products?tab=low'))->assertOk()->assertSee('1 low');
});

it('uses the weight of the variation inside a bundle', function () {
    ($this->variant)('Red / M')->update(['weight_grams' => 900]);
    $weigh = fn (?int $variantId) => (new ReflectionMethod(ParcelWeight::class, 'components'))->invoke(null, (new OrderItem)->forceFill([
        'bundle_components' => [['product_id' => $this->shirt->id, 'variant_id' => $variantId, 'name' => 'Shirt', 'quantity' => 2]],
    ]));
    expect($weigh(($this->variant)('Red / M')->id))->toBe(1800)->and($weigh(($this->variant)('Red / L')->id))->toBe(400)->and($weigh(null))->toBe(400);
});

// ---- Size charts ---------------------------------------------------------

it('lets the owner make a size chart and shows it on the products of the category', function () {
    Livewire::actingAs($this->admin)->test(SizeCharts::class)->call('create')
        ->set('name', 'Men')->set('rows.0.1', '36')->set('rows.0.2', '<b>27</b>')
        ->call('removeRow', 3)->call('addColumn')->set('columns.3', 'Sleeve')->call('removeColumn', 1)
        ->set('note', 'Measured flat')->call('save')->assertHasNoErrors();
    $chart = SizeChart::query()->sole();
    expect($chart->columns)->toBe(['Size', 'Length (inch)', 'Sleeve'])->and($chart->rows)->toBe([['S', '<b>27</b>', ''], ['M', '', ''], ['L', '', '']]);

    $this->get('/products/shirt')->assertOk()->assertDontSee('Measured flat');
    // On the main category: its sub-category gets it too.
    Livewire::actingAs($this->admin)->test(Categories::class)->call('edit', $this->clothes->id)->set('sizeChartId', (string) $chart->id)->call('save')->assertHasNoErrors();
    $this->get('/products/shirt')->assertOk()->assertSee('Measured flat')->assertSee('&lt;b&gt;27', false)->assertDontSee('<b>27', false);

    // The sub-category's own chart is closer, the product's own chart wins.
    $sub = SizeChart::query()->create(['name' => 'Sub', 'columns' => ['Size'], 'rows' => [['M']]]);
    $own = SizeChart::query()->create(['name' => 'Own', 'columns' => ['Size'], 'rows' => [['M']]]);
    $this->shirts->update(['size_chart_id' => $sub->id]);
    expect(SizeChart::forProduct($this->shirt->fresh())->id)->toBe($sub->id);
    ($this->form)()->set('sizeChartId', (string) $own->id)->call('save')->assertHasNoErrors();
    expect(SizeChart::forProduct($this->shirt->fresh())->id)->toBe($own->id);

    Livewire::actingAs($this->admin)->test(SizeCharts::class)->call('edit', $own->id)->call('delete');
    expect($this->shirt->fresh()->size_chart_id)->toBeNull();
});

it('checks the size chart form', function () {
    Livewire::actingAs($this->admin)->test(SizeCharts::class)->call('create')->set('name', '')->set('columns.1', '')->call('save')->assertHasErrors(['name', 'columns.1'])
        ->set('name', 'A')->set('columns.1', 'Chest')->set('rows', [['', '', '']])->call('save')->assertHasErrors('rows')
        ->set('rows', [['nested' => ['x']]])->call('save')->assertHasErrors();
    expect(SizeChart::query()->count())->toBe(0);
});

// ---- Stock history -------------------------------------------------------

it('lists stock changes and keeps those of a removed variation', function () {
    app(InventoryService::class)->adjust($this->shirt, ($this->variant)('Red / M'), -4, 'damaged', null, 'Torn');
    $this->actingAs($this->admin);
    ($this->form)()->call('removeVariant', 0)->call('save')->assertHasNoErrors();

    $moves = InventoryMovement::query()->where('variant_title', 'Red / M')->orderBy('id')->get();
    expect($moves->pluck('change')->all())->toBe([10, -4, -6])->and($moves->last()->balance_after)->toBe(0)
        ->and($moves->pluck('product_variant_id')->unique()->all())->toBe([null])
        ->and($this->shirt->fresh()->stock)->toBe(20);

    Livewire::test(StockHistory::class)->assertSee('Variation removed')->assertSee('Torn')
        ->set('reason', 'damaged')->assertSee('Torn')->assertDontSee('Variation removed')
        ->set('reason', '')->set('search', 'no such')->assertSee('No stock changes match')
        ->set('search', 'Sunrise')->assertDontSee('Torn')->assertSee('Sunrise / M')
        ->set('search', '')->set('from', now()->addDay()->toDateString())->assertSee('No stock changes match')
        ->set('from', 'rubbish')->assertSee('Torn')
        ->set('product', '999999')->assertDontSee('Torn');
});

it('opens the new pages only for staff with the permission', function () {
    $this->actingAs($this->admin)->get(adminUrl('stock-history'))->assertOk();
    $this->actingAs($this->admin)->get(adminUrl('size-charts'))->assertOk();
    $nobody = staff();
    $this->actingAs($nobody)->get(adminUrl('stock-history'))->assertForbidden();
    $this->actingAs($nobody)->get(adminUrl('size-charts'))->assertForbidden();
});
