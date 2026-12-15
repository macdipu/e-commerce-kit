<?php

use App\Domain\Access\Permission;
use App\Domain\Access\Role;
use App\Domain\Cart\CartService;
use App\Domain\Cart\Models\Cart;
use App\Domain\Catalog\Models\Product;
use App\Domain\Customers\CustomerAccounts;
use App\Domain\Customers\Models\Customer;
use App\Domain\Customers\Models\WishlistItem;
use App\Domain\Messaging\Models\SmsMessage;
use App\Domain\Questions\Models\ProductQuestion;
use App\Livewire\Admin\Customers\CartsWishlists;
use App\Livewire\Admin\Customers\Show;
use App\Livewire\Admin\Questions\Index as QuestionsIndex;
use App\Livewire\Storefront\Account;
use App\Livewire\Storefront\ProductPurchase;
use App\Livewire\Storefront\ProductQuestions;
use Illuminate\Support\Str;
use Livewire\Livewire;

function qaProduct(string $name = 'Clay Teapot'): Product
{
    $p = Product::query()->create(['type' => 'simple', 'name' => $name, 'slug' => 'tea-'.strtolower(Str::random(5)), 'price' => 90000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $p->forceFill(['stock' => 10])->save();

    return $p;
}

function shopper(string $phone = '01712345678', string $name = 'Rahima Akter'): Customer
{
    return Customer::query()->create(['phone' => $phone, 'name' => $name]);
}

it('lets only signed-in shoppers ask, and shows their question while it waits', function () {
    $product = qaProduct();

    Livewire::test(ProductQuestions::class, ['productId' => $product->id])
        ->assertSee('Sign in to ask')
        ->set('question', 'Is it handmade?')->call('ask')->assertHasErrors('question');
    expect(ProductQuestion::query()->count())->toBe(0);

    $customer = shopper();
    Livewire::actingAs($customer, 'customer')->test(ProductQuestions::class, ['productId' => $product->id])
        ->set('question', 'Is it handmade?')->call('ask')->assertHasNoErrors()
        ->assertSee('We will answer soon')->assertSee('waiting for the shop to reply');

    // Not public until answered.
    auth('customer')->logout();
    Livewire::test(ProductQuestions::class, ['productId' => $product->id])->assertDontSee('Is it handmade?');
    expect(ProductQuestion::query()->sole()->customer_id)->toBe($customer->id);
});

it('lets staff answer, edit, hide and delete questions, and texts the shopper once', function () {
    $product = qaProduct();
    $question = ProductQuestion::query()->create(['product_id' => $product->id, 'customer_id' => shopper()->id, 'question' => 'Is it handmade?']);

    $page = Livewire::actingAs(staff(Role::Moderator))->test(QuestionsIndex::class)
        ->assertSee('Is it handmade?')->assertSee('Unanswered (1)')
        ->call('edit', $question->id)->set('answer', 'Yes, made in Bogura.')->call('saveAnswer')->assertHasNoErrors();

    expect($question->fresh()->isAnswered())->toBeTrue();
    expect(SmsMessage::query()->where('event', 'question_answered')->sole()->body)->toContain('Clay Teapot');
    Livewire::test(ProductQuestions::class, ['productId' => $product->id])->assertSee('Is it handmade?')->assertSee('Yes, made in Bogura.');

    $page->call('edit', $question->id)->set('answer', 'Yes, handmade in Bogura.')->call('saveAnswer');
    expect($question->fresh()->answer)->toBe('Yes, handmade in Bogura.')
        ->and(SmsMessage::query()->where('event', 'question_answered')->count())->toBe(1); // no second SMS

    $page->call('toggleHidden', $question->id);
    Livewire::test(ProductQuestions::class, ['productId' => $product->id])->assertDontSee('Is it handmade?');

    $page->call('delete', $question->id);
    expect(ProductQuestion::query()->count())->toBe(0);
});

it('keeps product questions to staff with the permission', function () {
    $this->actingAs(staff(Role::Sales))->get(adminUrl('questions'))->assertForbidden();
    $this->actingAs(staff(Role::Support))->get(adminUrl('questions'))->assertOk();
});

it('shows the shopper their questions and answers in their account', function () {
    $customer = shopper();
    ProductQuestion::query()->create(['product_id' => qaProduct()->id, 'customer_id' => $customer->id, 'question' => 'Does it fit 4 cups?'])
        ->forceFill(['answer' => 'Yes, 4 cups.', 'answered_at' => now()])->save();

    Livewire::actingAs($customer, 'customer')->test(Account::class)
        ->assertSee('My questions')->assertSee('Does it fit 4 cups?')->assertSee('Yes, 4 cups.');
});

it('only returns to a page on this site after signing in', function () {
    Livewire::withQueryParams(['back' => '/products/tea#questions'])->test(Account::class)->assertSet('back', '/products/tea#questions');
    Livewire::withQueryParams(['back' => '//evil.example'])->test(Account::class)->assertSet('back', null);
    Livewire::withQueryParams(['back' => 'https://evil.example'])->test(Account::class)->assertSet('back', null);
});

it('links the cart to the signed-in shopper and shows it to staff', function () {
    $product = qaProduct();
    $customer = shopper();

    // Filled as a guest, then signed in: the cart becomes theirs.
    Livewire::test(ProductPurchase::class, ['productId' => $product->id])->set('quantity', 2)->call('addToCart');
    $cart = Cart::query()->sole();
    expect($cart->customer_id)->toBeNull();
    $this->withCookie(CartService::COOKIE, $cart->token);
    request()->cookies->set(CartService::COOKIE, $cart->token);
    app()->forgetInstance(CartService::class);
    app(CustomerAccounts::class)->signIn($customer);
    expect($cart->fresh()->customer_id)->toBe($customer->id);

    Livewire::actingAs(staff(Role::Sales))->test(CartsWishlists::class)
        ->assertSee('Rahima Akter')->assertSee('Clay Teapot x2')->assertSee('৳1,800');
    Livewire::actingAs(staff(Role::Sales))->test(Show::class, ['customer' => $customer])->assertSee('Cart now')->assertSee('2 × Clay Teapot');
});

it('saves a signed-in shopper\'s wishlist on the server and shows it to staff', function () {
    $tea = qaProduct();
    $cup = qaProduct('Clay Cup');
    $customer = shopper();

    // Guests: nothing stored.
    $this->postJson(route('wishlist.sync'), ['ids' => [$tea->id]])->assertJson(['ids' => null]);
    expect(WishlistItem::query()->count())->toBe(0);

    $this->actingAs($customer, 'customer');
    WishlistItem::query()->create(['customer_id' => $customer->id, 'product_id' => $cup->id]); // saved on another phone
    $this->postJson(route('wishlist.sync'), ['ids' => [$tea->id, 999999], 'merge' => true])
        ->assertOk()->assertJson(['ids' => [$tea->id, $cup->id]]);
    $this->postJson(route('wishlist.sync'), ['ids' => [$cup->id]])->assertJson(['ids' => [$cup->id]]);
    expect(WishlistItem::query()->pluck('product_id')->all())->toBe([$cup->id]);

    Livewire::actingAs(staff(Role::Sales))->test(CartsWishlists::class)->set('tab', 'wishlists')
        ->assertSee('Rahima Akter')->assertSee('Clay Cup')->assertDontSee('Clay Teapot');
});

it('offers SMS, call and WhatsApp side by side, and hides the number from staff who may not see it', function () {
    $customer = shopper('01712345678');
    WishlistItem::query()->create(['customer_id' => $customer->id, 'product_id' => qaProduct()->id]);
    $cart = Cart::query()->create(['token' => Str::random(40), 'customer_id' => $customer->id]);
    $cart->items()->create(['product_id' => qaProduct('Clay Cup')->id, 'quantity' => 1]);

    $full = staff();
    $full->givePermissionTo([Permission::ManageCustomers->value, Permission::ViewCustomerPhone->value]);
    foreach (['carts', 'wishlists'] as $tab) {
        Livewire::actingAs($full)->test(CartsWishlists::class)->set('tab', $tab)
            ->assertSeeHtml('Send an SMS to Rahima Akter')
            ->assertSeeHtml('href="tel:01712345678"')
            ->assertSeeHtml('https://wa.me/8801712345678');
    }

    $masked = staff();
    $masked->givePermissionTo(Permission::ManageCustomers->value);
    foreach (['carts', 'wishlists'] as $tab) {
        Livewire::actingAs($masked)->test(CartsWishlists::class)->set('tab', $tab)
            ->assertSeeHtml('Send an SMS to Rahima Akter')
            ->assertDontSeeHtml('tel:01712345678')
            ->assertDontSeeHtml('wa.me/8801712345678');
    }
});
