<?php

use App\Domain\Access\Role;
use App\Domain\Catalog\Actions\SaveProduct;
use App\Domain\Catalog\Import\ImportRunner;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductDetail;
use App\Livewire\Admin\ProductDetails\Index;
use App\Livewire\Admin\Products\Form;
use Illuminate\Support\Str;
use Livewire\Livewire;

/*
| Admin → Specifications, second round: one or several answers, pasted lists, dates, staff notes,
| required specifications and groups on the product page.
*/

beforeEach(function () {
    $this->admin = staff(Role::Admin);
    $this->food = Category::query()->create(['name' => 'Food', 'slug' => 'food', 'is_active' => true]);
    $this->product = function (string $name, array $details = []): Product {
        return app(SaveProduct::class)->handle(null, [
            'attributes' => ['type' => 'simple', 'name' => $name, 'slug' => Str::slug($name), 'price' => 50000, 'status' => 'active', 'published_at' => now()->subDay()],
            'category_ids' => [$this->food->id], 'stock' => 5, 'details' => $details,
        ]);
    };
});

it('adds a pasted list without empties or repeats', function () {
    Livewire::actingAs($this->admin)->test(Index::class)->call('create')
        ->set('name', 'Fabric')->set('choices.0.label', 'Cotton')
        ->set('paste', "Linen, cotton\n\n Silk ,Linen,")->call('addPasted')
        ->assertSet('choices', [['id' => null, 'label' => 'Cotton'], ['id' => null, 'label' => 'Linen'], ['id' => null, 'label' => 'Silk']])
        ->assertSet('paste', '')
        ->call('save')->assertHasNoErrors();

    expect(ProductDetail::query()->where('name', 'Fabric')->sole()->choices->pluck('label')->all())->toBe(['Cotton', 'Linen', 'Silk']);
});

it('keeps one answer on a one-answer list, on the form and on the server', function () {
    $fabric = ProductDetail::query()->create(['name' => 'Fabric', 'slug' => 'fabric', 'kind' => 'choice', 'multiple' => false]);
    [$cotton, $silk] = [$fabric->choices()->create(['label' => 'Cotton']), $fabric->choices()->create(['label' => 'Silk'])];

    // Directly (import, API): only the first is kept.
    $shirt = ($this->product)('Shirt', [$fabric->id => [$cotton->id, $silk->id]]);
    expect($shirt->fresh()->detailRows())->toBe(['Fabric' => 'Cotton']);

    // The form uses one value, and refuses a list or a choice of another specification.
    $page = Livewire::actingAs($this->admin)->test(Form::class, ['product' => $shirt->fresh()])
        ->assertSet('details.'.$fabric->id, (string) $cotton->id)->assertSeeHtml('type="radio"');
    $page->set('details.'.$fabric->id, [(string) $cotton->id, (string) $silk->id])->call('save')->assertHasErrors('details.'.$fabric->id);
    $page->set('details.'.$fabric->id, (string) $silk->id)->call('save')->assertHasNoErrors();
    expect($shirt->fresh()->detailRows())->toBe(['Fabric' => 'Silk']);
});

it('does not switch to one answer while products have several', function () {
    $skin = ProductDetail::query()->create(['name' => 'Skin type', 'slug' => 'skin-type', 'kind' => 'choice']);
    [$oily, $dry] = [$skin->choices()->create(['label' => 'Oily']), $skin->choices()->create(['label' => 'Dry'])];
    ($this->product)('Cream', [$skin->id => [$oily->id, $dry->id]]);

    Livewire::actingAs($this->admin)->test(Index::class)->call('edit', $skin->id)->assertSet('multiple', true)
        ->set('multiple', false)->call('save')->assertHasErrors('multiple');
    expect($skin->fresh()->multiple)->toBeTrue();
});

it('saves and shows dates, and never offers them as a filter', function () {
    Livewire::actingAs($this->admin)->test(Index::class)->call('create')
        ->set('name', 'Best before')->set('kind', 'date')->set('isFilter', true)->call('save')->assertHasNoErrors();
    $date = ProductDetail::query()->where('name', 'Best before')->sole();
    expect($date->is_filter)->toBeFalse();

    $honey = ($this->product)('Honey');
    $page = Livewire::actingAs($this->admin)->test(Form::class, ['product' => $honey])->assertSeeHtml('type="date"');
    $page->set('details.'.$date->id, '2027-02-30')->call('save')->assertHasErrors('details.'.$date->id);
    $page->set('details.'.$date->id, '2027-03-12')->call('save')->assertHasNoErrors();

    expect($honey->fresh()->detailRows())->toBe(['Best before' => '12 Mar 2027']);
    Livewire::test(Form::class, ['product' => $honey->fresh()])->assertSet('details.'.$date->id, '2027-03-12');
    $this->get('/products/honey')->assertSee('12 Mar 2027');
    $this->get('/category/food')->assertDontSee('d[best-before]', false);

    // Nonsense sent straight to the server is not saved.
    expect(($this->product)('Ghee', [$date->id => '12 March'])->fresh()->detailRows())->toBe([]);
});

it('reads dates and one-answer lists from a product file', function () {
    $this->actingAs(staff(Role::SuperAdmin));
    ProductDetail::query()->create(['name' => 'Best before', 'slug' => 'best-before', 'kind' => 'date']);
    $fabric = ProductDetail::query()->create(['name' => 'Fabric', 'slug' => 'fabric', 'kind' => 'choice', 'multiple' => false]);
    $fabric->choices()->createMany([['label' => 'Cotton'], ['label' => 'Silk']]);

    $mistakes = function (string $csv): array {
        $import = app(ImportRunner::class)->open($csv, 'list.csv', auth()->user());
        $planner = ImportRunner::planner(auth()->user(), 'draft')->prepare($import->items);

        return collect($import->items)->flatMap(fn ($i) => $planner->plan($i)['errors'])->all();
    };

    expect($mistakes("Name,Price,Best before,Fabric\nA,100,12/03/2027,Cotton\nB,100,2027-03-12,Silk\n"))->toBe([])
        ->and(implode(' ', $mistakes("Name,Price,Best before\nC,100,31/02/2027\n")))->toContain('write a date')
        ->and(implode(' ', $mistakes("Name,Price,Fabric\nD,100,Cotton; Silk\n")))->toContain('takes one answer');
});

it('asks for required specifications and shows the staff note', function () {
    $origin = ProductDetail::query()->create(['name' => 'Origin', 'slug' => 'origin', 'kind' => 'text', 'required' => true, 'hint' => 'As printed on the pack']);
    $honey = ($this->product)('Honey');

    $page = Livewire::actingAs($this->admin)->test(Form::class, ['product' => $honey])
        ->assertSee('Origin *')->assertSee('As printed on the pack')
        ->call('save')->assertHasErrors('details.'.$origin->id);
    $page->set('details.'.$origin->id, 'Sundarbans')->call('save')->assertHasNoErrors();
});

it('saves a staff note, required and group from the admin', function () {
    Livewire::actingAs($this->admin)->test(Index::class)->call('create')
        ->set('name', 'Screen size')->set('kind', 'number')->set('unit', 'inch')
        ->set('required', true)->set('hint', '  As on the box ')->set('group', ' Display ')
        ->call('save')->assertHasNoErrors();

    expect(ProductDetail::query()->where('name', 'Screen size')->sole()->only(['required', 'hint', 'group', 'multiple']))
        ->toBe(['required' => true, 'hint' => 'As on the box', 'group' => 'Display', 'multiple' => false]);
});

it('puts grouped specifications under their own heading on the product page', function () {
    $organic = ProductDetail::query()->create(['name' => 'Organic', 'slug' => 'organic', 'kind' => 'yesno', 'position' => 1]);
    $size = ProductDetail::query()->create(['name' => 'Screen size', 'slug' => 'screen-size', 'kind' => 'number', 'unit' => 'inch', 'group' => 'Display', 'position' => 2]);
    $phone = ($this->product)('Phone', [$organic->id => '0', $size->id => '6.5']);

    expect($phone->fresh()->detailGroups())->toBe(['' => ['Organic' => 'No'], 'Display' => ['Screen size' => '6.5 inch']])
        ->and($phone->fresh()->detailRows())->toBe(['Organic' => 'No', 'Screen size' => '6.5 inch']);
    $this->get('/products/phone')->assertSeeInOrder(['Organic', 'Display', 'Screen size']);
});
