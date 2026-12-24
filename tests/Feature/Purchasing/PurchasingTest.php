<?php

use App\Domain\Access\Role;
use App\Domain\Catalog\Actions\SaveProduct;
use App\Domain\Catalog\Models\InventoryMovement;
use App\Domain\Catalog\Models\Product;
use App\Domain\Purchasing\Models\Purchase;
use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Purchasing\Purchasing;
use App\Domain\Purchasing\PurchasingException;
use App\Livewire\Admin\Purchases\Form;
use App\Livewire\Admin\Purchases\Show;
use App\Livewire\Admin\Suppliers\Index as Suppliers;
use App\Livewire\Admin\Suppliers\Show as SupplierPage;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

/* | Buying stock: suppliers, purchases received in parts, average cost, what the shop owes. */

beforeEach(function () {
    $this->manager = staff(Role::Manager);
    $this->supplier = Supplier::query()->create(['name' => 'Rahim Traders', 'phone' => '01711000000']);
    $this->honey = Product::query()->create(['type' => 'simple', 'name' => 'Honey', 'slug' => 'honey', 'sku' => 'HNY-1', 'price' => 50000, 'cost_price' => 30000, 'track_stock' => true, 'status' => 'active']);
    $this->honey->forceFill(['stock' => 10])->save();
    $this->shirt = app(SaveProduct::class)->handle(null, [
        'attributes' => ['type' => 'variable', 'name' => 'Shirt', 'slug' => 'shirt', 'status' => 'draft'],
        'options' => [['name' => 'Size', 'values' => ['M', 'L']]],
        'variants' => [['title' => 'M', 'values' => ['M'], 'sku' => 'SHIRT-M', 'price' => 80000, 'stock' => 0], ['title' => 'L', 'values' => ['L'], 'sku' => 'SHIRT-L', 'price' => 85000, 'stock' => 2]],
    ]);
    $this->large = $this->shirt->variants()->where('title', 'L')->firstOrFail();
    $this->order = fn (array $lines) => app(Purchasing::class)->save(null, $this->supplier, $lines, CarbonImmutable::today(), null, 'Invoice 4521', $this->manager);
});

it('receives a purchase in parts: stock goes up, cost becomes the average, the shop owes what came in', function () {
    $purchase = ($this->order)([
        ['product_id' => $this->honey->id, 'variant_id' => null, 'quantity' => 10, 'unit_cost' => 40000],
        ['product_id' => $this->shirt->id, 'variant_id' => $this->large->id, 'quantity' => 6, 'unit_cost' => 50000],
    ]);
    expect($purchase->number)->toBe('PO-'.str_pad((string) $purchase->id, 5, '0', STR_PAD_LEFT))
        ->and($purchase->total)->toBe(10 * 40000 + 6 * 50000)
        ->and($this->honey->fresh()->stock)->toBe(10); // ordering alone changes nothing

    [$honeyLine, $shirtLine] = $purchase->items->all();
    $after = app(Purchasing::class)->receive($purchase, [$honeyLine->id => 10, $shirtLine->id => 2], 'Challan 778', $this->manager);
    expect($after->status)->toBe('partly_received')
        ->and($after->received_value)->toBe(10 * 40000 + 2 * 50000)
        ->and($this->honey->fresh()->stock)->toBe(20)
        // (10 × ৳300 + 10 × ৳400) / 20 = ৳350
        ->and($this->honey->fresh()->cost_price)->toBe(35000)
        ->and($this->large->fresh()->stock)->toBe(4)
        ->and($this->large->fresh()->cost_price)->toBe(50000) // had no cost before
        ->and($this->shirt->fresh()->stock)->toBe(4)
        ->and(InventoryMovement::query()->where('reason', 'restock')->where('reference_type', $purchase->getMorphClass())->count())->toBe(2)
        ->and($this->supplier->owed())->toBe(500000);

    expect(fn () => app(Purchasing::class)->receive($after, [$shirtLine->id => 5], null, $this->manager))
        ->toThrow(PurchasingException::class, 'only 4 still to come');

    $closed = app(Purchasing::class)->close($after, $this->manager);
    expect($closed->status)->toBe('closed')
        ->and(fn () => app(Purchasing::class)->receive($closed, [$shirtLine->id => 1], null, $this->manager))->toThrow(PurchasingException::class);

    app(Purchasing::class)->pay($this->supplier, 300000, 'bkash', CarbonImmutable::today(), $purchase, 'TX1', null, $this->manager);
    expect($this->supplier->fresh()->owed())->toBe(200000);
});

it('does not add goods of a deleted variation to the product or its other variations', function () {
    $purchase = ($this->order)([['product_id' => $this->shirt->id, 'variant_id' => $this->large->id, 'quantity' => 6, 'unit_cost' => 50000]]);
    app(SaveProduct::class)->handle($this->shirt->fresh(), [
        'attributes' => ['type' => 'variable', 'name' => 'Shirt', 'slug' => 'shirt', 'status' => 'draft'],
        'options' => [['name' => 'Size', 'values' => ['M']]],
        'variants' => [['id' => $this->shirt->variants()->where('title', 'M')->value('id'), 'title' => 'M', 'values' => ['M'], 'sku' => 'SHIRT-M', 'price' => 80000, 'stock' => 3]],
    ]);
    $line = $purchase->items()->sole();
    expect($line->product_variant_id)->toBeNull();

    $after = app(Purchasing::class)->receive($purchase, [$line->id => 2], null, $this->manager);
    expect([$after->status, $after->received_value])->toBe(['partly_received', 100000]) // the shop still owes for them
        ->and([$this->shirt->fresh()->stock, $this->shirt->fresh()->cost_price])->toBe([3, null]);

    // The same when the product no longer has variations at all.
    app(SaveProduct::class)->handle($this->shirt->fresh(), ['attributes' => ['type' => 'simple', 'name' => 'Shirt', 'slug' => 'shirt', 'status' => 'draft', 'price' => 80000], 'stock' => 7]);
    app(Purchasing::class)->receive($after, [$line->id => 4], null, $this->manager);
    expect([$this->shirt->fresh()->stock, $this->shirt->fresh()->cost_price])->toBe([7, null]);
});

it('cancels a purchase when nothing came in, and refuses bad lines', function () {
    $purchase = ($this->order)([['product_id' => $this->honey->id, 'variant_id' => null, 'quantity' => 3, 'unit_cost' => 1000]]);
    expect(app(Purchasing::class)->close($purchase, $this->manager)->status)->toBe('cancelled');

    expect(fn () => ($this->order)([['product_id' => $this->shirt->id, 'variant_id' => null, 'quantity' => 1, 'unit_cost' => 1]]))
        ->toThrow(PurchasingException::class, 'Choose which variation')
        ->and(fn () => ($this->order)([]))->toThrow(PurchasingException::class, 'at least one')
        ->and(fn () => ($this->order)([['product_id' => $this->honey->id, 'variant_id' => null, 'quantity' => 0, 'unit_cost' => 1]]))->toThrow(PurchasingException::class);
});

it('makes and receives a purchase from the admin pages', function () {
    Livewire::actingAs($this->manager)->test(Suppliers::class)
        ->call('startEdit')->set('name', '')->call('save')->assertHasErrors('name')
        ->set('name', 'Karim Store')->set('phone', '01811')->call('save')->assertHasErrors('phone')
        ->set('phone', '01811 000000')->call('save')->assertHasNoErrors()->assertSee('Karim Store');
    $karim = Supplier::query()->where('name', 'Karim Store')->firstOrFail();

    Livewire::actingAs($this->manager)->test(Form::class)
        ->set('supplierId', (string) $karim->id)
        ->dispatch('order-product-picked', productId: $this->honey->id, variantId: null)
        ->assertSet('lines.0.unit_cost', '300')
        ->set('lines.0.quantity', '4')->set('lines.0.unit_cost', '320')
        ->assertSee('Total: ৳1,280')
        ->call('save')->assertHasNoErrors();
    $purchase = Purchase::query()->where('supplier_id', $karim->id)->firstOrFail();

    Livewire::actingAs($this->manager)->test(Show::class, ['purchase' => $purchase])
        ->call('startReceive')->assertSet('receiveUnits.'.$purchase->items->first()->id, '4')
        ->set('receiveUnits.'.$purchase->items->first()->id, '3')->call('receive')->assertHasNoErrors()
        ->assertSee('Partly received')
        ->call('startPay', $purchase->id)->set('payAmount', '960')->set('payMethod', 'cash')->call('recordPayment')->assertHasNoErrors();
    expect($this->honey->fresh()->stock)->toBe(13)->and($karim->owed())->toBe(0);

    Livewire::actingAs($this->manager)->test(SupplierPage::class, ['supplier' => $karim])->assertSee($purchase->number)->assertSee('৳960');
    // Goods have come in: the items cannot change any more.
    Livewire::actingAs($this->manager)->test(Form::class, ['purchase' => $purchase->fresh()])->assertRedirect(route('admin.purchases.show', $purchase));
});

it('is only for staff who may buy stock', function () {
    $purchase = ($this->order)([['product_id' => $this->honey->id, 'variant_id' => null, 'quantity' => 1, 'unit_cost' => 100]]);
    foreach (['suppliers', 'purchases', 'purchases/create', 'purchases/'.$purchase->id, 'suppliers/'.$this->supplier->id] as $path) {
        $this->actingAs(staff(Role::Moderator))->get(adminUrl($path))->assertForbidden();
        $this->actingAs($this->manager)->get(adminUrl($path))->assertOk();
    }
});
