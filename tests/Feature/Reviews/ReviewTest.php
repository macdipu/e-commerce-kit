<?php

use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Customers\Models\Customer;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Reviews\Models\Review;
use App\Domain\Reviews\ReviewException;
use App\Domain\Reviews\ReviewService;
use App\Domain\Shipping\Models\District;
use App\Livewire\Admin\Reviews\Index;
use App\Livewire\Storefront\ProductReviews;
use Database\Seeders\LocationSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(LocationSeeder::class);
    $this->product = Product::query()->create(['type' => 'simple', 'name' => 'Ghee', 'slug' => 'ghee', 'price' => 100000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $this->product->forceFill(['stock' => 10])->save();
});

function deliveredOrderFor(Product $product, string $phone): void
{
    $order = app(PlaceOrder::class)->handle(new OrderRequest(
        checkoutToken: (string) Str::uuid(),
        items: [['product_id' => $product->id, 'variant_id' => null, 'quantity' => 1]],
        name: 'Buyer', phone: $phone, address: 'House 1, Road 1',
        districtId: District::query()->where('name', 'Dhaka')->value('id'), thanaId: null,
    ));
    $order->forceFill(['status' => OrderStatus::Delivered])->save();
}

function reviewer(string $phone = '01812345678', string $name = 'Karim'): Customer
{
    return Customer::query()->create(['phone' => $phone, 'name' => $name]);
}

it('asks guests to sign in before reviewing, like questions', function () {
    Livewire::test(ProductReviews::class, ['productId' => $this->product->id])
        ->assertSee('Sign in to review')
        ->assertSee('back=%2Fproducts%2Fghee%23reviews', false)
        ->set('name', 'Guest')->set('body', 'Trying without an account.')
        ->call('submit')->assertHasErrors('body');

    expect(Review::query()->count())->toBe(0);
});

it('accepts a review from the product page and waits for moderation', function () {
    Livewire::actingAs(reviewer(), 'customer')->test(ProductReviews::class, ['productId' => $this->product->id])
        ->assertSet('name', 'Karim') // filled from the account
        ->assertDontSee('rv-phone')
        ->set('rating', 4)
        ->set('body', 'Very good ghee, nice smell.')
        ->call('submit')
        ->assertHasNoErrors()
        ->assertSet('submitted', true)
        ->assertDontSee('Very good ghee'); // not public until approved

    $review = Review::query()->sole();
    expect($review->status)->toBe('pending')->and($review->is_verified)->toBeFalse()->and($review->phone)->toBe('01812345678');
});

it('marks reviews from customers who received the product as verified', function () {
    deliveredOrderFor($this->product, '01712345678');

    $review = app(ReviewService::class)->submit($this->product, 'Rahim', '+8801712345678', 5, 'Excellent quality, will buy again.');

    expect($review->is_verified)->toBeTrue()->and($review->order_id)->not->toBeNull();
});

it('can require a delivered order before reviewing', function () {
    settings()->set('reviews.require_purchase', true);

    expect(fn () => app(ReviewService::class)->submit($this->product, 'X', '01912345678', 1, 'Never bought it but hate it.'))
        ->toThrow(ReviewException::class);
});

it('auto-publishes verified reviews only when the shop allows it', function () {
    settings()->set('reviews.auto_approve_verified', true);
    deliveredOrderFor($this->product, '01712345678');

    $verified = app(ReviewService::class)->submit($this->product, 'Rahim', '01712345678', 5, 'Excellent quality, will buy again.');
    $other = app(ReviewService::class)->submit($this->product, 'Someone', '01912345678', 1, 'Random opinion from nowhere.');

    expect($verified->status)->toBe('approved')->and($other->status)->toBe('pending')
        ->and($this->product->fresh()->review_count)->toBe(1)
        ->and($this->product->fresh()->rating_avg)->toBe(500);
});

it('allows one review per phone per product and rate limits', function () {
    $service = app(ReviewService::class);
    $service->submit($this->product, 'A', '01712345678', 5, 'First review text here.');

    expect(fn () => $service->submit($this->product, 'A', '01712345678', 4, 'Second review text here.'))
        ->toThrow(ReviewException::class, 'already reviewed');
});

it('escapes review text so scripts cannot run', function () {
    $review = app(ReviewService::class)->submit($this->product, '<b>Bad</b>', '01712345678', 5, '<script>alert(1)</script> nice product');
    $review->forceFill(['status' => 'approved'])->save();

    expect($review->fresh()->body)->not->toContain('<script>');
    $this->get($this->product->url())->assertOk()->assertDontSee('<script>alert(1)</script>', false)->assertSee('nice product');
});

it('stores review photos as re-encoded WebP', function () {
    Storage::fake(config('hellosquare.media_disk'));

    Livewire::actingAs(reviewer(name: 'Photo Buyer'), 'customer')->test(ProductReviews::class, ['productId' => $this->product->id])
        ->set('rating', 5)
        ->set('body', 'Look at this lovely jar.')
        ->set('photos', [UploadedFile::fake()->image('jar.jpg', 800, 600)])
        ->call('submit')
        ->assertHasNoErrors();

    $images = Review::query()->sole()->images;
    expect($images)->toHaveCount(1)->and($images[0]['large'])->toEndWith('.webp');
    Storage::disk(config('hellosquare.media_disk'))->assertExists($images[0]['thumb']);
});

it('lets moderators publish, reply to and reject reviews, updating the rating', function () {
    $review = app(ReviewService::class)->submit($this->product, 'Karim', '01812345678', 4, 'Good product overall.');
    $admin = staff(Role::Admin);

    Livewire::actingAs($admin)->test(Index::class)
        ->assertSee('Good product overall.')
        ->call('approve', $review->id)
        ->call('startReply', $review->id)->set('reply', 'Thank you, Karim!')->call('saveReply');

    expect($review->fresh()->status)->toBe('approved')->and($review->fresh()->reply)->toBe('Thank you, Karim!')
        ->and($this->product->fresh()->review_count)->toBe(1)->and($this->product->fresh()->rating_avg)->toBe(400);

    $this->get($this->product->url())->assertSee('Good product overall.')->assertSee('Thank you, Karim!');

    Livewire::actingAs($admin)->test(Index::class)->call('reject', $review->id);
    expect($this->product->fresh()->review_count)->toBe(0);
});

it('hides phone numbers from moderators without phone permission', function () {
    app(ReviewService::class)->submit($this->product, 'Karim', '01812345678', 4, 'Good product overall.');
    $role = Spatie\Permission\Models\Role::findOrCreate('Review mod', 'web');
    $role->givePermissionTo('reviews.manage');
    $mod = staff();
    $mod->assignRole($role);

    Livewire::actingAs($mod)->test(Index::class)->assertDontSee('01812345678')->assertSee('Good product overall.');
});

it('forbids review moderation without permission', function () {
    $review = app(ReviewService::class)->submit($this->product, 'Karim', '01812345678', 4, 'Good product overall.');

    Livewire::actingAs(staff(Role::Sales))->test(Index::class)->assertForbidden();
    $this->actingAs(staff(Role::Sales))->get(route('admin.reviews.index'))->assertForbidden();
    expect($review->fresh()->status)->toBe('pending');
});

it('never shows sample reviews in production', function () {
    (new Review)->forceFill(['product_id' => $this->product->id, 'name' => 'Sample Customer', 'rating' => 5, 'body' => 'Sample text for demo', 'status' => 'approved', 'is_demo' => true])->save();

    $this->get($this->product->url())->assertSee('Sample text for demo')->assertSee('Sample review');

    config(['hellosquare.mode' => 'production']);
    app(ReviewService::class)->refreshRating($this->product);

    $this->get($this->product->url())->assertDontSee('Sample text for demo');
    expect($this->product->fresh()->review_count)->toBe(0);
});
