<?php

use App\Domain\Access\Role;

it('shows the staff sign-in screens in the admin look with a theme switch and the credit', function (string $route) {
    $this->get(route($route))
        ->assertOk()
        ->assertSee('class="hs"', false)
        ->assertSee("localStorage.getItem('hs-theme')", false)
        ->assertSee('Switch light or dark theme')
        ->assertSee('Powered by HelloSquare');
})->with(['login', 'password.request']);

it('shows the reset password screen', function () {
    $this->get(route('password.reset', ['token' => 'abc', 'email' => 'a@b.test']))
        ->assertOk()->assertSee('Choose a new password')->assertSee('Powered by HelloSquare');
});

it('shows the confirm password screen to a signed-in staff member', function () {
    $this->actingAs(staff(Role::Admin))->get(route('password.confirm'))
        ->assertOk()->assertSee('Confirm your password');
});

it('shows the two-step check after a correct password', function () {
    $user = staff(Role::Admin);
    $user->forceFill(['two_factor_secret' => encrypt('secret'), 'two_factor_recovery_codes' => encrypt(json_encode(['a-b'])), 'two_factor_confirmed_at' => now()])->save();

    $this->post(route('login'), ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('two-factor.login'));
    $this->get(route('two-factor.login'))->assertOk()->assertSee('Two-step verification')->assertSee('Use a recovery code');
});

it('signs staff out to the admin sign-in page, not the shop', function () {
    $this->actingAs(staff(Role::Admin))
        ->post(route('logout'))
        ->assertRedirect(route('login'));

    $this->assertGuest();
    $this->get(route('login'))->assertOk();
});

it('uses floating-label boxes on the admin sign-in, keeping the old email after an error', function () {
    $this->get(route('login'))->assertOk()
        ->assertSee('<label for="email" class="fl-label">Email</label>', false)
        ->assertSee('<label for="password" class="fl-label">Password</label>', false)
        ->assertSee('name="password"', false);

    $this->from(route('login'))->post(route('login'), ['email' => 'nobody@example.com', 'password' => 'wrong-password'])
        ->assertRedirect(route('login'));
    $this->get(route('login'))->assertSee('value="nobody@example.com"', false)
        ->assertSee('aria-invalid="true" aria-describedby="email-error"', false);
});
