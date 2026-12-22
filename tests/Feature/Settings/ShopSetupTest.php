<?php

use App\Domain\Access\Permission as P;
use App\Domain\Access\Role;
use App\Domain\Catalog\Actions\SaveProduct;
use App\Domain\Catalog\Enums\DetailKind;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\ProductDetail;
use App\Domain\Catalog\Models\SizeChart;
use App\Domain\ShopTypes\Modules;
use App\Domain\ShopTypes\ShopTypes;
use App\Livewire\Admin\Settings\ShopSetup;
use Livewire\Livewire;

/* | Shop setup: the guide, the examples to copy from, and the switches for parts of the shop. */

beforeEach(function () {
    $this->admin = staff(Role::Admin);
    $this->types = app(ShopTypes::class);
    $this->counts = fn (): array => [Category::query()->count(), ProductDetail::query()->count(), SizeChart::query()->count()];
});

it('has complete and correct files', function (string $key) {
    $type = ShopTypes::definition($key);
    $categories = collect($type['categories'])->flatMap(fn ($c) => [$c['name'], ...($c['children'] ?? [])]);
    $charts = array_column($type['size_charts'], 'name');
    expect($categories->duplicates()->all())->toBe([])->and($type['name'])->not->toBe('')
        ->and(array_diff(array_keys($type['modules']), array_keys(Modules::LIST)))->toBe([]);
    foreach ($type['categories'] as $c) {
        expect(! isset($c['size_chart']) || in_array($c['size_chart'], $charts, true))->toBeTrue();
    }
    foreach ($type['details'] as $d) {
        $kind = DetailKind::from($d['kind']);
        expect(array_diff($d['categories'] ?? [], $categories->all()))->toBe([])
            ->and(count($d['choices'] ?? []) > 1)->toBe($kind === DetailKind::Choice)
            ->and($d['filter'] && ! $kind->canFilter())->toBeFalse();
    }
    foreach ($type['size_charts'] as $chart) {
        expect(collect($chart['rows'])->every(fn ($r) => count($r) === count($chart['columns'])))->toBeTrue();
    }

    $preview = $this->types->preview($key);
    expect($this->types->apply($key))->toBe(array_map('count', $preview));
    $counts = ($this->counts)();
    expect($this->types->apply($key))->toBe(['categories' => 0, 'details' => 0, 'size_charts' => 0])->and(($this->counts)())->toBe($counts);
})->with(ShopTypes::KEYS);

it('never changes what the owner already has', function () {
    $mine = Category::query()->create(['name' => 'baby toys', 'slug' => 'babies', 'is_active' => false, 'show_on_home' => false]);
    $age = ProductDetail::query()->create(['name' => 'AGE', 'slug' => 'umur', 'kind' => 'text', 'is_filter' => false]);
    $this->types->apply('toys');

    expect($mine->fresh()->only(['name', 'slug', 'is_active']))->toBe(['name' => 'baby toys', 'slug' => 'babies', 'is_active' => false])
        ->and($age->fresh()->kind)->toBe(DetailKind::Text)->and($age->choices()->count())->toBe(0)
        ->and(Category::query()->where('name', 'like', 'Baby Toys')->count())->toBe(1);
});

it('asks for details everywhere in a new shop, and only in its own categories in a mixed shop', function () {
    $this->types->apply('toys');
    $this->types->apply('electronics');
    expect(ProductDetail::query()->where('name', 'Age')->sole()->categories()->count())->toBe(0)
        ->and(ProductDetail::query()->where('name', 'RAM')->sole()->categories()->orderBy('name')->pluck('name')->all())->toBe(['Computers', 'Phones'])
        ->and(ProductDetail::query()->where('name', 'Warranty')->sole()->categories()->count())->toBe(6);
});

it('fits a shop that sells several kinds of things together', function () {
    $page = Livewire::actingAs($this->admin)->test(ShopSetup::class);
    $page->call('choose', 'toys')->call('pickAll')->call('apply')->assertHasNoErrors();
    $page->call('choose', 'clothing')->call('pickAll')->call('apply')->assertHasNoErrors();

    $shirts = Category::query()->where('name', 'Shirts')->sole();
    $toys = collect(ShopTypes::definition('toys')['categories'])->pluck('name');
    $age = ProductDetail::query()->where('name', 'Age')->sole()->categories()->pluck('name');
    expect($age->diff($toys)->all())->toBe([])->and($age)->not->toBeEmpty()->not->toContain($shirts->name);
});

it('lets a toy shop grow: kids clothing next year, something of its own after that', function () {
    $page = Livewire::actingAs($this->admin)->test(ShopSetup::class);
    $page->call('choose', 'toys')->call('pickAll')->call('apply');
    $kites = Category::query()->create(['name' => 'Kites', 'slug' => 'kites', 'is_active' => true]);
    Category::query()->where('name', 'Baby Toys')->sole()->update(['name' => 'For babies']);
    $snapshot = fn (array $ids) => [Category::query()->whereIn('id', $ids)->orderBy('id')->get()->map->getAttributes()->all(),
        ProductDetail::query()->where('name', 'Age')->with('categories:id')->get()->toArray()];
    $ids = Category::query()->pluck('id')->all();
    $year1 = $snapshot($ids);

    // Year 2: only the parts wanted, beside the toys.
    $page->call('choose', 'clothing')->set('picked.categories', ['Shirts'])->set('picked.details', ['Fabric'])->call('apply')->assertHasNoErrors();
    // Year 3: a kind of goods that no example knows.
    Category::query()->create(['name' => 'Aquarium fish', 'slug' => 'fish', 'is_active' => true]);

    expect($snapshot($ids))->toBe($year1)
        ->and(ProductDetail::query()->where('name', 'Fabric')->sole()->categories()->pluck('name')->all())->toBe(['Shirts']);
    $this->get('/category/fish')->assertOk()->assertSee('Aquarium fish');
    $this->get('/category/kites')->assertOk();

    // The owner groups the old main category under a new one: nothing gets lost on the shop.
    $toys = Category::query()->create(['name' => 'All our toys', 'slug' => 'all-toys', 'is_active' => true, 'show_on_home' => true]);
    $rattles = Category::query()->create(['name' => 'Rattles', 'slug' => 'rattles', 'is_active' => true, 'parent_id' => $kites->id]);
    $kites->update(['parent_id' => $toys->id]);
    app(SaveProduct::class)->handle(null, ['attributes' => ['type' => 'simple', 'name' => 'Bell rattle', 'slug' => 'bell', 'price' => 50000, 'status' => 'active', 'published_at' => now()->subDay()], 'category_ids' => [$rattles->id], 'stock' => 5]);
    $this->get('/category/all-toys')->assertOk()->assertSee('Bell rattle');
    $this->get('/category/all-toys?sub[]=kites')->assertOk()->assertSee('Bell rattle');
    $kites->update(['is_active' => false]);
    $this->get('/category/all-toys')->assertOk()->assertDontSee('Bell rattle');
});

it('switches size charts for a whole list, but never off when they are used', function () {
    expect(Modules::on('size-charts'))->toBeTrue(); // existing shops: nothing changes
    $this->types->apply('toys');
    expect(Modules::on('size-charts'))->toBeFalse();
    $this->types->apply('clothing');
    expect(Modules::on('size-charts'))->toBeTrue();
});

it('keeps size charts on in a shop that has one', function () {
    SizeChart::query()->create(['name' => 'Mine', 'columns' => ['Size'], 'rows' => [['M']]]);
    $this->types->apply('toys');
    expect(Modules::on('size-charts'))->toBeTrue();
});

it('shows a starter size chart to customers only after it is filled in', function () {
    $this->types->apply('clothing');
    $shirts = Category::query()->where('name', 'Shirts')->sole();
    app(SaveProduct::class)->handle(null, ['attributes' => ['type' => 'simple', 'name' => 'Shirt', 'slug' => 'shirt', 'price' => 50000, 'status' => 'active', 'published_at' => now()->subDay()], 'category_ids' => [$shirts->id], 'stock' => 5]);
    $this->get('/products/shirt')->assertOk()->assertDontSee('Chest (inch)');

    SizeChart::query()->where('name', 'Men’s clothes')->sole()->update(['rows' => [['M', '38', '28']]]);
    $this->get('/products/shirt')->assertOk()->assertSee('Chest (inch)');

    // Switched off: gone from the shop and the admin, not deleted.
    settings()->set('modules.size-charts', false);
    $this->get('/products/shirt')->assertOk()->assertDontSee('Chest (inch)');
    $this->actingAs($this->admin)->get(adminUrl('size-charts'))->assertNotFound();
    $this->actingAs($this->admin)->get(adminUrl('categories'))->assertOk()->assertDontSee('Size charts');
    expect(SizeChart::query()->count())->toBe(4);
});

it('copies only the ticked examples', function () {
    $this->actingAs($this->admin)->get(adminUrl('settings/shop-setup'))->assertOk()->assertSee('Make your own')->assertSee('Need an example?');
    $page = Livewire::actingAs($this->admin)->test(ShopSetup::class)
        ->call('choose', 'toys')->assertSee('Building Blocks')->assertSet('picked.categories', [])
        ->call('apply')->assertHasErrors('picked');
    expect(($this->counts)())->toBe([0, 0, 0]);

    $page->set('picked.categories', ['Puzzles', 'Board Games', 'Not in the list'])->set('picked.details', ['Age', 'Players'])
        ->call('apply')->assertHasNoErrors()->assertSet('chosen', null)->assertSet('modules.size-charts', true);
    expect(Category::query()->orderBy('name')->pluck('parent_id', 'name')->all())->toBe(['Board Games' => null, 'Puzzles' => null])
        ->and(ProductDetail::query()->pluck('name')->all())->toBe(['Age', 'Players'])
        ->and(ProductDetail::query()->where('name', 'Players')->sole()->categories()->pluck('name')->all())->toBe(['Board Games']);

    // Once its main category is there, a sub-category goes under it.
    $page->call('choose', 'toys')->set('picked.categories', ['Learning Toys'])->call('apply')
        ->call('choose', 'toys')->assertDontSee('Learning Toys')->set('picked.categories', ['Books & Drawing'])->call('apply');
    expect(Category::query()->where('name', 'Books & Drawing')->sole()->parent_id)->toBe(Category::query()->where('name', 'Learning Toys')->sole()->id);

    $page->call('choose', 'toys')->call('pickAll')->call('apply');
    expect(Category::query()->count())->toBe(9);
    $page->call('choose', 'toys')->assertSee('already has all of these');
    Livewire::actingAs($this->admin)->test(ShopSetup::class)->call('choose', '../../.env')->assertStatus(422);
});

it('switches size charts on when an example chart is copied, and off by the owner', function () {
    settings()->set('modules.size-charts', false);
    Livewire::actingAs($this->admin)->test(ShopSetup::class)->call('choose', 'clothing')
        ->set('picked.size_charts', ['Shoes'])->call('apply')->assertSet('modules.size-charts', true)
        ->set('modules.size-charts', false)->set('modules.made-up', true)->call('save')->assertRedirect();
    expect(Modules::on('size-charts'))->toBeFalse()->and(settings()->has('modules.made-up'))->toBeFalse()->and(SizeChart::query()->count())->toBe(1);
});

it('needs both permissions to copy examples', function () {
    $this->actingAs(staff())->get(adminUrl('settings/shop-setup'))->assertForbidden();
    $settingsOnly = staff();
    $settingsOnly->givePermissionTo(P::ManageSettings->value);
    Livewire::actingAs($settingsOnly)->test(ShopSetup::class)->assertDontSee('Need an example?')
        ->call('choose', 'toys')->call('apply')->assertForbidden();
    expect(Category::query()->count())->toBe(0);
});
