<?php

use App\Domain\Access\Role;
use App\Domain\Customers\Models\Customer;
use App\Livewire\Admin\Settings\CustomerSignIn;
use App\Livewire\Storefront\Account;
use App\Livewire\Storefront\ForgotPassword;
use App\Livewire\Storefront\Register;
use Illuminate\Support\Facades\Hash;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use Livewire\Livewire;

/** Turn on Google sign-in with test keys. */
function enableGoogle(): void
{
    settings()->setMany('accounts', ['google' => true, 'google_client_id' => '123-abc.apps.googleusercontent.com']);
    settings()->set('accounts.google_client_secret', 'GOCSPX-test', secret: true);
}

function fakeGoogleUser(string $id, ?string $email = 'rahim@example.com', ?string $name = 'Rahim'): void
{
    $provider = Mockery::mock(Provider::class);
    $provider->shouldReceive('user')->andReturn((new GoogleUser)->map(['id' => $id, 'name' => $name, 'email' => $email]));
    Socialite::shouldReceive('driver')->with('google')->andReturn($provider);
}

it('shows the simple sign-in page with an SMS code by default', function () {
    $this->get('/account')->assertOk()
        ->assertSee('Sign in')->assertSee('Send code')->assertSee('Create an account')
        ->assertDontSee('Continue with Google');
});

it('signs a shopper in with an SMS code and makes the account', function () {
    $c = Livewire::test(Account::class)
        ->set('phone', '01712345678')->call('sendCode')
        ->assertSet('stage', 'code');
    $code = $c->get('demoCode');

    $c->set('code', '000000')->call('verify')->assertHasErrors('code');
    $c->set('code', $code)->call('verify')->assertHasNoErrors();

    $customer = Customer::query()->where('phone', '01712345678')->firstOrFail();
    expect(auth('customer')->id())->toBe($customer->id)
        ->and($customer->phone_verified_at)->not->toBeNull();
});

it('signs in with a password and slows down guessing', function () {
    Customer::query()->create(['phone' => '01712345678', 'email' => 'mina@example.com'])
        ->forceFill(['password' => Hash::make('secret-pass')])->save();

    $c = Livewire::test(Account::class)->call('useMethod', 'password')->assertSet('method', 'password');
    $c->set('login', 'MINA@example.com')->set('password', 'wrong')->call('passwordSignIn')->assertHasErrors('login');
    expect(auth('customer')->check())->toBeFalse();

    $c->set('login', '+8801712345678')->set('password', 'secret-pass')->call('passwordSignIn')->assertHasNoErrors();
    expect(auth('customer')->user()?->phone)->toBe('01712345678');

    auth('customer')->logout();
    $c = Livewire::test(Account::class)->call('useMethod', 'password');
    foreach (range(1, 8) as $i) { // 8 wrong tries per account are allowed
        $c->set('login', 'nobody@example.com')->set('password', 'x')->call('passwordSignIn');
    }
    $c->set('login', 'nobody@example.com')->set('password', 'x')->call('passwordSignIn')
        ->assertSee('Too many tries');
});

it('creates a password account only after the number is confirmed', function () {
    $c = Livewire::test(Register::class)
        ->set('name', 'Karim')->set('phone', '01812345678')->set('password', 'my-new-pass')
        ->call('start')->assertHasNoErrors();
    expect(Customer::query()->count())->toBe(0);

    $c->set('code', $c->get('demoCode'))->call('verify')->assertRedirect(route('account'));
    $customer = Customer::query()->where('phone', '01812345678')->firstOrFail();
    expect($customer->name)->toBe('Karim')
        ->and(Hash::check('my-new-pass', (string) $customer->password))->toBeTrue()
        ->and(auth('customer')->id())->toBe($customer->id);
});

it('refuses to register a number that already has a password', function () {
    Customer::query()->create(['phone' => '01812345678'])->forceFill(['password' => Hash::make('x-x-x-x-x')])->save();

    Livewire::test(Register::class)
        ->set('name', 'Karim')->set('phone', '01812345678')->set('password', 'my-new-pass')
        ->call('start')->assertHasErrors('phone');
});

it('resets a forgotten password with an SMS code', function () {
    $customer = Customer::query()->create(['phone' => '01912345678']);
    $customer->forceFill(['password' => Hash::make('old-password')])->save();

    $c = Livewire::test(ForgotPassword::class)->set('phone', '01912345678')->call('sendCode');
    $c->set('code', $c->get('demoCode'))->set('password', 'brand-new-pass')->call('saveNewPassword')
        ->assertRedirect(route('account'));

    expect(Hash::check('brand-new-pass', (string) $customer->fresh()?->password))->toBeTrue();
});

it('signs in with Google and keeps the same account next time', function () {
    enableGoogle();
    fakeGoogleUser('g-111');

    $this->get('/account/google/callback')->assertRedirect(route('account'));
    $customer = Customer::query()->where('google_id', 'g-111')->firstOrFail();
    expect($customer->email)->toBe('rahim@example.com')->and($customer->phone)->toBeNull();

    auth('customer')->logout();
    $this->get('/account/google/callback');
    expect(Customer::query()->count())->toBe(1)->and(auth('customer')->id())->toBe($customer->id);
});

it('hides Google until it is switched on with keys', function () {
    $this->get('/account/google')->assertNotFound();
    enableGoogle();
    $this->get('/account')->assertSee('Continue with Google');
});

it('moves a Google sign-in onto the shopper who already ordered with that number', function () {
    $old = Customer::query()->create(['phone' => '01712345678', 'name' => 'Old name']);
    $google = Customer::query()->create(['email' => 'rahim@example.com']);
    $google->forceFill(['google_id' => 'g-222'])->save();
    auth('customer')->login($google);

    $c = Livewire::test(Account::class)->set('phone', '01712345678')->call('sendCode');
    $c->set('code', $c->get('demoCode'))->call('verify')->assertHasNoErrors();

    expect($old->fresh()?->google_id)->toBe('g-222')
        ->and($old->fresh()?->email)->toBe('rahim@example.com')
        ->and(Customer::query()->find($google->id))->toBeNull()
        ->and(auth('customer')->id())->toBe($old->id);
});

it('offers only the ways the shop owner switched on', function () {
    settings()->setMany('accounts', ['sms_code' => false, 'password' => true]);
    $this->get('/account')->assertOk()->assertSee('Mobile number or email')->assertDontSee('Send code');
    Livewire::test(Account::class)->call('useMethod', 'code')->assertSet('method', 'password');

    settings()->setMany('accounts', ['sms_code' => false, 'password' => false]);
    $this->get('/account')->assertSee('Signing in is not available right now');
});

it('hides code sign-in and new accounts while SMS is not set up', function () {
    settings()->set('sms.driver', 'providers'); // real sending, but no provider added yet
    $this->get('/account')->assertOk()->assertDontSee('Send code')->assertDontSee('Create an account');
    $this->get('/account/register')->assertOk()->assertDontSee('wire:submit="start"', false);
});

it('signs a shopper out', function () {
    $customer = Customer::query()->create(['phone' => '01712345678']);
    $this->actingAs($customer, 'customer')->post('/account/logout')->assertRedirect(route('account'));
    $this->assertGuest('customer');
});

it('lets the owner choose the sign-in methods in admin', function () {
    Livewire::actingAs(staff(Role::Admin))->test(CustomerSignIn::class)
        ->set('smsCode', false)->set('password', false)->set('google', false)
        ->call('save')->assertHasErrors('smsCode')
        ->set('google', true)->set('googleClientId', 'not-a-client-id')
        ->call('save')->assertHasErrors('googleClientId')
        ->set('googleClientId', '123-abc.apps.googleusercontent.com')->set('googleClientSecret', 'GOCSPX-secret')
        ->call('save')->assertHasNoErrors();

    expect(settings('accounts.google'))->toBeTrue()
        ->and(settings('accounts.google_client_secret'))->toBe('GOCSPX-secret')
        ->and(settings('accounts.password'))->toBeFalse();
});

it('keeps the sign-in settings away from staff without the permission', function () {
    $this->actingAs(staff(Role::Sales))->get(adminUrl('settings/customer-sign-in'))->assertForbidden();
});

it('uses floating-label boxes with a show/hide eye on the shop sign-in', function () {
    Livewire::test(Account::class)->call('useMethod', 'password')
        ->assertSeeHtml('class="fl-input"')
        ->assertSeeHtml('<label for="acc-login" class="fl-label">')
        ->assertSeeHtml('id="acc-password" type="password"')
        ->assertSeeHtml('aria-label="Clear"');

    Livewire::test(Account::class)->call('useMethod', 'password')->call('passwordSignIn')
        ->assertSeeHtml('aria-describedby="acc-login-error"');
});
