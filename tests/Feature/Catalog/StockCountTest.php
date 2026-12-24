<?php

use App\Domain\Access\Role;
use App\Domain\Catalog\Actions\SaveProduct;
use App\Domain\Catalog\Exceptions\StockCountException;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\InventoryMovement;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\StockCount;
use App\Domain\Catalog\Services\InventoryService;
use App\Domain\Catalog\Services\StockCounting;
use App\Livewire\Admin\StockCounts\Index;
use App\Livewire\Admin\StockCounts\Show;
use Livewire\Livewire;

/* | Counting the shelves: the sheet, scanning, sales during a count, and correcting the stock. */

beforeEach(function () {
    $this->manager = staff(Role::Manager);
    $this->counting = app(StockCounting::class);
    $this->inventory = app(InventoryService::class);
    $make = function (string $name, string $sku, int $stock, array $more = []) {
        $product = Product::query()->create($more + ['type' => 'simple', 'name' => $name, 'slug' => str($name)->slug(), 'sku' => $sku, 'price' => 50000, 'cost_price' => 30000, 'track_stock' => true, 'status' => 'active']);
        $product->forceFill(['stock' => $stock])->save();

        return $product;
    };
    $this->honey = $make('Honey', 'HNY-1', 10);
    $this->ghee = $make('Ghee', 'GHEE-1', 4, ['status' => 'draft']);
    $this->ebook = $make('E-book', 'EBOOK', 0, ['track_stock' => false]);
    $this->shirt = app(SaveProduct::class)->handle(null, [
        'attributes' => ['type' => 'variable', 'name' => 'Shirt', 'slug' => 'shirt', 'sku' => 'SHIRT', 'status' => 'draft'],
        'options' => [['name' => 'Size', 'values' => ['M', 'L']]],
        'variants' => [['title' => 'M', 'values' => ['M'], 'sku' => 'SHIRT-M', 'price' => 80000, 'stock' => 3], ['title' => 'L', 'values' => ['L'], 'sku' => 'SHIRT-L', 'price' => 85000, 'stock' => 2]],
    ]);
    $this->large = $this->shirt->variants()->where('title', 'L')->firstOrFail();
    $this->line = fn (StockCount $count, string $sku) => $count->items()->where('sku', $sku)->firstOrFail();
    $this->record = fn (StockCount $count, string $sku, ?int $units) => $this->counting->record($count, ($this->line)($count, $sku)->id, $units, $this->manager);
});

it('lists every product and variation with its own stock, or those of a category and its sub-categories', function () {
    $count = $this->counting->start('all', null, 'Year end', $this->manager);
    expect($count->number)->toBe('SC-'.str_pad((string) $count->id, 5, '0', STR_PAD_LEFT))
        ->and($count->items()->orderBy('sku')->pluck('sku')->all())->toBe(['GHEE-1', 'HNY-1', 'SHIRT-L', 'SHIRT-M']);

    $food = Category::query()->create(['name' => 'Food', 'slug' => 'food', 'is_active' => true]);
    $sweet = Category::query()->create(['name' => 'Sweet', 'slug' => 'sweet', 'parent_id' => $food->id, 'is_active' => true]);
    $this->honey->categories()->attach($sweet);
    expect($this->counting->start('category', $food, null, $this->manager)->items()->pluck('sku')->all())->toBe(['HNY-1']);

    $empty = Category::query()->create(['name' => 'Empty', 'slug' => 'empty', 'is_active' => true]);
    expect(fn () => $this->counting->start('category', $empty, null, $this->manager))->toThrow(StockCountException::class, 'nothing to count')
        ->and(StockCount::query()->count())->toBe(2);
});

it('corrects the stock by the difference, so what is sold or comes in during the count stays right', function () {
    $count = $this->counting->start('all', null, null, $this->manager);
    ($this->record)($count, 'HNY-1', 8);      // system says 10: 2 missing
    ($this->record)($count, 'SHIRT-L', 5);    // system says 2: 3 too many
    ($this->record)($count, 'GHEE-1', 4);     // matches
    $this->inventory->adjust($this->honey, null, -3, 'order');
    $this->inventory->adjust($this->honey, null, 20, 'restock');

    expect($this->counting->apply($count, $this->manager))->toBe(2)
        ->and($this->honey->fresh()->stock)->toBe(25)          // 8 − 3 + 20
        ->and($this->large->fresh()->stock)->toBe(5)
        ->and($this->shirt->fresh()->stock)->toBe(8)           // M was not counted and stays 3
        ->and($this->ghee->fresh()->stock)->toBe(4)
        ->and($count->fresh()->status)->toBe('applied')
        ->and(($this->line)($count, 'HNY-1')->applied_change)->toBe(-2)
        ->and(InventoryMovement::query()->where('reason', 'correction')->where('reference_type', $count->getMorphClass())->where('note', 'Stock count '.$count->number)->count())->toBe(2);

    // Closed: nothing can happen twice.
    expect(fn () => $this->counting->apply($count, $this->manager))->toThrow(StockCountException::class, 'closed')
        ->and(fn () => ($this->record)($count, 'HNY-1', 1))->toThrow(StockCountException::class, 'closed')
        ->and($this->honey->fresh()->stock)->toBe(25);
});

it('asks to count again when the stock was corrected after counting, by hand or by another count', function () {
    $first = $this->counting->start('all', null, null, $this->manager);
    $second = $this->counting->start('scan', null, null, $this->manager);
    ($this->record)($first, 'HNY-1', 8);
    ($this->record)($first, 'SHIRT-L', 1);
    foreach (range(1, 8) as $i) {
        $this->counting->scan($second, 'hny-1', $this->manager);
    }
    $this->counting->apply($second, $this->manager);
    $this->inventory->set($this->shirt, $this->large, 1);
    expect($this->honey->fresh()->stock)->toBe(8);

    expect(fn () => $this->counting->apply($first, $this->manager))->toThrow(StockCountException::class, 'Honey, Shirt — L')
        ->and($this->honey->fresh()->stock)->toBe(8)
        ->and($first->fresh()->status)->toBe('open')
        ->and(($this->line)($first, 'HNY-1')->counted)->toBeNull();

    ($this->record)($first, 'HNY-1', 7);
    $this->counting->apply($first, $this->manager);
    expect($this->honey->fresh()->stock)->toBe(7)->and($this->large->fresh()->stock)->toBe(1);
});

it('adds one unit per scan and refuses what cannot be counted', function () {
    $count = $this->counting->start('scan', null, null, $this->manager);
    expect($count->items()->count())->toBe(0);
    $this->counting->scan($count, 'SHIRT-L', $this->manager);
    expect($this->counting->scan($count, ' SHIRT-L ', $this->manager)->counted)->toBe(2)
        ->and($count->items()->count())->toBe(1);

    expect(fn () => $this->counting->scan($count, 'SHIRT', $this->manager))->toThrow(StockCountException::class, 'variation')
        ->and(fn () => $this->counting->scan($count, 'EBOOK', $this->manager))->toThrow(StockCountException::class, 'No product')
        ->and(fn () => $this->counting->scan($count, 'NOPE', $this->manager))->toThrow(StockCountException::class, 'No product')
        ->and(fn () => $this->counting->scan($count, '', $this->manager))->toThrow(StockCountException::class);
});

it('sets the rest to 0 only when asked, and leaves removed variations alone', function () {
    $count = $this->counting->start('all', null, null, $this->manager);
    ($this->record)($count, 'HNY-1', 10);
    ($this->record)($count, 'SHIRT-L', 9);
    $this->large->delete();
    expect($this->counting->zeroRest($count, $this->manager))->toBe(2) // ghee and shirt M
        ->and($this->counting->apply($count, $this->manager))->toBe(2)
        ->and($this->ghee->fresh()->stock)->toBe(0)
        ->and($this->honey->fresh()->stock)->toBe(10)
        ->and($this->shirt->fresh()->stock)->toBe(0)
        ->and(($this->line)($count, 'SHIRT-L')->applied_change)->toBeNull();
});

it('counts and corrects from the admin pages', function () {
    Livewire::actingAs($this->manager)->test(Index::class)->call('startNew')
        ->set('scope', 'category')->call('start')->assertHasErrors('categoryId')
        ->set('scope', 'all')->call('start')->assertHasNoErrors()->assertRedirect();
    $count = StockCount::query()->firstOrFail();
    $honey = ($this->line)($count, 'HNY-1');

    $page = Livewire::actingAs($this->manager)->test(Show::class, ['stockCount' => $count])
        ->assertSee('0 of 4')
        ->call('record', $honey->id, '-3')->call('record', $honey->id, '2.5')->assertSee('0 of 4')
        ->call('record', $honey->id, '7')->assertSee('1 of 4')->assertSee('−3')->assertSee('৳900')->assertDontSee('without a cost price')
        ->call('record', ($this->line)($count, 'SHIRT-L')->id, '1')->assertSee('1 without a cost price left out')
        ->call('record', ($this->line)($count, 'SHIRT-L')->id, '')
        ->call('scan', 'GHEE-1')->assertSee('Ghee: 1 counted')
        ->call('scan', 'NOPE')->assertSee('No product with its own stock')
        ->call('record', ($this->line)($count, 'GHEE-1')->id, '')
        ->call('setTab', 'different')->assertSee('Honey')->assertDontSee('Ghee —')
        ->call('apply')->assertSee('Stock corrected');
    expect($this->honey->fresh()->stock)->toBe(7)->and($this->ghee->fresh()->stock)->toBe(4);
    $page->call('cancel')->assertSee('This count is closed');

    $other = $this->counting->start('all', null, null, $this->manager);
    $foreign = ($this->line)($other, 'HNY-1');
    ($this->record)($other, 'HNY-1', 1);
    Livewire::actingAs($this->manager)->test(Show::class, ['stockCount' => $other])->call('cancel')->assertSee('Cancelled');
    expect($this->honey->fresh()->stock)->toBe(7);

    // A line of another count is refused.
    $third = $this->counting->start('scan', null, null, $this->manager);
    expect(fn () => $this->counting->record($third, $foreign->id, 1, $this->manager))->toThrow(StockCountException::class, 'not on this count');
});

it('is only for staff who may adjust stock', function () {
    $count = $this->counting->start('all', null, null, $this->manager);
    foreach (['stock-counts', 'stock-counts/'.$count->id] as $path) {
        $this->actingAs(staff(Role::Moderator))->get(adminUrl($path))->assertForbidden();
        $this->actingAs($this->manager)->get(adminUrl($path))->assertOk();
    }
});
