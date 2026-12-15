<?php

use App\Domain\Customers\Models\Customer;
use App\Domain\Fraud\Models\OtpCode;
use App\Domain\Fraud\OtpException;
use App\Domain\Fraud\OtpService;
use App\Livewire\Storefront\Account;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

/*
| Customer password sign-in: wrong tries are counted per account, however the
| phone number is typed.
*/

beforeEach(function () {
    // Different spellings of the same number: 01712345678.
    $this->spellings = ['01712345678', '+8801712345678', '017-1234-5678', '8801712345678', '+880 1712-345678', '0171 234 5678', '01712-345678', '(017) 12345678'];
});

it('counts wrong passwords for one number together, however the number is typed', function () {
    Customer::query()->create(['phone' => '01712345678'])
        ->forceFill(['password' => Hash::make('secret-pass')])->save();

    $c = Livewire::test(Account::class)->call('useMethod', 'password')->assertSet('method', 'password');

    // Eight wrong tries, each with another spelling of the same number.
    foreach ($this->spellings as $login) {
        $c->set('login', $login)->set('password', 'wrong-guess')->call('passwordSignIn')
            ->assertHasErrors('login')
            ->assertDontSee('Too many tries');
    }

    // Locked now: even the right password, typed in yet another way, is refused.
    $c->set('login', '+88 01712345678')->set('password', 'secret-pass')->call('passwordSignIn')
        ->assertHasErrors('login')
        ->assertSee('Too many tries');
    expect(auth('customer')->check())->toBeFalse();

    $c->set('login', '01712345678')->set('password', 'secret-pass')->call('passwordSignIn')
        ->assertSee('Too many tries');
    expect(auth('customer')->check())->toBeFalse();
});

it('accepts the right password before the lockout', function () {
    Customer::query()->create(['phone' => '01712345678'])
        ->forceFill(['password' => Hash::make('secret-pass')])->save();

    $c = Livewire::test(Account::class)->call('useMethod', 'password');
    foreach (array_slice($this->spellings, 0, 3) as $login) {
        $c->set('login', $login)->set('password', 'wrong-guess')->call('passwordSignIn')->assertHasErrors('login');
    }
    expect(auth('customer')->check())->toBeFalse();

    $c->set('login', '017-1234-5678')->set('password', 'secret-pass')->call('passwordSignIn')->assertHasNoErrors();

    expect(auth('customer')->user()?->phone)->toBe('01712345678');
});

it('starts counting again after a successful sign-in', function () {
    Customer::query()->create(['phone' => '01712345678'])
        ->forceFill(['password' => Hash::make('secret-pass')])->save();

    $c = Livewire::test(Account::class)->call('useMethod', 'password');
    foreach (array_slice($this->spellings, 0, 6) as $login) {
        $c->set('login', $login)->set('password', 'wrong-guess')->call('passwordSignIn');
    }
    $c->set('login', '01712345678')->set('password', 'secret-pass')->call('passwordSignIn')->assertHasNoErrors();
    auth('customer')->logout();

    // Six more wrong tries would pass the limit of eight if the old count was kept.
    $c = Livewire::test(Account::class)->call('useMethod', 'password');
    foreach (array_slice($this->spellings, 0, 6) as $login) {
        $c->set('login', $login)->set('password', 'wrong-guess')->call('passwordSignIn')->assertDontSee('Too many tries');
    }
    $c->set('login', '01712345678')->set('password', 'secret-pass')->call('passwordSignIn')->assertHasNoErrors();
    expect(auth('customer')->check())->toBeTrue();
});

it('does not lock one customer out because of wrong tries on another number', function () {
    Customer::query()->create(['phone' => '01812345678'])
        ->forceFill(['password' => Hash::make('other-pass')])->save();

    $c = Livewire::test(Account::class)->call('useMethod', 'password');
    foreach ($this->spellings as $login) {
        $c->set('login', $login)->set('password', 'wrong-guess')->call('passwordSignIn');
    }

    $c->set('login', '01812345678')->set('password', 'other-pass')->call('passwordSignIn')->assertHasNoErrors();
    expect(auth('customer')->user()?->phone)->toBe('01812345678');
});

/*
| SMS codes: every wrong guess is counted and kept, five wrong guesses close the code.
*/

/** A waiting code "123456" for 01712345678. */
function securityTestOtp(string $purpose = 'checkout'): OtpCode
{
    return OtpCode::query()->forceCreate([
        'phone' => '01712345678',
        'purpose' => $purpose,
        'code_hash' => Hash::make('123456'),
        'expires_at' => now()->addMinutes(5),
    ]);
}

it('keeps the count of wrong codes after the error', function () {
    $otp = securityTestOtp();
    $service = app(OtpService::class);

    expect(fn () => $service->verify('01712345678', '000000', 'checkout'))->toThrow(OtpException::class);
    expect($otp->fresh()->attempts)->toBe(1);

    expect(fn () => $service->verify('+8801712345678', '111111', 'checkout'))->toThrow(OtpException::class);
    expect($otp->fresh()->attempts)->toBe(2)
        ->and($otp->fresh()->consumed_at)->toBeNull();
});

it('refuses the right code on the sixth try', function () {
    $otp = securityTestOtp();
    $service = app(OtpService::class);

    foreach (range(1, OtpService::MAX_ATTEMPTS) as $i) {
        expect(fn () => $service->verify('01712345678', '00000'.$i, 'checkout'))->toThrow(OtpException::class);
    }
    expect($otp->fresh()->attempts)->toBe(OtpService::MAX_ATTEMPTS);

    expect(fn () => $service->verify('01712345678', '123456', 'checkout'))->toThrow(OtpException::class);
    expect($otp->fresh()->consumed_at)->toBeNull();
});

it('accepts the right code within the limit and uses it up', function () {
    $otp = securityTestOtp();
    $service = app(OtpService::class);

    foreach (range(1, OtpService::MAX_ATTEMPTS - 1) as $i) {
        expect(fn () => $service->verify('01712345678', '00000'.$i, 'checkout'))->toThrow(OtpException::class);
    }

    $service->verify('01712345678', ' 123456 ', 'checkout');

    expect($otp->fresh()->consumed_at)->not->toBeNull()
        ->and($otp->fresh()->attempts)->toBe(OtpService::MAX_ATTEMPTS - 1);
    // A used code cannot be used again.
    expect(fn () => $service->verify('01712345678', '123456', 'checkout'))->toThrow(OtpException::class);
});

it('does not accept a code for another purpose or an expired code', function () {
    securityTestOtp('checkout');
    $service = app(OtpService::class);

    expect(fn () => $service->verify('01712345678', '123456', 'account'))->toThrow(OtpException::class);

    $this->travel(OtpService::TTL_MINUTES + 1)->minutes();
    expect(fn () => $service->verify('01712345678', '123456', 'checkout'))->toThrow(OtpException::class);
});
