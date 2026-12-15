<?php

use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductImage;
use App\Livewire\Admin\Categories\Index as Categories;
use App\Livewire\Admin\Products\Form;
use App\Livewire\Admin\Products\Index;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

it('allows or forbids catalog pages per role', function (Role $role, int $products, int $create, int $categories) {
    $user = staff($role);
    $this->actingAs($user)->get(adminUrl('products'))->assertStatus($products);
    $this->actingAs($user)->get(adminUrl('products/create'))->assertStatus($create);
    $this->actingAs($user)->get(adminUrl('categories'))->assertStatus($categories);
})->with([
    'manager' => [Role::Manager, 200, 200, 200],
    'admin' => [Role::Admin, 200, 200, 200],
    'sales' => [Role::Sales, 403, 403, 403],
    'moderator' => [Role::Moderator, 403, 403, 403],
]);

it('creates a simple product from the admin form', function () {
    Storage::fake('public');
    $category = Category::query()->create(['name' => 'Oils', 'slug' => 'oils']);

    Livewire::actingAs(staff(Role::Manager))
        ->test(Form::class)
        ->set('name', 'Mustard Oil')
        ->set('price', '850')
        ->set('compareAtPrice', '1,000')
        ->set('stock', '12')
        ->set('status', 'active')
        ->set('categoryIds', [$category->id])
        ->set('tags', 'organic, best-seller')
        ->set('uploads', [UploadedFile::fake()->image('oil.jpg', 800, 800)])
        ->call('save')
        ->assertHasNoErrors();

    $product = Product::query()->where('name', 'Mustard Oil')->firstOrFail();
    expect($product->price)->toBe(85000)
        ->and($product->compare_at_price)->toBe(100000)
        ->and($product->stock)->toBe(12)
        ->and($product->categories->pluck('id')->all())->toBe([$category->id])
        ->and($product->tags)->toHaveCount(2)
        ->and($product->images)->toHaveCount(1);
});

it('validates prices and the regular price rule', function () {
    Livewire::actingAs(staff(Role::Manager))
        ->test(Form::class)
        ->set('name', 'X')
        ->set('price', 'abc')
        ->call('save')
        ->assertHasErrors('price');

    Livewire::actingAs(staff(Role::Manager))
        ->test(Form::class)
        ->set('name', 'X')
        ->set('price', '900')
        ->set('compareAtPrice', '800')
        ->call('save')
        ->assertHasErrors('compareAtPrice');
});

it('generates every variation combination', function () {
    Livewire::actingAs(staff(Role::Manager))
        ->test(Form::class)
        ->set('type', 'variable')
        ->set('price', '100')
        ->set('options', [['name' => 'Size', 'values' => 'S, M'], ['name' => 'Colour', 'values' => 'Red, Blue']])
        ->call('generateVariants')
        ->assertSet('variants.0.title', 'S / Red')
        ->assertCount('variants', 4);
});

it('rejects image uploads that are not images', function () {
    Livewire::actingAs(staff(Role::Manager))
        ->test(Form::class)
        ->set('name', 'X')
        ->set('price', '100')
        ->set('uploads', [UploadedFile::fake()->createWithContent('shell.php', '<?php system($_GET[1]);')])
        ->assertHasErrors('uploads.0') // refused as soon as it is chosen
        ->call('save');

    expect(ProductImage::query()->count())->toBe(0);
});

it('requires the edit permission to save an existing product', function () {
    $product = Product::query()->create(['type' => 'simple', 'name' => 'Oil', 'slug' => 'oil', 'price' => 100, 'status' => 'active']);
    $role = Spatie\Permission\Models\Role::create(['name' => 'viewer', 'guard_name' => 'web']);
    $role->givePermissionTo('products.manage');
    $viewer = tap(staff())->assignRole('viewer');

    Livewire::actingAs($viewer)->test(Form::class, ['product' => $product])->assertForbidden();
});

it('soft deletes and restores products', function () {
    $product = Product::query()->create(['type' => 'simple', 'name' => 'Oil', 'slug' => 'oil', 'price' => 100, 'status' => 'active']);

    Livewire::actingAs(staff(Role::Admin))->test(Index::class)->call('delete', $product->id);
    expect(Product::query()->find($product->id))->toBeNull();

    Livewire::actingAs(staff(Role::Admin))->test(Index::class)->call('restore', $product->id);
    expect(Product::query()->find($product->id))->not->toBeNull();
});

it('does not let a manager delete products by calling the action directly', function () {
    $product = Product::query()->create(['type' => 'simple', 'name' => 'Oil', 'slug' => 'oil', 'price' => 100, 'status' => 'active']);

    Livewire::actingAs(staff(Role::Manager))->test(Index::class)->call('delete', $product->id)->assertForbidden();
    expect($product->fresh()->trashed())->toBeFalse();
});

it('adjusts stock with a ledger entry', function () {
    $product = Product::query()->create(['type' => 'simple', 'name' => 'Oil', 'slug' => 'oil', 'price' => 100, 'status' => 'active']);

    Livewire::actingAs(staff(Role::Manager))->test(Index::class)
        ->call('openStock', $product->id)
        ->set('stockChange', 15)
        ->call('saveStock')
        ->assertHasNoErrors();

    expect($product->fresh()->stock)->toBe(15);
    $this->assertDatabaseHas('inventory_movements', ['product_id' => $product->id, 'change' => 15, 'reason' => 'restock']);
});

it('prevents category cycles', function () {
    $parent = Category::query()->create(['name' => 'Food', 'slug' => 'food']);
    $child = Category::query()->create(['name' => 'Oils', 'slug' => 'oils', 'parent_id' => $parent->id]);

    Livewire::actingAs(staff(Role::Manager))->test(Categories::class)
        ->call('edit', $parent->id)
        ->set('parentId', $child->id)
        ->call('save')
        ->assertHasErrors('parentId');
});

it('does not delete categories that still have products', function () {
    $category = Category::query()->create(['name' => 'Oils', 'slug' => 'oils']);
    $product = Product::query()->create(['type' => 'simple', 'name' => 'Oil', 'slug' => 'oil', 'price' => 100]);
    $product->categories()->attach($category);

    Livewire::actingAs(staff(Role::Manager))->test(Categories::class)
        ->call('delete', $category->id)
        ->assertHasErrors('general');

    expect($category->fresh())->not->toBeNull();
});

it('reads the video id from every kind of YouTube link and rejects other links', function (string $url, ?string $id) {
    expect(Product::youtubeIdFrom($url))->toBe($id);
})->with([
    ['https://www.youtube.com/watch?v=aqz-KE-bpKQ', 'aqz-KE-bpKQ'],
    ['https://youtube.com/watch?feature=share&v=aqz-KE-bpKQ', 'aqz-KE-bpKQ'],
    ['https://youtu.be/aqz-KE-bpKQ?si=abc', 'aqz-KE-bpKQ'],
    ['https://m.youtube.com/shorts/aqz-KE-bpKQ', 'aqz-KE-bpKQ'],
    ['https://www.youtube.com/embed/aqz-KE-bpKQ', 'aqz-KE-bpKQ'],
    ['https://www.youtube.com/live/aqz-KE-bpKQ', 'aqz-KE-bpKQ'],
    ['https://vimeo.com/123456789', null],
    ['https://evil.example/?v=aqz-KE-bpKQ', null],
    ['https://www.youtube.com/watch?v=short', null],
]);

it('saves a YouTube link and refuses other video links', function () {
    Livewire::actingAs(staff(Role::Manager))->test(Form::class)
        ->set('name', 'Ghee')->set('price', '900')->set('stock', '5')->set('status', 'active')
        ->set('videoUrl', 'https://vimeo.com/123456789')->call('save')->assertHasErrors('videoUrl')
        ->set('videoUrl', 'https://youtu.be/aqz-KE-bpKQ')->call('save')->assertHasNoErrors();

    expect(Product::query()->where('name', 'Ghee')->value('video_url'))->toBe('https://youtu.be/aqz-KE-bpKQ');
});
