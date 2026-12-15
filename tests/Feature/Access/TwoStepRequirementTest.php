<?php

use App\Domain\Access\Role;
use App\Livewire\Admin\Profile;
use Livewire\Livewire;

it('sends a staff member who must use two-step verification to their profile first', function () {
    $user = staff(Role::Admin, ['two_factor_required' => true]);
    $user->forceFill(['two_factor_required' => true])->save();

    $this->actingAs($user)->get(adminUrl())->assertRedirect(route('admin.profile'));
    $this->actingAs($user)->get(adminUrl('employees'))->assertRedirect(route('admin.profile'));
    $this->actingAs($user)->get(adminUrl('profile'))->assertOk()->assertSee('Two-step verification needed');
});

it('also refuses background (Livewire/JSON) requests until two-step verification is on', function () {
    $user = staff(Role::Admin);
    $user->forceFill(['two_factor_required' => true])->save();

    $this->actingAs($user)->getJson(adminUrl('employees'))->assertForbidden();
});

it('lets them in once two-step verification is confirmed', function () {
    $user = staff(Role::Admin);
    $user->forceFill(['two_factor_required' => true, 'two_factor_secret' => encrypt('secret'), 'two_factor_confirmed_at' => now()])->save();

    $this->actingAs($user)->get(adminUrl())->assertOk();
});

it('does not let a required two-step verification be turned off', function () {
    $user = staff(Role::Admin);
    $user->forceFill(['two_factor_required' => true, 'two_factor_secret' => encrypt('secret'), 'two_factor_confirmed_at' => now()])->save();

    Livewire::actingAs($user)->test(Profile::class)
        ->set('twoFactorPassword', 'password')
        ->call('disableTwoFactor')
        ->assertHasErrors('twoFactorPassword');

    expect($user->fresh()->two_factor_confirmed_at)->not->toBeNull();
});
