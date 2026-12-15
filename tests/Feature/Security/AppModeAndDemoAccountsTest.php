<?php

use App\Actions\Fortify\UpdateUserProfileInformation;
use App\Domain\Access\Role;
use App\Domain\Settings\AppMode;
use App\Livewire\Admin\Profile;
use Database\Seeders\DemoSeeder;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/*
| App mode: only an explicit "demo" is demo. Anything else is a live shop.
*/

it('treats only an explicit demo value as demo mode', function (mixed $value) {
    config(['hellosquare.mode' => $value]);

    expect(AppMode::isDemo())->toBeTrue()
        ->and(AppMode::isProduction())->toBeFalse()
        ->and(AppMode::current())->toBe(AppMode::DEMO);
})->with([
    'lowercase' => ['demo'],
    'uppercase' => ['DEMO'],
    'mixed case' => ['Demo'],
    'with spaces' => ['  demo  '],
    'with a line break' => ["demo\n"],
]);

it('treats a missing, empty or misspelled mode as production', function (mixed $value) {
    config(['hellosquare.mode' => $value]);

    expect(AppMode::isDemo())->toBeFalse()
        ->and(AppMode::isProduction())->toBeTrue()
        ->and(AppMode::current())->toBe(AppMode::PRODUCTION);
})->with([
    'missing' => [null],
    'empty' => [''],
    'spaces only' => ['   '],
    'production' => ['production'],
    'prod' => ['prod'],
    'live' => ['live'],
    'misspelled demo' => ['demmo'],
    'demo with extra words' => ['demo mode'],
]);

it('defaults to production when APP_MODE is not set at all', function () {
    // The config file itself must not fall back to demo.
    $source = file_get_contents(config_path('hellosquare.php'));

    expect($source)->toContain("env('APP_MODE', 'production')");
});

/*
| Demo staff accounts (public password) are useless on a live shop.
*/

it('recognises demo accounts by their email domain', function () {
    $demo = staff(Role::Admin, ['email' => 'admin@'.DemoSeeder::DEMO_EMAIL_DOMAIN]);
    $shouting = staff(Role::Admin, ['email' => 'MANAGER@'.strtoupper(DemoSeeder::DEMO_EMAIL_DOMAIN)]);
    $real = staff(Role::Admin, ['email' => 'owner@example.com']);

    expect($demo->isDemoAccount())->toBeTrue()
        ->and($shouting->isDemoAccount())->toBeTrue()
        ->and($real->isDemoAccount())->toBeFalse();
});

it('does not let a demo account sign in on a live shop', function () {
    $demo = staff(Role::SuperAdmin, ['email' => 'super-admin@'.DemoSeeder::DEMO_EMAIL_DOMAIN]);
    $real = staff(Role::SuperAdmin, ['email' => 'owner@example.com']);

    config(['hellosquare.mode' => 'demo']);
    expect($demo->maySignIn())->toBeTrue()->and($real->maySignIn())->toBeTrue();

    config(['hellosquare.mode' => 'production']);
    expect($demo->maySignIn())->toBeFalse()
        ->and($real->maySignIn())->toBeTrue()
        // Even a Super Admin demo account passes no permission check on a live shop.
        ->and($demo->can('dashboard.view'))->toBeFalse()
        ->and($real->can('dashboard.view'))->toBeTrue();
});

it('signs out a demo account that is still signed in when the shop goes live', function () {
    $demo = staff(Role::Admin, ['email' => 'admin@'.DemoSeeder::DEMO_EMAIL_DOMAIN]);
    $this->actingAs($demo)->get(adminUrl())->assertOk();

    config(['hellosquare.mode' => 'production']);

    $this->actingAs($demo->fresh())->get(adminUrl())->assertRedirect(route('login'));
    $this->assertGuest();
});

it('keeps a real staff account signed in on a live shop', function () {
    config(['hellosquare.mode' => 'production']);

    $this->actingAs(staff(Role::Admin, ['email' => 'owner@example.com']))->get(adminUrl())->assertOk();
    $this->assertAuthenticated();
});

it('does not let a demo account change its email on the profile page', function () {
    $demo = staff(Role::Admin, ['email' => 'admin@'.DemoSeeder::DEMO_EMAIL_DOMAIN]);

    Livewire::actingAs($demo)->test(Profile::class)
        ->set('email', 'attacker@example.com')
        ->call('saveProfile')
        ->assertHasErrors('email');

    expect($demo->fresh()->email)->toBe('admin@'.DemoSeeder::DEMO_EMAIL_DOMAIN);
});

it('still lets a demo account change its name, and a real account change its email', function () {
    $demo = staff(Role::Admin, ['email' => 'admin@'.DemoSeeder::DEMO_EMAIL_DOMAIN]);
    Livewire::actingAs($demo)->test(Profile::class)
        ->set('name', 'Demo Owner')
        ->call('saveProfile')
        ->assertHasNoErrors();
    expect($demo->fresh()->name)->toBe('Demo Owner');

    $real = staff(Role::Admin, ['email' => 'owner@example.com']);
    Livewire::actingAs($real)->test(Profile::class)
        ->set('email', 'new-owner@example.com')
        ->set('emailPassword', 'password') // changing the sign-in email needs the password
        ->call('saveProfile')
        ->assertHasNoErrors();
    expect($real->fresh()->email)->toBe('new-owner@example.com');
});

it('does not let a demo account change its email through the Fortify profile action', function () {
    $demo = staff(Role::Admin, ['email' => 'admin@'.DemoSeeder::DEMO_EMAIL_DOMAIN]);
    $action = app(UpdateUserProfileInformation::class);

    expect(fn () => $action->update($demo, ['name' => 'Demo', 'email' => 'attacker@example.com']))
        ->toThrow(ValidationException::class);
    expect($demo->fresh()->email)->toBe('admin@'.DemoSeeder::DEMO_EMAIL_DOMAIN);

    // Keeping the same address (for example to change only the name) is allowed.
    $action->update($demo, ['name' => 'Renamed Demo', 'email' => 'admin@'.DemoSeeder::DEMO_EMAIL_DOMAIN]);
    expect($demo->fresh()->name)->toBe('Renamed Demo')
        ->and($demo->fresh()->email)->toBe('admin@'.DemoSeeder::DEMO_EMAIL_DOMAIN);
});
