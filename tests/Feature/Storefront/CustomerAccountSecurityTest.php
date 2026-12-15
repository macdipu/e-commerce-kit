<?php

use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Customers\CustomerAccounts;
use App\Domain\Customers\CustomerSecurity;
use App\Domain\Customers\Models\Customer;
use App\Domain\Orders\Models\Order;
use App\Domain\Shipping\Models\District;
use App\Livewire\Admin\Customers\Show as CustomerShow;
use App\Livewire\Storefront\Account;
use App\Livewire\Storefront\AccountSecurity;
use Database\Seeders\LocationSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Livewire\Livewire;

function securityOrder(string $phone, ?string $email = null): Order
{
    $product = Product::query()->firstOrCreate(['slug' => 'sec-honey'], ['type' => 'simple', 'name' => 'Honey', 'price' => 50000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $product->forceFill(['stock' => 50])->save();

    return app(PlaceOrder::class)->handle(new OrderRequest(
        checkoutToken: (string) Str::uuid(),
        items: [['product_id' => $product->id, 'variant_id' => null, 'quantity' => 1]],
        name: 'Guest Buyer', phone: $phone, address: 'Somewhere', email: $email,
        districtId: District::query()->where('name', 'Dhaka')->value('id'), thanaId: null,
    ));
}

function signedInShopper(array $attributes = []): Customer
{
    $customer = Customer::query()->create(['phone' => $attributes['phone'] ?? '01711111111', 'name' => 'Rahim']);
    $customer->forceFill(['phone_verified_at' => now()] + array_diff_key($attributes, ['phone' => 1]))->save();
    app(CustomerAccounts::class)->signIn($customer);

    return $customer;
}

beforeEach(function () {
    $this->seed(LocationSeeder::class);
});

// ---- Mobile number ------------------------------------------------------------------------

it('changes the number after a code to the new number, and brings guest orders of that number along', function () {
    $me = signedInShopper(['password' => 'secret-pass-1']);
    securityOrder('01722222222'); // earlier guest order on the new number
    $guest = Customer::query()->where('phone', '01722222222')->firstOrFail();

    $c = Livewire::test(AccountSecurity::class)->call('show', 'number')
        ->set('newPhone', '01722222222')->call('sendNumberCode')->assertHasNoErrors()->assertSet('numberStage', 'code');
    $c->set('numberCode', '000000')->call('confirmNumber')->assertHasErrors('numberCode');
    expect($me->fresh()->phone)->toBe('01711111111');

    $c->set('numberCode', $c->get('demoCode'))->call('confirmNumber')->assertHasNoErrors();

    $me->refresh();
    expect($me->phone)->toBe('01722222222')
        ->and($me->phone_verified_at)->not->toBeNull()
        ->and($me->orders_count)->toBe(1)
        ->and(Order::query()->where('customer_id', $me->id)->count())->toBe(1)
        ->and(Customer::query()->find($guest->id))->toBeNull()
        ->and(app(CustomerAccounts::class)->current()?->id)->toBe($me->id); // still signed in here
});

it('refuses a number that has its own account, and a blocked shopper cannot move off a blocked number', function () {
    $other = Customer::query()->create(['phone' => '01733333333']);
    $other->forceFill(['password' => 'other-pass-1'])->save();
    $me = signedInShopper();

    Livewire::test(AccountSecurity::class)->set('newPhone', '01733333333')->call('sendNumberCode')
        ->assertHasErrors('newPhone')->assertSet('numberStage', 'phone');

    $me->forceFill(['is_blocked' => true, 'blocked_reason' => 'fake orders'])->save();
    Livewire::test(AccountSecurity::class)->set('newPhone', '01744444444')->call('sendNumberCode')->assertHasErrors('newPhone');
    expect($me->fresh()->phone)->toBe('01711111111');
});

it('keeps a block when a blocked guest record is merged in', function () {
    securityOrder('01755555555');
    Customer::query()->where('phone', '01755555555')->update(['is_blocked' => true, 'blocked_reason' => 'returns']);
    $me = signedInShopper();

    app(CustomerSecurity::class)->moveNumber($me, '01755555555', confirmed: true);

    expect($me->fresh()->is_blocked)->toBeTrue()->and($me->fresh()->blocked_reason)->toBe('returns');
});

// ---- Password -----------------------------------------------------------------------------

it('changes the password only with the current one, and signs out other devices', function () {
    $me = signedInShopper(['password' => 'old-pass-123']);
    $oldToken = $me->fresh()->getRememberToken();

    Livewire::test(AccountSecurity::class)->set('currentPassword', 'wrong-pass')->set('newPassword', 'new-pass-456')
        ->call('savePassword')->assertHasErrors('currentPassword');
    expect(Hash::check('old-pass-123', $me->fresh()->password))->toBeTrue();

    Livewire::test(AccountSecurity::class)->set('currentPassword', 'old-pass-123')->set('newPassword', 'new-pass-456')
        ->call('savePassword')->assertHasNoErrors();

    expect(Hash::check('new-pass-456', $me->fresh()->password))->toBeTrue()
        ->and($me->fresh()->getRememberToken())->not->toBe($oldToken);
});

it('lets a code-only shopper set a first password with an SMS code to their own number', function () {
    $me = signedInShopper();

    $c = Livewire::test(AccountSecurity::class)->set('newPassword', 'first-pass-1')->call('savePassword')->assertHasErrors('confirmCode');
    $c->call('sendConfirmCode')->assertSet('confirmSent', true)
        ->set('confirmCode', $c->get('demoCode'))->call('savePassword')->assertHasNoErrors();

    expect(Hash::check('first-pass-1', $me->fresh()->password))->toBeTrue();
    // and it now opens the account by number
    expect(app(CustomerAccounts::class)->attempt('01711111111', 'first-pass-1')?->id)->toBe($me->id);
});

// ---- Email, Google ------------------------------------------------------------------------

it('will not take an email another password account signs in with', function () {
    $other = Customer::query()->create(['phone' => '01766666666', 'email' => 'taken@example.com']);
    $other->forceFill(['password' => 'other-pass-1'])->save();
    $me = signedInShopper();

    Livewire::test(AccountSecurity::class)->set('name', 'Rahim Uddin')->set('email', 'Taken@Example.com')->call('saveDetails')->assertHasErrors('email');
    Livewire::test(AccountSecurity::class)->set('name', 'Rahim Uddin')->set('email', 'mine@example.com')->call('saveDetails')->assertHasNoErrors();

    expect($me->fresh()->email)->toBe('mine@example.com')->and($me->fresh()->name)->toBe('Rahim Uddin');
});

it('does not copy an email typed at checkout onto a record when another account signs in with it', function () {
    $owner = Customer::query()->create(['phone' => '01777777777', 'email' => 'owner@example.com']);
    $owner->forceFill(['password' => 'owner-pass-1'])->save();

    securityOrder('01788888888', 'owner@example.com');

    expect(Customer::query()->where('phone', '01788888888')->value('email'))->toBeNull();
});

it('only disconnects Google when the shopper can still get in another way', function () {
    $googleOnly = Customer::query()->create(['name' => 'G']);
    $googleOnly->forceFill(['google_id' => 'g-1'])->save();
    app(CustomerAccounts::class)->signIn($googleOnly);

    Livewire::test(AccountSecurity::class)->call('disconnectGoogle')->assertHasErrors('google');
    expect($googleOnly->fresh()->google_id)->toBe('g-1');

    $googleOnly->forceFill(['phone' => '01799999999', 'phone_verified_at' => now()])->save();
    Livewire::test(AccountSecurity::class)->call('disconnectGoogle')->assertHasNoErrors();
    expect($googleOnly->fresh()->google_id)->toBeNull();
});

// ---- Devices ------------------------------------------------------------------------------

it('signs other browsers out when the account gets a new token', function () {
    $me = signedInShopper();
    $this->get('/account')->assertOk()->assertSee('Sign-in &amp; security', false);

    // Another device changes the token (e.g. "sign out others" from a second phone).
    app(CustomerSecurity::class)->signOutEverywhere($me->fresh());
    app('auth')->forgetGuards(); // a new request loads the account fresh, as a real visit does

    $this->get('/account')->assertOk()->assertDontSee('Sign-in &amp; security', false); // back on the sign-in screen
    expect(auth('customer')->check())->toBeFalse();
});

// ---- Closing ------------------------------------------------------------------------------

it('closes an account with orders but keeps the orders and the number for the shop', function () {
    securityOrder('01711111111');
    $me = Customer::query()->where('phone', '01711111111')->firstOrFail();
    $me->forceFill(['password' => 'close-pass-1', 'email' => 'me@example.com', 'phone_verified_at' => now()])->save();
    app(CustomerAccounts::class)->signIn($me);

    Livewire::test(AccountSecurity::class)->set('currentPassword', 'nope')->call('closeAccount')->assertHasErrors('currentPassword');
    Livewire::test(AccountSecurity::class)->set('currentPassword', 'close-pass-1')->call('closeAccount')->assertRedirect(route('account'));

    $me->refresh();
    expect($me->password)->toBeNull()->and($me->email)->toBeNull()->and($me->name)->toBeNull()
        ->and($me->phone)->toBe('01711111111')
        ->and(Order::query()->where('customer_id', $me->id)->count())->toBe(1)
        ->and(auth('customer')->check())->toBeFalse();
});

it('removes an account without orders completely; a Google-only one confirms by typing CLOSE', function () {
    $g = Customer::query()->create(['name' => 'G', 'email' => 'g@example.com']);
    $g->forceFill(['google_id' => 'g-2'])->save();
    app(CustomerAccounts::class)->signIn($g);

    Livewire::test(AccountSecurity::class)->set('closeWord', 'nope')->call('closeAccount')->assertHasErrors('closeWord');
    Livewire::test(AccountSecurity::class)->set('closeWord', 'close')->call('closeAccount')->assertRedirect(route('account'));

    expect(Customer::query()->find($g->id))->toBeNull();
});

// ---- Password sign-in by email ------------------------------------------------------------

it('finds the right account when two old records share an email', function () {
    $a = Customer::query()->create(['phone' => '01712121212', 'email' => 'same@example.com']);
    $a->forceFill(['password' => 'pass-a-123'])->save();
    $b = Customer::query()->create(['phone' => '01713131313', 'email' => 'same@example.com']);
    $b->forceFill(['password' => 'pass-b-123'])->save();

    Livewire::test(Account::class)->call('useMethod', 'password')
        ->set('login', 'same@example.com')->set('password', 'pass-b-123')->call('passwordSignIn')->assertHasNoErrors();

    expect(auth('customer')->id())->toBe($b->id);
});

// ---- Staff on the customer page -----------------------------------------------------------

it('lets staff move a customer to a new number (lost SIM) with a reason, and sign them out everywhere', function () {
    securityOrder('01714141414');
    $customer = Customer::query()->where('phone', '01714141414')->firstOrFail();
    $customer->forceFill(['password' => 'cust-pass-1', 'remember_token' => 'old-token'])->save();

    $this->actingAs(staff(Role::Admin));
    Livewire::test(CustomerShow::class, ['customer' => $customer])
        ->set('newPhone', '01715151515')->call('changeNumber')->assertHasErrors('numberReason')
        ->set('numberReason', 'Lost SIM, checked last order')->call('changeNumber')->assertHasNoErrors();

    $customer->refresh();
    expect($customer->phone)->toBe('01715151515')
        ->and($customer->phone_verified_at)->toBeNull()
        ->and($customer->getRememberToken())->not->toBe('old-token')
        ->and(Order::query()->where('customer_id', $customer->id)->count())->toBe(1);
    $this->assertDatabaseHas('audit_logs', ['action' => 'customer.number_changed', 'auditable_id' => $customer->id]);
});

it('does not let staff without the customer permissions change a number', function () {
    $customer = Customer::query()->create(['phone' => '01716161616']);
    $this->actingAs(staff(Role::Moderator));

    Livewire::test(CustomerShow::class, ['customer' => $customer])->assertForbidden();
});
