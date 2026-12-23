<?php

use App\Domain\Access\Role;
use App\Domain\Branches\Branches;
use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\StockTransfers;
use App\Domain\Catalog\Models\InventoryMovement;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Services\InventoryService;
use App\Domain\Expiry\ExpiryDates;
use App\Domain\Expiry\Models\StockBatch;
use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Purchasing\Purchasing;
use App\Domain\Reports\Attention;
use App\Livewire\Admin\Expiry\Index;
use App\Livewire\Admin\Purchases\Show;
use Livewire\Livewire;

/* | Expiry dates: what is left of each batch follows the stock. */

beforeEach(function () {
    settings()->set('modules.expiry', true);
    $this->owner = staff(Role::SuperAdmin);
    $this->actingAs($this->owner);
    $this->milk = Product::query()->create(['type' => 'simple', 'name' => 'Milk', 'slug' => 'milk', 'price' => 10000, 'track_stock' => true, 'status' => 'active', 'published_at' => now()->subDay()]);
    $this->stock = fn (int $change, string $reason = 'restock') => app(InventoryService::class)->adjust($this->milk, null, $change, $reason);
    $this->date = fn (int $units, int $days, ?Branch $at = null) => app(ExpiryDates::class)->add($this->milk, null, $units, today()->addDays($days), null, $this->owner, $at);
    $this->left = fn (?Branch $at = null): array => ExpiryDates::list($at ?? Branches::main())->mapWithKeys(fn (StockBatch $b) => [(int) today()->diffInDays($b->expires_on) => $b->units])->all();
});

it('sells undated goods first, then those that expire first', function () {
    ($this->stock)(35);
    ($this->date)(20, 60);
    ($this->date)(10, 5);
    expect(($this->left)())->toBe([5 => 10, 60 => 20]);
    ($this->stock)(-9, 'order'); // 5 without a date, then 4 of the first
    expect(($this->left)())->toBe([5 => 6, 60 => 20]);
    ($this->stock)(2, 'cancel');
    expect(($this->left)())->toBe([5 => 8, 60 => 20]);
    ($this->stock)(-20, 'order');
    expect(($this->left)())->toBe([60 => 8]);
});

it('does not count new goods as an old batch', function () {
    ($this->stock)(20);
    ($this->date)(20, 60);
    ($this->stock)(-12, 'order');
    ($this->stock)(30);
    expect(($this->left)())->toBe([60 => 8]);
    ($this->date)(30, 10);
    expect(($this->left)())->toBe([10 => 30, 60 => 8])
        ->and(fn () => ($this->date)(1, 3))->toThrow(InvalidArgumentException::class, 'All units in stock have a date');
});

it('takes the date from a purchase that comes in', function () {
    $supplier = Supplier::query()->create(['name' => 'Farm']);
    $purchase = app(Purchasing::class)->save(null, $supplier, [['product_id' => $this->milk->id, 'variant_id' => null, 'quantity' => 12, 'unit_cost' => 5000]], now(), null, null, $this->owner);
    $item = $purchase->items()->sole()->id;
    Livewire::test(Show::class, ['purchase' => $purchase])->call('startReceive')->assertSee('Expires on')
        ->set("dates.$item", ['on' => 'soon', 'batch' => ''])->call('receive')->assertHasErrors("dates.$item.on")
        ->set("dates.$item", ['on' => today()->addDays(9)->toDateString(), 'batch' => 'L-77'])->call('receive')->assertHasNoErrors();
    expect(($this->left)())->toBe([9 => 12])->and(StockBatch::query()->sole()->batch_number)->toBe('L-77')->and($this->milk->fresh()->stock)->toBe(12);
});

it('throws goods away as a loss and keeps the other batches', function () {
    ($this->stock)(10);
    $old = ($this->date)(4, 1);
    ($this->date)(6, 90);
    $this->travel(3)->days();
    Livewire::test(Index::class)->assertSee('Expired')->call('startThrow', $old->id)->assertSet('throwUnits', '4')
        ->set('throwUnits', '5')->call('throwAway')->assertHasErrors('throwUnits')
        ->set('throwUnits', '4')->call('throwAway')->assertHasNoErrors()->assertSee('Nothing expires in this time.');
    expect($this->milk->fresh()->stock)->toBe(6)->and(($this->left)())->toBe([87 => 6])
        ->and(InventoryMovement::query()->latest('id')->first()->only(['reason', 'change', 'reference_type']))->toBe(['reason' => 'damaged', 'change' => -4, 'reference_type' => null]);
});

it('takes the dates along to another branch', function () {
    settings()->set('modules.branches', true);
    $shop = (new Branch)->forceFill(['name' => 'Uttara', 'is_active' => true]);
    $shop->save();
    ($this->stock)(10);
    ($this->date)(4, 5);
    ($this->date)(6, 50);
    app(StockTransfers::class)->move(Branches::main(), $shop, [['product_id' => $this->milk->id, 'variant_id' => null, 'quantity' => 7]], null, $this->owner);
    expect(($this->left)())->toBe([50 => 3])->and(($this->left)($shop))->toBe([5 => 4, 50 => 3]);
    $this->owner->forceFill(['branch_id' => $shop->id])->save();
    $this->actingAs($this->owner->fresh());
    expect(fn () => app(ExpiryDates::class)->throwAway(StockBatch::query()->whereNull('branch_id')->where('units', '>', 0)->first(), 1, auth()->user()))->toThrow(InvalidArgumentException::class);
});

it('gives a date by hand, tells the bell, and is gone when switched off', function () {
    ($this->stock)(5);
    Livewire::test(Index::class)->call('choose', $this->milk->id)->set('units', '6')->set('expiresOn', today()->addDays(3)->toDateString())->call('save')->assertHasErrors('units')
        ->set('units', '5')->call('save')->assertHasNoErrors()->assertSee('In 3 days');
    expect(Attention::for($this->owner)->counts()['expiry'])->toBe(1);
    $this->get(route('admin.expiry'))->assertOk();
    settings()->set('modules.expiry', false);
    $this->get(route('admin.expiry'))->assertNotFound();
    expect(Attention::for($this->owner)->canSee('expiry'))->toBeFalse();
});
