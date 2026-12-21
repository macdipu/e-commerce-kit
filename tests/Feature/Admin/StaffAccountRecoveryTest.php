<?php

use App\Domain\Access\Role;
use App\Livewire\Admin\Employees\Form;
use App\Livewire\Admin\Profile;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Livewire\Livewire;

function withTwoStep(User $user): User
{
    $user->forceFill([
        'two_factor_secret' => encrypt('secret'),
        'two_factor_recovery_codes' => encrypt(json_encode(['a-b'])),
        'two_factor_confirmed_at' => now(),
        'remember_token' => 'old-token',
    ])->save();

    return $user;
}

// ---- Own profile --------------------------------------------------------------------------

it('signs other devices out when staff change their own password', function () {
    $me = staff(Role::Admin, ['remember_token' => 'old-token']);

    Livewire::actingAs($me)->test(Profile::class)
        ->set('current_password', 'password')->set('password', 'new-Secret-123')->set('password_confirmation', 'new-Secret-123')
        ->call('changePassword')->assertHasNoErrors();

    expect($me->fresh()->getRememberToken())->not->toBe('old-token');
});

it('asks for the password before staff change their sign-in email', function () {
    $me = staff(Role::Admin, ['email' => 'me@example.com']);

    Livewire::actingAs($me)->test(Profile::class)
        ->set('email', 'new@example.com')->call('saveProfile')->assertHasErrors('emailPassword')
        ->set('emailPassword', 'wrong')->call('saveProfile')->assertHasErrors('emailPassword');
    expect($me->fresh()->email)->toBe('me@example.com');

    Livewire::actingAs($me)->test(Profile::class)
        ->set('email', 'new@example.com')->set('emailPassword', 'password')->call('saveProfile')->assertHasNoErrors();
    expect($me->fresh()->email)->toBe('new@example.com');

    // other details still save without the password
    Livewire::actingAs($me->fresh())->test(Profile::class)->set('name', 'New Name')->call('saveProfile')->assertHasNoErrors();
    expect($me->fresh()->name)->toBe('New Name');
});

// ---- Someone else's account ---------------------------------------------------------------

it('signs an employee out everywhere when an admin sets a new password for them', function () {
    $employee = staff(Role::Sales, ['remember_token' => 'old-token']);

    Livewire::actingAs(staff(Role::Admin))->test(Form::class, ['user' => $employee])
        ->set('password', 'reset-Pass-123')->set('password_confirmation', 'reset-Pass-123')
        ->call('save')->assertHasNoErrors();

    expect(Hash::check('reset-Pass-123', $employee->fresh()->password))->toBeTrue()
        ->and($employee->fresh()->getRememberToken())->not->toBe('old-token');
});

it('resets an employee\'s two-step verification only with the admin\'s own password', function () {
    $employee = withTwoStep(staff(Role::Sales, ['two_factor_required' => true]));
    $admin = staff(Role::Admin);

    Livewire::actingAs($admin)->test(Form::class, ['user' => $employee])
        ->assertSee('Reset two-step')
        ->set('resetPassword', 'wrong')->call('resetTwoFactor')->assertHasErrors('resetPassword');
    expect($employee->fresh()->two_factor_secret)->not->toBeNull();

    Livewire::actingAs($admin)->test(Form::class, ['user' => $employee])
        ->set('resetPassword', 'password')->call('resetTwoFactor')->assertHasNoErrors();

    $employee->refresh();
    expect($employee->two_factor_secret)->toBeNull()
        ->and($employee->two_factor_confirmed_at)->toBeNull()
        ->and($employee->getRememberToken())->not->toBe('old-token')
        ->and($employee->two_factor_required)->toBeTrue() // asked to set it up again
        ->and($employee->mustSetUpTwoFactor())->toBeTrue();
    $this->assertDatabaseHas('audit_logs', ['action' => 'user.two_factor_reset', 'auditable_id' => $employee->id]);
});

it('does not let an admin reset a Super Admin\'s two-step', function () {
    $owner = withTwoStep(staff(Role::SuperAdmin));

    Livewire::actingAs(staff(Role::Admin))->test(Form::class, ['user' => $owner])->assertForbidden();
});

// ---- Forgot password by email -------------------------------------------------------------

it('signs staff out everywhere after a password reset by email link', function () {
    $user = staff(Role::Admin, ['email' => 'reset@example.com', 'remember_token' => 'old-token']);
    $token = Password::broker()->createToken($user);

    $this->post(route('password.update'), ['token' => $token, 'email' => 'reset@example.com', 'password' => 'brand-New-123', 'password_confirmation' => 'brand-New-123'])
        ->assertSessionHasNoErrors();

    expect(Hash::check('brand-New-123', $user->fresh()->password))->toBeTrue()
        ->and($user->fresh()->getRememberToken())->not->toBe('old-token');
});

it('warns on the forgot-password page when the shop cannot send emails', function () {
    config(['mail.default' => 'log']);
    $this->get(route('password.request'))->assertOk()->assertSee('This shop cannot send emails yet');

    config(['mail.default' => 'smtp']);
    $this->get(route('password.request'))->assertOk()->assertDontSee('This shop cannot send emails yet');
});

// ---- Server rescue command ----------------------------------------------------------------

it('rescues a locked-out owner from the server: new password, two-step off, switched back on', function () {
    $owner = withTwoStep(staff(Role::SuperAdmin, ['email' => 'owner@example.com']));
    $owner->forceFill(['is_active' => false])->save();

    $this->artisan('hellosquare:rescue-admin', ['email' => 'owner@example.com', '--generate' => true, '--reset-two-step' => true, '--activate' => true, '--no-interaction' => true])
        ->expectsOutputToContain('New password (shown only now')
        ->expectsOutputToContain('Signed out on every device')
        ->assertSuccessful();

    $owner->refresh();
    expect(Hash::check('password', $owner->password))->toBeFalse()
        ->and($owner->two_factor_secret)->toBeNull()
        ->and($owner->is_active)->toBeTrue()
        ->and($owner->getRememberToken())->not->toBe('old-token');
    $this->assertDatabaseHas('audit_logs', ['action' => 'user.rescued', 'auditable_id' => $owner->id]);
});

it('takes the new password from the environment, never from an option, and checks it is strong', function () {
    $owner = staff(Role::SuperAdmin, ['email' => 'owner@example.com']);

    putenv('HELLOSQUARE_ADMIN_PASSWORD=weak');
    $this->artisan('hellosquare:rescue-admin', ['email' => 'owner@example.com', '--no-interaction' => true])->assertFailed();
    expect(Hash::check('password', $owner->fresh()->password))->toBeTrue();

    putenv('HELLOSQUARE_ADMIN_PASSWORD=Strong-enough-123');
    $this->artisan('hellosquare:rescue-admin', ['email' => 'owner@example.com', '--no-interaction' => true])->assertSuccessful();
    putenv('HELLOSQUARE_ADMIN_PASSWORD');
    expect(Hash::check('Strong-enough-123', $owner->fresh()->password))->toBeTrue();
});

it('lists the Super Admins when the email is unknown or left out', function () {
    staff(Role::SuperAdmin, ['email' => 'boss@example.com']);

    $this->artisan('hellosquare:rescue-admin', ['--no-interaction' => true])
        ->expectsOutputToContain('Super Admins on this shop')->assertFailed();
    $this->artisan('hellosquare:rescue-admin', ['email' => 'nobody@example.com', '--generate' => true, '--no-interaction' => true])
        ->expectsOutputToContain('No staff account signs in with nobody@example.com')->assertFailed();
});

it('asks for the password on the Fortify profile route too', function () {
    $me = staff(Role::Admin, ['email' => 'me@example.com']);

    $this->actingAs($me)->put(route('user-profile-information.update'), ['name' => 'Me', 'email' => 'other@example.com'])
        ->assertSessionHasErrors('current_password');
    expect($me->fresh()->email)->toBe('me@example.com');

    $this->actingAs($me)->put(route('user-profile-information.update'), ['name' => 'Me', 'email' => 'other@example.com', 'current_password' => 'password']);
    expect($me->fresh()->email)->toBe('other@example.com');
});

// ---- Forgot password: no hints, no flooding -----------------------------------------------

it('ADM-125 answers a reset-link request the same way for a known and an unknown email', function () {
    Notification::fake();
    $user = staff(Role::Admin, ['email' => 'real@example.com']);

    $known = $this->from(route('password.request'))->post(route('password.email'), ['email' => 'real@example.com']);
    $unknown = $this->from(route('password.request'))->post(route('password.email'), ['email' => 'nobody@example.com']);

    $known->assertSessionHasNoErrors()->assertSessionHas('status');
    $unknown->assertSessionHasNoErrors()->assertSessionHas('status');
    expect(session('status'))->toBe(__(Password::RESET_LINK_SENT));
    Notification::assertSentTo($user, ResetPassword::class);
    Notification::assertCount(1);
});

it('ADM-126 limits how many reset links one connection can ask for', function () {
    Notification::fake();
    foreach (range(1, 5) as $i) {
        staff(Role::Sales, ['email' => "staff{$i}@example.com"]);
        $this->post(route('password.email'), ['email' => "staff{$i}@example.com"]);
    }
    staff(Role::Sales, ['email' => 'staff6@example.com']);

    // The sixth request in a short time looks the same to the visitor, but sends nothing.
    $this->post(route('password.email'), ['email' => 'staff6@example.com'])->assertSessionHas('status');

    Notification::assertCount(5);
});
