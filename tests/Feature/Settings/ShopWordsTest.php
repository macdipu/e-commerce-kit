<?php

use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Product;
use App\Domain\Content\ShopWords;
use App\Livewire\Admin\Settings\Words;
use Livewire\Livewire;

/* | The owner's own words in the shop, per language. */

beforeEach(function () {
    $this->admin = staff(Role::Admin);
    Product::query()->create(['type' => 'simple', 'name' => 'Toy Car', 'slug' => 'toy-car', 'price' => 50000, 'status' => 'active', 'published_at' => now()->subDay()])->forceFill(['stock' => 20])->save();
});

it('changes a word in the shop, in one language only, and puts it back', function () {
    $page = Livewire::actingAs($this->admin)->test(Words::class)->set('search', 'add to cart')->assertSee('Add to cart')
        ->call('edit', 'Add to cart')->set('text', 'Order <b>now</b>')->call('save')->assertHasNoErrors()->assertSee('Order');
    $this->get('/products/toy-car')->assertOk()->assertSee('Order <b>now</b>')->assertDontSee('Order <b>now</b>', false);
    expect(__('Add to cart', [], 'bn'))->not->toContain('Order');

    $page->set('locale', 'bn')->call('edit', 'Add to cart')->set('text', 'অর্ডার দিন')->call('save');
    expect(__('Add to cart', [], 'bn'))->toBe('অর্ডার দিন')->and(__('Buy now', [], 'bn'))->not->toBe('Buy now');
    $page->set('changedOnly', true)->assertSee('অর্ডার দিন')->call('edit', 'Add to cart')->call('useOriginal');
    expect(ShopWords::own('bn'))->toBe([])->and(__('Add to cart'))->toBe('Order <b>now</b>');
});

it('keeps the parts the shop fills in', function () {
    Livewire::actingAs($this->admin)->test(Words::class)
        ->call('edit', 'Only :count left in stock.')->set('text', 'Few left')->call('save')->assertHasErrors('text')
        ->set('text', ':countdown left')->call('save')->assertHasErrors('text')
        ->set('text', 'Hurry, :count left')->call('save')->assertHasNoErrors()
        ->call('edit', ':count product|:count products')->set('text', ':count item')->call('save')->assertHasErrors('text');
    expect(__('Only :count left in stock.', ['count' => 3]))->toBe('Hurry, 3 left');
    Livewire::actingAs($this->admin)->test(Words::class)->call('edit', 'Not a shop text')->assertStatus(404);
    $this->actingAs(staff())->get(adminUrl('settings/words'))->assertForbidden();
    $this->actingAs($this->admin)->get(adminUrl('settings/words'))->assertOk()->assertSee('Shop words');
});
