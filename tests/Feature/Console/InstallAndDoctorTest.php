<?php

use App\Domain\Access\Role;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

it('creates the first super admin', function () {
    $this->artisan('ecom:install', ['--name' => 'Store Owner', '--email' => 'Owner@Example.com'])
        ->expectsQuestion('Choose a strong password (min. 10 characters, letters and numbers)', 'StrongPass123')
        ->assertSuccessful();

    $owner = User::query()->where('email', 'owner@example.com')->firstOrFail();
    expect($owner->hasRole(Role::SuperAdmin->value))->toBeTrue()
        ->and($owner->is_active)->toBeTrue();
});

it('takes the super admin password from the environment for unattended installs', function () {
    putenv('ECOM_ADMIN_PASSWORD=Unattended123');
    try {
        $this->artisan('ecom:install', ['--name' => 'Owner', '--email' => 'auto@example.com'])->assertSuccessful();
    } finally {
        putenv('ECOM_ADMIN_PASSWORD');
    }

    $owner = User::query()->where('email', 'auto@example.com')->firstOrFail();
    expect(Hash::check('Unattended123', $owner->password))->toBeTrue();
});

it('refuses a weak password from the environment', function () {
    putenv('ECOM_ADMIN_PASSWORD=short');
    try {
        $this->artisan('ecom:install', ['--name' => 'Owner', '--email' => 'weak@example.com'])->assertFailed();
    } finally {
        putenv('ECOM_ADMIN_PASSWORD');
    }

    expect(User::query()->where('email', 'weak@example.com')->exists())->toBeFalse();
});

it('does not create a second super admin on re-run', function () {
    staff(Role::SuperAdmin);

    $this->artisan('ecom:install')->assertSuccessful();

    expect(User::role(Role::SuperAdmin->value)->count())->toBe(1);
});

it('reports production misconfiguration', function () {
    staff(Role::SuperAdmin);
    config(['ecom.mode' => 'production', 'app.debug' => true]);

    $this->artisan('ecom:doctor')
        ->expectsOutputToContain('APP_DEBUG is off')
        ->assertFailed();
});
