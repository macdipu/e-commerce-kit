<?php

use App\Domain\Access\Role;
use App\Domain\Catalog\Actions\SaveProduct;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Services\InventoryService;
use App\Livewire\Admin\Products\Form;
use Livewire\Livewire;

/*
| Units sold while staff have the product page open stay sold when they save.
*/

beforeEach(function () {
    $this->admin = staff(Role::Admin);
    $this->honey = Product::query()->create(['type' => 'simple', 'name' => 'Honey', 'slug' => 'honey', 'price' => 50000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $this->honey->forceFill(['stock' => 10])->save();
    $this->sell = fn (Product $p, int $units, $variant = null) => app(InventoryService::class)->adjust($p->fresh(), $variant, -$units, 'order');
    $this->shirt = fn () => app(SaveProduct::class)->handle(null, [
        'attributes' => ['type' => 'variable', 'name' => 'Shirt', 'slug' => 'shirt', 'status' => 'active'],
        'options' => [['name' => 'Size', 'values' => ['M', 'L']]],
        'variants' => [
            ['title' => 'M', 'values' => ['M'], 'price' => 50000, 'stock' => 10],
            ['title' => 'L', 'values' => ['L'], 'price' => 50000, 'stock' => 5],
        ],
    ]);
});

it('keeps units sold while the page was open', function () {
    $page = Livewire::actingAs($this->admin)->test(Form::class, ['product' => $this->honey->fresh()]);
    ($this->sell)($this->honey, 3);

    $page->set('name', 'Forest Honey')->call('save')->assertHasNoErrors();

    expect($this->honey->fresh())->name->toBe('Forest Honey')->stock->toBe(7);
    $this->assertDatabaseMissing('inventory_movements', ['product_id' => $this->honey->id, 'reason' => 'manual']);
});

it('adds only the difference staff typed, and only once', function () {
    $page = Livewire::actingAs($this->admin)->test(Form::class, ['product' => $this->honey->fresh()]);
    ($this->sell)($this->honey, 3);

    $page->set('stock', '30')->call('save')->assertHasNoErrors()->call('save')->assertHasNoErrors();

    expect($this->honey->fresh()->stock)->toBe(27); // 10 − 3 sold + 20 added
});

it('explains when the stock can no longer be lowered that far', function () {
    $page = Livewire::actingAs($this->admin)->test(Form::class, ['product' => $this->honey->fresh()]);
    ($this->sell)($this->honey, 9);

    $page->set('name', 'Not saved')->set('stock', '2')->call('save')->assertHasErrors('general')->assertSee('1 left now');

    expect($this->honey->fresh())->name->toBe('Honey')->stock->toBe(1);
});

it('keeps sold units of variations and still sets the stock of a new one', function () {
    $shirt = ($this->shirt)();
    [$m, $l] = $shirt->variants()->orderBy('position')->get()->all();
    $page = Livewire::actingAs($this->admin)->test(Form::class, ['product' => $shirt]);
    ($this->sell)($shirt, 4, $m);

    $page->set('variants.1.stock', '8')
        ->set('options.0.values', 'M, L, XL')->call('generateVariants')->set('variants.2.stock', '6')
        ->call('save')->assertHasNoErrors();

    expect($m->fresh()->stock)->toBe(6)->and($l->fresh()->stock)->toBe(8)
        ->and($shirt->variants()->where('title', 'XL')->value('stock'))->toBe(6)
        ->and($shirt->fresh()->stock)->toBe(20);
});
