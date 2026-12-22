<?php

use App\Domain\Access\Role;
use App\Domain\Agents\AgentShop;
use App\Domain\Cart\CartService;
use App\Domain\Catalog\Actions\SaveProduct;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductDetail;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Orders\Models\OrderItem;
use App\Livewire\Admin\ProductDetails\Index;
use App\Livewire\Admin\Products\Form;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;

/*
| Product details (age, material, RAM…): defined by the owner, filled in per product, shown and filtered in the shop.
*/

beforeEach(function () {
    $this->admin = staff(Role::Admin);
    $this->toys = Category::query()->create(['name' => 'Toys', 'slug' => 'toys', 'is_active' => true]);
    $this->cars = Category::query()->create(['name' => 'Cars', 'slug' => 'cars', 'is_active' => true, 'parent_id' => $this->toys->id]);
    $this->phones = Category::query()->create(['name' => 'Phones', 'slug' => 'phones', 'is_active' => true]);
    $this->detail = function (string $name, string $kind, array $choices = [], array $extra = [], array $categories = []): ProductDetail {
        $d = ProductDetail::query()->create(['name' => $name, 'slug' => Str::slug($name), 'kind' => $kind] + $extra);
        foreach ($choices as $i => $label) {
            $d->choices()->create(['label' => $label, 'position' => $i]);
        }
        $d->categories()->sync($categories);

        return $d->load('choices');
    };
    $this->age = ($this->detail)('Age', 'choice', ['0–2 years', '3–5 years', '6–8 years'], [], [$this->toys->id]);
    $this->product = function (string $name, array $attributes = [], array $details = [], ?Category $in = null, array $input = [], int $stock = 5): Product {
        return app(SaveProduct::class)->handle(null, $input + [
            'attributes' => $attributes + ['type' => 'simple', 'name' => $name, 'slug' => Str::slug($name), 'price' => 50000, 'status' => 'active', 'published_at' => now()->subDay()],
            'category_ids' => [($in ?? $this->toys)->id], 'stock' => $stock, 'details' => $details,
        ]);
    };
    [$this->baby, $this->small, $this->big] = $this->age->choices->pluck('id')->all();
});

// ---- Admin ---------------------------------------------------------------

it('lets the owner make, change and delete a detail', function () {
    $page = Livewire::actingAs($this->admin)->test(Index::class)
        ->call('create')->set('name', 'Material')->set('choices.0.label', 'Wood')->set('choices.1.label', 'Plastic')
        ->set('categoryIds', [(string) $this->toys->id])->call('save')->assertHasNoErrors();
    $material = ProductDetail::query()->where('name', 'Material')->sole();
    [$wood, $plastic] = $material->choices->all();
    expect($material->slug)->toBe('material')->and($material->choices->pluck('label')->all())->toBe(['Wood', 'Plastic'])
        ->and($material->categories->pluck('id')->all())->toBe([$this->toys->id]);
    $car = ($this->product)('Car', details: [$material->id => [$wood->id]]);

    // Names swapped, one added: products keep their choice; the filter link keeps its name.
    $page->call('edit', $material->id)->set('name', 'Made of')->set('choices.0.label', 'Plastic')->set('choices.1.label', 'Wood')
        ->call('addChoice')->set('choices.2.label', 'Metal')->call('save')->assertHasNoErrors();
    expect($car->fresh()->detailRows())->toBe(['Made of' => 'Plastic'])->and($material->fresh()->slug)->toBe('material')
        ->and($material->choices()->pluck('id')->take(2)->all())->toBe([$wood->id, $plastic->id]);

    // The kind is fixed once products use it.
    $page->call('edit', $material->id)->set('kind', 'text')->call('save')->assertHasErrors('kind');

    $page->call('edit', $material->id)->call('delete');
    expect(ProductDetail::query()->whereKey($material->id)->exists())->toBeFalse()->and($car->fresh()->detailRows())->toBe([]);
});

it('checks what the owner types', function () {
    Livewire::actingAs($this->admin)->test(Index::class)
        ->call('create')->set('name', 'Age')->set('choices.0.label', 'Red')->set('choices.1.label', 'red')->call('save')
        ->assertHasErrors(['name', 'choices.0.label'])
        ->set('name', 'Colour')->set('choices', [['id' => null, 'label' => ' ']])->call('save')->assertHasErrors('choices');
});

it('keeps product details for staff who manage categories', function () {
    $this->actingAs(staff(Role::Support))->get(adminUrl('product-details'))->assertForbidden();
    $this->actingAs($this->admin)->get(adminUrl('product-details'))->assertOk()->assertSee('3–5 years');
});

it('asks only for the details of the chosen category and saves them', function () {
    $ram = ($this->detail)('RAM', 'number', extra: ['unit' => 'GB'], categories: [$this->phones->id]);
    $battery = ($this->detail)('Needs battery', 'yesno');
    $other = ($this->detail)('Fabric', 'choice', ['Cotton']);
    $car = ($this->product)('Car', in: $this->cars); // sub-category of Toys

    $page = Livewire::actingAs($this->admin)->test(Form::class, ['product' => $car])
        ->assertSee('Age')->assertSee('Needs battery')->assertDontSee('RAM (GB)')
        ->set('details.'.$this->age->id, [(string) $this->small, (string) $this->big])
        ->set('details.'.$battery->id, '1')
        ->set('details.'.$ram->id, '8') // not asked for here
        ->call('save')->assertHasNoErrors();
    expect($car->fresh()->detailRows())->toEqual(['Age' => '3–5 years, 6–8 years', 'Needs battery' => 'Yes']);

    // The form shows what was saved; a choice of another detail is refused.
    Livewire::test(Form::class, ['product' => $car->fresh()])
        ->assertSet('details.'.$this->age->id, [(string) $this->small, (string) $this->big])
        ->set('details.'.$this->age->id, [(string) $other->choices[0]->id])->call('save')->assertHasErrors('details.'.$this->age->id.'.0');

    // Moved to Phones: age is dropped, RAM is asked for.
    $page = Livewire::test(Form::class, ['product' => $car->fresh()])->set('categoryIds', [$this->phones->id])
        ->assertSee('RAM (GB)')->set('details.'.$ram->id, 'lots')->call('save')->assertHasErrors('details.'.$ram->id);
    $page->set('details.'.$ram->id, '8.50')->call('save')->assertHasNoErrors();
    expect($car->fresh()->detailRows())->toEqual(['RAM' => '8.5 GB', 'Needs battery' => 'Yes']);
});

// ---- Shop ----------------------------------------------------------------

it('finds toys by age, brand and stock on category, shop and search pages', function () {
    ($this->product)('Wooden train', ['brand' => 'Brio'], [$this->age->id => [$this->small, $this->big]]);
    ($this->product)('Racing train', ['brand' => 'Lego'], [$this->age->id => [$this->small]]);
    ($this->product)('Baby train', ['brand' => 'Brio'], [$this->age->id => [$this->baby]]);
    ($this->product)('Sold out train', ['brand' => 'Brio'], [$this->age->id => [$this->small]], stock: 0);

    foreach (['/category/toys?', '/shop?', '/search?q=train&'] as $path) {
        $this->get($path)->assertOk()->assertSee('3–5 years')->assertSee('Baby train')->assertSee('Sold out train');
        $this->get($path.http_build_query(['d' => ['age' => [$this->small]], 'brand' => ['Brio'], 'stock' => 1]))
            ->assertOk()->assertSee('Wooden train')
            ->assertDontSee('Racing train')->assertDontSee('Baby train')->assertDontSee('Sold out train')
            ->assertSee('Clear filters');
    }
    // Two ages = either of them.
    $this->get('/shop?'.http_build_query(['d' => ['age' => [$this->baby, $this->big]]]))->assertSee('Baby train')->assertSee('Wooden train')->assertDontSee('Racing train');
});

it('ignores made-up filters', function (string $query) {
    ($this->product)('Wooden train', details: [$this->age->id => [$this->small]]);
    ($this->product)('Baby train', details: [$this->age->id => [$this->baby]]);

    $this->get('/shop?'.$query)->assertOk()->assertSee('Wooden train')->assertSee('Baby train');
})->with([
    'd[age][]=999999', 'd[age][][]=1', 'd=x', 'd[nope][]=1', 'brand[]=%27%20OR%201=1', 'brand=x', 'o[]=Size|XXL', 'o[][]=1',
    'dmin=5', 'dmin[age]=5', 'dmin[ram][]=1', 'dmax[ram]=1e999', 'stock[]=1', 'min=x&max[]=1',
]);

it('filters numbers and yes / no', function () {
    $ram = ($this->detail)('RAM', 'number', extra: ['unit' => 'GB']);
    $nfc = ($this->detail)('NFC', 'yesno');
    ($this->product)('Phone A', details: [$ram->id => '4', $nfc->id => '0'], in: $this->phones);
    ($this->product)('Phone B', details: [$ram->id => '8', $nfc->id => '1'], in: $this->phones);
    ($this->product)('Phone C', details: [$ram->id => '16'], in: $this->phones);

    $this->get('/category/phones?dmin[ram]=6&dmax[ram]=8')->assertSee('Phone B')->assertDontSee('Phone A')->assertDontSee('Phone C');
    $this->get('/category/phones?d[nfc][]=1')->assertSee('Phone B')->assertDontSee('Phone A')->assertDontSee('Phone C');
    $this->get('/category/toys')->assertDontSee('dmin[ram]', false); // nothing to filter there
});

it('matches size and colour on the same variation', function () {
    $shirt = fn (string $name, array $variants) => ($this->product)($name, ['type' => 'variable'], input: [
        'options' => [['name' => 'Colour', 'values' => ['Red', 'Blue']], ['name' => 'Size', 'values' => ['M', 'L']]],
        'variants' => array_map(fn ($v) => ['title' => $v[0].' / '.$v[1], 'values' => [$v[0], $v[1]], 'price' => 50000, 'stock' => $v[2]], $variants),
    ]);
    $shirt('Match shirt', [['Red', 'M', 3], ['Blue', 'L', 3]]);
    $shirt('Mixed shirt', [['Red', 'L', 3], ['Blue', 'M', 3]]);
    $shirt('Gone shirt', [['Red', 'M', 0], ['Blue', 'L', 3]]);
    $query = ['o' => ['Colour|Red', 'Size|M']];

    $this->get('/shop?'.http_build_query($query))->assertSee('Match shirt')->assertSee('Gone shirt')->assertDontSee('Mixed shirt');
    $this->get('/shop?'.http_build_query($query + ['stock' => 1]))->assertSee('Match shirt')->assertDontSee('Gone shirt');
});

it('counts a bundle as in stock only when every part is', function () {
    $car = ($this->product)('Car', stock: 3);
    $box = fn (string $name, int $qty) => ($this->product)($name, ['type' => 'bundle', 'bundle_stock_mode' => 'components'], input: ['bundle_items' => [['product_id' => $car->id, 'quantity' => $qty]]]);
    $box('Small box', 3);
    $box('Large box', 4);

    $this->get('/shop?stock=1')->assertSee('Small box')->assertDontSee('Large box');
});

it('shows details on the product page, in the feed and to AI agents', function () {
    settings()->set('agents.enabled', true);
    $train = ($this->product)('Wooden train', ['brand' => 'Brio & Co'], [$this->age->id => [$this->small]]);
    $train->images()->create(['path' => 'products/x.webp', 'position' => 0]);

    $this->get('/products/wooden-train')->assertOk()->assertSee('data-product-details', false)->assertSee('3–5 years')->assertSee('Brio & Co');
    expect(app(AgentShop::class)->show('wooden-train')[1]['details'])->toBe(['Age' => '3–5 years']);
    $this->get('/feeds/products.xml')->assertSee('<g:brand>Brio &amp; Co</g:brand>', false)
        ->assertSee('<g:attribute_name>Age</g:attribute_name><g:attribute_value>3–5 years</g:attribute_value>', false);

    ($this->product)('Plain ball');
    $this->get('/products/plain-ball')->assertDontSee('data-product-details', false);
});

it('needs no more database queries for more details and products', function () {
    $count = function (string $path): int {
        $this->get($path);
        $n = 0;
        $on = true;
        DB::listen(function () use (&$n, &$on) {
            $on && $n++;
        });
        $this->get($path)->assertOk();
        $on = false;

        return $n;
    };
    foreach (range(1, 8) as $i) {
        $d = ($this->detail)("Detail $i", 'choice', ['A', 'B']);
        ($this->product)("Train $i", ['brand' => "Brand $i"], [$d->id => [$d->choices[$i % 2]->id], $this->age->id => [$this->small]]);
        ($this->product)("Train x$i", [], [$d->id => [$d->choices[($i + 1) % 2]->id], $this->age->id => [$this->big]]);
    }
    expect($count('/shop?d[age][]='.$this->small))->toBeLessThanOrEqual(18)
        ->and($count('/search?q=train'))->toBeLessThanOrEqual(25)
        ->and($count('/products/train-1'))->toBeLessThanOrEqual(34); // 2 of them record resource usage (1.3.0)
});

// ---- Cost at the moment of sale -------------------------------------------

it('keeps what an item cost when it was sold, and never shows it', function () {
    $car = ($this->product)('Car', ['cost_price' => 30000]);
    $box = ($this->product)('Box', ['type' => 'bundle', 'bundle_stock_mode' => 'components'], input: ['bundle_items' => [['product_id' => $car->id, 'quantity' => 2]]]);
    $unknown = ($this->product)('Ball');
    $cost = fn (Product $p) => PlaceOrder::itemAttributes(CartService::price($p->fresh(['bundleItems.component', 'bundleItems.componentVariant']), null, 1))['cost_price'];

    expect($cost($car))->toBe(30000)->and($cost($box))->toBe(60000)->and($cost($unknown))->toBeNull();

    $item = (new OrderItem)->forceFill(['name' => 'Car', 'cost_price' => 30000]);
    expect($item->toArray())->not->toHaveKey('cost_price');
});
