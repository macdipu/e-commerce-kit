<?php

use App\Domain\Access\Role;
use App\Domain\Catalog\FeaturedProducts;
use App\Domain\Catalog\Models\Product;
use App\Livewire\Admin\Products\Form;
use App\Livewire\Admin\Products\Index;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

function featuredTestProduct(string $name, array $extra = []): Product
{
    return Product::query()->create([
        'type' => 'simple', 'name' => $name, 'slug' => Str::slug($name), 'price' => 10000,
        'status' => 'active', 'published_at' => now()->subDays(2), ...$extra,
    ]);
}

it('switches featured on and off from the products list', function () {
    $product = featuredTestProduct('Mustard Oil');

    $list = Livewire::actingAs(staff(Role::Manager))->test(Index::class);
    $list->call('toggleFeatured', $product->id)->assertDispatched('hs-toast');
    expect($product->fresh()->is_featured)->toBeTrue();

    $list->set('tab', 'featured')->assertSee('Mustard Oil');

    $list->call('toggleFeatured', $product->id);
    expect($product->fresh()->is_featured)->toBeFalse();
});

it('never features more products than the home page shows', function () {
    expect(FeaturedProducts::limit())->toBe(20);
    foreach (range(1, 20) as $i) {
        featuredTestProduct('Featured '.$i, ['is_featured' => true]);
    }
    $extra = featuredTestProduct('One too many');

    Livewire::actingAs(staff(Role::Manager))->test(Index::class)
        ->call('toggleFeatured', $extra->id)
        ->assertDispatched('hs-toast', fn ($name, $params) => ($params['error'] ?? false) === true);
    expect($extra->fresh()->is_featured)->toBeFalse();

    Livewire::actingAs(staff(Role::Manager))->test(Form::class, ['product' => $extra->fresh()])
        ->set('isFeatured', true)->call('save')->assertHasErrors('isFeatured');
    expect($extra->fresh()->is_featured)->toBeFalse();

    // A product already featured can still be saved, and switching one off makes room.
    $first = Product::query()->where('name', 'Featured 1')->first();
    Livewire::actingAs(staff(Role::Manager))->test(Form::class, ['product' => $first->fresh()])->call('save')->assertHasNoErrors();
    Livewire::actingAs(staff(Role::Manager))->test(Index::class)->call('toggleFeatured', $first->id)->call('toggleFeatured', $extra->id);
    expect($extra->fresh()->is_featured)->toBeTrue();
});

it('needs the edit products permission to feature', function () {
    $product = featuredTestProduct('Ghee');
    $user = staff(Role::Manager);
    $user->roles->first()->revokePermissionTo('products.edit');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    Livewire::actingAs($user->fresh())->test(Index::class)->call('toggleFeatured', $product->id)->assertForbidden();
    expect($product->fresh()->is_featured)->toBeFalse();
});

it('shows featured products first on the home page', function () {
    $old = featuredTestProduct('Old Featured Honey', ['is_featured' => true, 'published_at' => now()->subYear()]);
    featuredTestProduct('Brand New Dates', ['published_at' => now()->subMinute()]);

    $this->get('/')->assertOk()->assertSeeInOrder(['Old Featured Honey', 'Brand New Dates']);
});
