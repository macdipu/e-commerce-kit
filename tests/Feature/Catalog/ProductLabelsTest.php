<?php

use App\Domain\Access\Role;
use App\Domain\Catalog\Actions\SaveProduct;
use App\Domain\Catalog\Models\Product;
use App\Domain\Printing\Code128;
use App\Livewire\Admin\Products\Index;

/* | Barcode labels for products: the SKU as a Code 128 barcode, which the counter's search reads. */

it('prints a label per variation with its SKU, price and the copies asked for', function () {
    $honey = Product::query()->create(['type' => 'simple', 'name' => 'Honey', 'slug' => 'honey', 'sku' => 'HNY-1', 'price' => 50000, 'status' => 'active']);
    $nosku = Product::query()->create(['type' => 'simple', 'name' => 'Loose tea', 'slug' => 'tea', 'price' => 10000, 'status' => 'active']);
    Product::query()->whereKey($nosku->id)->update(['sku' => null]); // products get a SKU of their own; an old one may have none
    $shirt = app(SaveProduct::class)->handle(null, [
        'attributes' => ['type' => 'variable', 'name' => 'Shirt', 'slug' => 'shirt', 'status' => 'active'],
        'options' => [['name' => 'Size', 'values' => ['M', 'L']]],
        'variants' => [['title' => 'M', 'values' => ['M'], 'sku' => 'SHIRT-M', 'price' => 80000, 'stock' => 1], ['title' => 'L', 'values' => ['L'], 'sku' => 'SHIRT-L', 'price' => 85000, 'stock' => 1]],
    ]);
    $large = $shirt->variants()->where('title', 'L')->value('id');
    $url = adminUrl('products/labels?ids='.$honey->id.','.$nosku->id.','.$shirt->id.'&size=50x30&copies['.$shirt->id.'-'.$large.']=3&copies['.$honey->id.'-0]=0');

    $page = $this->actingAs(staff(Role::Manager))->get($url)->assertOk()
        ->assertSee('Print 4 labels')->assertSee('No SKU')->assertSee('Shirt — L')->assertSee('$850')
        ->assertSee('Roll 50 × 30 mm', false);
    expect(substr_count($page->getContent(), 'aria-label="Barcode SHIRT-L"'))->toBe(3)
        ->and(substr_count($page->getContent(), 'aria-label="Barcode SHIRT-M"'))->toBe(1)
        ->and(substr_count($page->getContent(), 'Barcode HNY-1'))->toBe(0)
        ->and((string) Code128::svg('SHIRT-L'))->toContain('<svg');

    $this->actingAs(staff(Role::Moderator))->get($url)->assertForbidden();
});

it('offers the labels for the ticked products', function () {
    $honey = Product::query()->create(['type' => 'simple', 'name' => 'Honey', 'slug' => 'honey', 'sku' => 'HNY-1', 'price' => 50000, 'status' => 'active']);
    Livewire\Livewire::actingAs(staff(Role::Admin))->test(Index::class)
        ->set('selected', [(string) $honey->id])->assertSee('Print barcode labels')->assertSee('products/labels?ids='.$honey->id, false);
});
