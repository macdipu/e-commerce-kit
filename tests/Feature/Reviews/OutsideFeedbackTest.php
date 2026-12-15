<?php

use App\Domain\Access\Permission as P;
use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Product;
use App\Domain\Customers\Models\Customer;
use App\Domain\Orders\Models\Order;
use App\Domain\Questions\Models\ProductQuestion;
use App\Domain\Reviews\Enums\FeedbackSource;
use App\Domain\Reviews\Models\Review;
use App\Livewire\Admin\Questions\Index as Questions;
use App\Livewire\Admin\Reviews\Index as Reviews;
use App\Livewire\Storefront\ProductQuestions;
use App\Livewire\Storefront\ProductReviews;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;

/*
 * Reviews and questions customers really gave outside the website (Facebook, WhatsApp, a call),
 * copied in by staff. They always say where they came from on the shop.
 */

beforeEach(function () {
    Storage::fake(config('hellosquare.media_disk'));
    $this->product = Product::query()->create(['type' => 'simple', 'name' => 'Cotton panjabi', 'slug' => 'cotton-panjabi', 'price' => 125000, 'status' => 'active', 'published_at' => now()->subDay()]);
});

it('adds a Facebook review with screenshot, profile photo and photos, published at once and labelled', function () {
    $component = Livewire::actingAs(staff(Role::Moderator))->test(Reviews::class)
        ->call('openAdd')->assertSet('formOpen', true)->assertSeeHtml("Add a customer's review")->assertSee('Cotton panjabi')
        ->set('productId', $this->product->id)
        ->set('name', 'Sadia Islam')
        ->set('source', 'facebook')
        ->set('rating', 4)
        ->set('givenOn', now()->subDays(10)->toDateString())
        ->set('body', 'Fabric is soft and the stitching is neat.')
        ->set('sourceLink', 'https://facebook.com/shop/posts/1')
        ->set('screenshot', UploadedFile::fake()->image('shot.png', 600, 900))
        ->set('avatar', UploadedFile::fake()->image('face.jpg', 200, 200))
        ->set('photos', [UploadedFile::fake()->image('p1.jpg', 800, 800), UploadedFile::fake()->image('p2.jpg', 800, 800)])
        ->call('addReview')
        ->assertHasNoErrors()
        ->assertSet('formOpen', false)
        ->assertSet('status', 'approved')
        ->assertDispatched('hs-toast');

    $review = Review::query()->sole();
    expect($review->status)->toBe(Review::APPROVED)
        ->and($review->source)->toBe(FeedbackSource::Facebook)
        ->and($review->is_verified)->toBeFalse()
        ->and($review->rating)->toBe(4)
        ->and($review->images)->toHaveCount(2)
        ->and($review->screenshot)->toHaveKeys(['thumb', 'large'])
        ->and($review->avatar_path)->not->toBeNull()
        ->and($review->added_by)->not->toBeNull()
        ->and($review->created_at->toDateString())->toBe(now()->subDays(10)->toDateString());
    expect($this->product->fresh()->review_count)->toBe(1);
    $this->assertDatabaseHas('audit_logs', ['action' => 'review.added', 'auditable_id' => $review->id]);

    $component->assertSee('Sadia Islam')->assertSee('From Facebook')->assertSee('Open the original on Facebook');

    // The product page says where it came from, links the original and shows the screenshot.
    Livewire::test(ProductReviews::class, ['productId' => $this->product->id])
        ->assertSee('Sadia Islam')->assertSee('via Facebook')
        ->assertSeeHtml('https://facebook.com/shop/posts/1')
        ->assertSee('Screenshot of the original review')
        ->assertDontSeeHtml('text-emerald-700">Verified purchase</span>');

    // Deleting removes every stored file.
    $component->call('delete', $review->id);
    expect(Storage::disk(config('hellosquare.media_disk'))->allFiles())->toBe([]);
});

it('gives the Verified purchase badge only when the phone matches a delivered order', function () {
    $customer = Customer::query()->create(['phone' => '01711000111', 'name' => 'Nusrat']);
    $order = Order::query()->forceCreate([
        'customer_id' => $customer->id, 'order_number' => 'HS-OUT-1', 'tracking_key' => Str::random(20), 'checkout_token' => (string) Str::uuid(),
        'status' => 'delivered', 'subtotal' => 125000, 'total' => 125000, 'shipping_name' => 'Nusrat', 'shipping_phone' => '01711000111',
        'shipping_address' => 'House 4', 'district_name' => 'Dhaka', 'placed_at' => now(),
    ]);
    $order->items()->forceCreate(['product_id' => $this->product->id, 'name' => 'Cotton panjabi', 'unit_price' => 125000, 'quantity' => 1, 'line_total' => 125000]);

    $add = fn (string $phone) => Livewire::actingAs(staff(Role::Moderator))->test(Reviews::class)->call('openAdd')
        ->set('productId', $this->product->id)->set('name', 'Nusrat')->set('source', 'whatsapp')->set('body', 'Very good.')->set('phone', $phone)
        ->call('addReview');

    $add('01711000111')->assertHasNoErrors();
    $add('01811000999')->assertHasNoErrors();

    [$matched, $other] = Review::query()->orderBy('id')->get()->all();
    expect($matched->is_verified)->toBeTrue()->and($matched->order_id)->toBe($order->id)->and($matched->customer_id)->toBe($customer->id)
        ->and($other->is_verified)->toBeFalse()->and($other->order_id)->toBeNull();
});

it('checks the review form and keeps the popup open on mistakes', function () {
    Livewire::actingAs(staff(Role::Moderator))->test(Reviews::class)
        ->call('openAdd')
        ->set('source', 'website')->set('rating', 9)->set('phone', '12345')->set('sourceLink', 'not a link')
        ->set('givenOn', now()->addDay()->toDateString())
        ->call('addReview')
        ->assertHasErrors(['productId', 'name', 'body', 'source', 'rating', 'phone', 'sourceLink', 'givenOn'])
        ->assertSet('formOpen', true)
        ->call('cancelAdd')->assertSet('formOpen', false);

    expect(Review::query()->count())->toBe(0);
});

it('adds a WhatsApp question with its answer, shown with the first name and where it was asked', function () {
    $component = Livewire::actingAs(staff(Role::Moderator))->test(Questions::class)
        ->call('openAdd')->assertSet('formOpen', true)->assertSeeHtml("Add a customer's question")
        ->set('productId', $this->product->id)
        ->set('askerName', 'Rafiq Hasan')
        ->set('source', 'whatsapp')
        ->set('newQuestion', 'Is the XL size long enough for 6 feet?')
        ->set('newAnswer', 'Yes, XL is 44 inches long.')
        ->call('addQuestion')
        ->assertHasNoErrors()->assertSet('formOpen', false)->assertSet('status', 'answered');

    $q = ProductQuestion::query()->sole();
    expect($q->customer_id)->toBeNull()->and($q->asker_name)->toBe('Rafiq Hasan')->and($q->source)->toBe(FeedbackSource::WhatsApp)
        ->and($q->isAnswered())->toBeTrue()->and($q->added_by)->not->toBeNull();
    $this->assertDatabaseHas('audit_logs', ['action' => 'question.added', 'auditable_id' => $q->id]);
    $component->assertSee('Rafiq Hasan')->assertSee('From WhatsApp');

    Livewire::test(ProductQuestions::class, ['productId' => $this->product->id])
        ->assertSee('Is the XL size long enough for 6 feet?')->assertSee('Rafiq')->assertDontSee('Rafiq Hasan')
        ->assertSee('via WhatsApp')->assertSee('Yes, XL is 44 inches long.');
});

it('keeps a question added without an answer off the shop until it is answered', function () {
    Livewire::actingAs(staff(Role::Moderator))->test(Questions::class)
        ->call('openAdd')->set('productId', $this->product->id)->set('askerName', 'Mitu')->set('source', 'messenger')
        ->set('newQuestion', 'Do you have it in black?')
        ->call('addQuestion')->assertHasNoErrors()->assertSet('status', 'waiting')
        ->assertSee('Do you have it in black?');

    Livewire::test(ProductQuestions::class, ['productId' => $this->product->id])->assertDontSee('Do you have it in black?');

    Livewire::actingAs(staff(Role::Moderator))->test(Questions::class)
        ->call('openAdd')->call('addQuestion')->assertHasErrors(['productId', 'askerName', 'newQuestion'])->assertSet('formOpen', true);
});

it('does not let staff without the permission add reviews or questions', function () {
    $sales = staff(Role::Sales);
    foreach ([Reviews::class, Questions::class] as $class) {
        Livewire::actingAs($sales)->test($class)->assertForbidden();
    }

    // Reviews permission alone does not open the questions page.
    $reviewer = staff();
    $reviewer->givePermissionTo(P::ManageReviews->value);
    Livewire::actingAs($reviewer)->test(Reviews::class)->call('openAdd')->assertSet('formOpen', true);
    Livewire::actingAs($reviewer)->test(Questions::class)->assertForbidden();

    expect(Review::query()->count())->toBe(0)->and(ProductQuestion::query()->count())->toBe(0);
});
