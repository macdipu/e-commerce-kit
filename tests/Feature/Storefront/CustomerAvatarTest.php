<?php

use App\Domain\Catalog\Models\Product;
use App\Domain\Customers\Models\Customer;
use App\Domain\Reviews\ReviewService;
use App\Livewire\Storefront\Account;
use App\Livewire\Storefront\ProductReviews;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake(config('hellosquare.media_disk'));
    $this->customer = Customer::query()->create(['phone' => '01712345111', 'name' => 'Nusrat']);
});

it('saves a profile picture as a small WebP and replaces the old one', function () {
    $page = Livewire::actingAs($this->customer, 'customer')->test(Account::class)
        ->set('avatar', UploadedFile::fake()->image('me.jpg', 1200, 900))
        ->assertHasNoErrors()
        ->assertSet('avatarSaved', true);

    $first = $this->customer->fresh()->avatar_path;
    expect($first)->toStartWith('avatars/')->toEndWith('.webp');
    Storage::disk(config('hellosquare.media_disk'))->assertExists($first);

    $page->set('avatar', UploadedFile::fake()->image('new.png', 400, 400))->assertHasNoErrors();
    $second = $this->customer->fresh()->avatar_path;
    expect($second)->not->toBe($first);
    Storage::disk(config('hellosquare.media_disk'))->assertMissing($first);

    $page->assertSee('Remove picture')->call('removeAvatar');
    expect($this->customer->fresh()->avatar_path)->toBeNull();
    Storage::disk(config('hellosquare.media_disk'))->assertMissing($second);
});

it('refuses files that are not pictures', function () {
    Livewire::actingAs($this->customer, 'customer')->test(Account::class)
        ->set('avatar', UploadedFile::fake()->create('virus.pdf', 100, 'application/pdf'))
        ->assertHasErrors('avatar');

    expect($this->customer->fresh()->avatar_path)->toBeNull();
});

it('ignores uploads from guests', function () {
    Livewire::test(Account::class)
        ->set('avatar', UploadedFile::fake()->image('me.jpg', 300, 300))
        ->assertSet('avatarSaved', false);

    expect(Customer::query()->whereNotNull('avatar_path')->count())->toBe(0);
});

it('shows the picture next to the shopper reviews', function () {
    $product = Product::query()->create(['type' => 'simple', 'name' => 'Tea', 'slug' => 'tea', 'price' => 20000, 'status' => 'active', 'published_at' => now()->subDay()]);
    Livewire::actingAs($this->customer, 'customer')->test(Account::class)
        ->set('avatar', UploadedFile::fake()->image('me.jpg', 300, 300));

    $review = app(ReviewService::class)->submit($product, 'Nusrat', '01712345111', 5, 'Lovely fresh tea leaves.');
    $review->forceFill(['status' => 'approved'])->save();

    Livewire::test(ProductReviews::class, ['productId' => $product->id])
        ->assertSee($this->customer->fresh()->avatar_path);
});
