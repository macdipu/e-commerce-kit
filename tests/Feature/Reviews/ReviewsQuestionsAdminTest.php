<?php

use App\Domain\Access\Permission;
use App\Domain\Access\Permission as P;
use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Product;
use App\Domain\Customers\Models\Customer;
use App\Domain\Orders\Models\Order;
use App\Domain\Questions\Models\ProductQuestion;
use App\Domain\Reviews\Models\Review;
use App\Livewire\Admin\Questions\Index as Questions;
use App\Livewire\Admin\Reviews\Index as Reviews;
use App\Models\User;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    $this->product = Product::query()->create(['type' => 'simple', 'name' => 'Cotton panjabi', 'slug' => 'cotton-panjabi', 'price' => 125000, 'status' => 'active', 'published_at' => now()->subDay()]);
});

function adminReview(Product $product, string $status, string $body, array $extra = []): Review
{
    $review = new Review;
    $review->forceFill(['product_id' => $product->id, 'name' => 'Nusrat Jahan', 'phone' => '01711000111', 'rating' => 5, 'body' => $body, 'status' => $status, ...$extra])->save();

    return $review;
}

if (! function_exists('staffWith')) {
    /** Staff with exactly these permissions (no built-in role). */
    function staffWith(Permission ...$permissions): User
    {
        $user = staff();
        $user->givePermissionTo(array_map(fn ($p) => $p->value, $permissions));

        return $user;
    }
}

it('shows Pending, Approved and Rejected tabs with counts', function () {
    adminReview($this->product, 'pending', 'Fits perfectly.');
    adminReview($this->product, 'pending', 'Good grip.');
    adminReview($this->product, 'approved', 'Lovely fabric.');
    adminReview($this->product, 'rejected', 'Spam text here.');

    Livewire::actingAs(staff(Role::Moderator))->test(Reviews::class)
        ->assertSee('Pending (2)')->assertSee('Approved (1)')->assertSee('Rejected (1)')
        ->assertSee('Fits perfectly.')->assertDontSee('Lovely fabric.')
        ->set('status', 'approved')->assertSee('Lovely fabric.')->assertDontSee('Fits perfectly.')
        ->set('status', 'rejected')->assertSee('Spam text here.');
});

it('links a review to its order for staff who may see orders', function () {
    $customer = Customer::query()->create(['phone' => '01711000111', 'name' => 'Nusrat']);
    $order = Order::query()->forceCreate([
        'customer_id' => $customer->id, 'order_number' => 'HS-REV-1', 'tracking_key' => Str::random(20), 'checkout_token' => (string) Str::uuid(),
        'status' => 'delivered', 'subtotal' => 125000, 'total' => 125000, 'shipping_name' => 'Nusrat', 'shipping_phone' => '01711000111',
        'shipping_address' => 'House 4', 'district_name' => 'Dhaka', 'placed_at' => now(),
    ]);
    adminReview($this->product, 'pending', 'Arrived cracked.', ['order_id' => $order->id, 'is_verified' => true]);

    Livewire::actingAs(staff(Role::Manager))->test(Reviews::class)
        ->assertSee('Open order')->assertSeeHtml(route('admin.orders.show', $order));

    // A moderator cannot open orders, so the button is not shown.
    Livewire::actingAs(staff(Role::Moderator))->test(Reviews::class)->assertDontSee('Open order');
});

it('records replies in the audit log', function () {
    $review = adminReview($this->product, 'approved', 'Lovely fabric.');

    Livewire::actingAs(staff(Role::Moderator))->test(Reviews::class)
        ->call('startReply', $review->id)->set('reply', 'Thank you!')->call('saveReply')->assertHasNoErrors();

    expect($review->fresh()->reply)->toBe('Thank you!');
    $this->assertDatabaseHas('audit_logs', ['action' => 'review.replied', 'auditable_id' => $review->id]);
});

it('shows Unanswered and Answered question tabs and posts a quick answer', function () {
    $shopper = Customer::query()->create(['phone' => '01711000222', 'name' => 'Rima Akter']);
    $open = ProductQuestion::query()->create(['product_id' => $this->product->id, 'customer_id' => $shopper->id, 'question' => 'Is the strap adjustable?']);
    ProductQuestion::query()->create(['product_id' => $this->product->id, 'customer_id' => $shopper->id, 'question' => 'Do you have XXL?'])
        ->forceFill(['answer' => 'Yes, XXL is available.', 'answered_at' => now()])->save();

    $page = Livewire::actingAs(staff(Role::Moderator))->test(Questions::class)
        ->assertSee('Unanswered (1)')->assertSee('Answered (1)')
        ->assertSee('Is the strap adjustable?')->assertSee('Rima Akter')->assertDontSee('Do you have XXL?')
        ->set('answers.'.$open->id, '')->call('postAnswer', $open->id)->assertHasErrors('answers.'.$open->id)
        ->set('answers.'.$open->id, 'Yes, it is adjustable.')->call('postAnswer', $open->id)->assertHasNoErrors();

    expect($open->fresh()->answer)->toBe('Yes, it is adjustable.')->and($open->fresh()->isAnswered())->toBeTrue();
    $this->assertDatabaseHas('audit_logs', ['action' => 'question.answered', 'auditable_id' => $open->id]);
    $page->assertSee('Unanswered (0)')->assertSee('Answered (2)');
});

it('does not let staff without the questions permission post answers', function () {
    $shopper = Customer::query()->create(['phone' => '01711000333', 'name' => 'Asker']);
    $question = ProductQuestion::query()->create(['product_id' => $this->product->id, 'customer_id' => $shopper->id, 'question' => 'Is it cotton?']);

    Livewire::actingAs(staffWith(P::ManageReviews))->test(Questions::class)->assertForbidden();
    expect($question->fresh()->isAnswered())->toBeFalse();
});
