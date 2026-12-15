<?php

use App\Domain\Access\Models\AuditLog;
use App\Domain\Access\Permission;
use App\Domain\Access\Role;
use App\Livewire\Admin\Employees\Form;
use App\Livewire\Admin\Employees\Index;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

it('creates an employee with a role', function () {
    Livewire::actingAs(staff(Role::Admin))
        ->test(Form::class)
        ->set('name', 'Rahim Uddin')
        ->set('email', 'Rahim@Example.com')
        ->set('phone', '01712345678')
        ->set('password', 'secret-pass-1')
        ->set('password_confirmation', 'secret-pass-1')
        ->set('roles', [Role::Sales->value])
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('admin.employees.index'));

    $user = User::query()->where('email', 'rahim@example.com')->firstOrFail();
    expect($user->hasRole(Role::Sales->value))->toBeTrue()
        ->and(Hash::check('secret-pass-1', $user->password))->toBeTrue()
        ->and($user->is_active)->toBeTrue();

    $this->assertDatabaseHas('audit_logs', ['action' => 'user.created', 'auditable_id' => $user->id]);
});

it('validates employee input', function () {
    staff(Role::Sales, ['email' => 'taken@example.com']);

    Livewire::actingAs(staff(Role::Admin))
        ->test(Form::class)
        ->set('name', '')
        ->set('email', 'taken@example.com')
        ->set('phone', '12345')
        ->set('password', '')
        ->call('save')
        ->assertHasErrors(['name', 'email', 'phone', 'password']);
});

it('keeps the password when left empty on edit', function () {
    $target = staff(Role::Support);
    $hash = $target->password;

    Livewire::actingAs(staff(Role::Admin))
        ->test(Form::class, ['user' => $target])
        ->set('name', 'Renamed')
        ->call('save')
        ->assertHasNoErrors();

    expect($target->fresh()->name)->toBe('Renamed')
        ->and($target->fresh()->password)->toBe($hash);
});

it('deactivates and reactivates an employee', function () {
    $target = staff(Role::Support);

    Livewire::actingAs(staff(Role::Admin))->test(Index::class)->call('toggleActive', $target->id);
    expect($target->fresh()->is_active)->toBeFalse();

    Livewire::actingAs(staff(Role::Admin))->test(Index::class)->call('toggleActive', $target->id);
    expect($target->fresh()->is_active)->toBeTrue();
});

it('does not let you deactivate yourself', function () {
    $admin = staff(Role::Admin);

    Livewire::actingAs($admin)->test(Index::class)
        ->call('toggleActive', $admin->id)
        ->assertHasErrors('general');

    expect($admin->fresh()->is_active)->toBeTrue();
});

it('does not let the last super admin be deactivated', function () {
    $super = staff(Role::SuperAdmin);
    $otherSuper = staff(Role::SuperAdmin);
    $otherSuper->forceFill(['is_active' => false])->save();

    // A deactivated account can no longer open the page at all, so it cannot switch off the last one.
    Livewire::actingAs($otherSuper->fresh())->test(Index::class)->assertForbidden();

    expect($super->fresh()->is_active)->toBeTrue();
});

it('forbids employee actions without permission even when called directly', function () {
    $target = staff(Role::Support);

    Livewire::actingAs(staff(Role::Moderator))->test(Index::class)->assertForbidden();
    expect($target->fresh()->is_active)->toBeTrue();
});

it('searches employees', function () {
    staff(Role::Sales, ['name' => 'Karim Sales']);
    staff(Role::Support, ['name' => 'Jamal Support']);

    Livewire::actingAs(staff(Role::Admin))->test(Index::class)
        ->set('search', 'Karim')
        ->assertSee('Karim Sales')
        ->assertDontSee('Jamal Support');
});

it('asks for the new password twice', function () {
    Livewire::actingAs(staff(Role::Admin))
        ->test(Form::class)
        ->set('name', 'Rahim Uddin')
        ->set('email', 'rahim@example.com')
        ->set('password', 'secret-pass-1')
        ->set('password_confirmation', 'something-else-2')
        ->call('save')
        ->assertHasErrors(['password' => 'confirmed']);
});

it('lists phone, last sign in and suspended status', function () {
    staff(Role::Sales, ['name' => 'Karim Sales', 'phone' => '01712345678', 'last_login_at' => now()->subMinutes(5)]);
    $off = staff(Role::Support, ['name' => 'Jamal Support']);
    $off->forceFill(['is_active' => false])->save();

    Livewire::actingAs(staff(Role::Admin))->test(Index::class)
        ->assertSee('01712345678')
        ->assertSee('Today, ')
        ->assertSee('Suspended')
        ->assertSee('Never')
        ->set('status', 'suspended')
        ->assertSee('Jamal Support')
        ->assertDontSee('Karim Sales');
});

it('requires two-step verification for an employee and records it', function () {
    $target = staff(Role::Support);

    Livewire::actingAs(staff(Role::Admin))
        ->test(Form::class, ['user' => $target])
        ->set('twoFactorRequired', true)
        ->call('save')
        ->assertHasNoErrors();

    expect($target->fresh()->two_factor_required)->toBeTrue();
    $log = AuditLog::query()->where('action', 'user.updated')->latest('id')->firstOrFail();
    expect($log->new_values['requires_two_step'])->toBeTrue()
        ->and($log->old_values['requires_two_step'])->toBeFalse();
});

it('does not let you change your own two-step requirement', function () {
    $admin = staff(Role::Admin);
    $admin->forceFill(['two_factor_required' => true, 'two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now()])->save();

    Livewire::actingAs($admin)
        ->test(Form::class, ['user' => $admin])
        ->set('twoFactorRequired', false)
        ->call('save')
        ->assertHasNoErrors();

    expect($admin->fresh()->two_factor_required)->toBeTrue();
});

it('shows recent activity from the audit log on the edit page', function () {
    $target = staff(Role::Sales, ['last_login_at' => now(), 'last_login_ip' => '103.12.4.8']);
    AuditLog::query()->create(['user_id' => $target->id, 'action' => 'order.status_changed', 'ip' => '103.12.4.9']);

    Livewire::actingAs(staff(Role::SuperAdmin))
        ->test(Form::class, ['user' => $target])
        ->assertSee('Signed in')
        ->assertSee('103.12.4.8')
        ->assertSee('Changed order status');
});

it('hides audit activity from someone who cannot read the audit log', function () {
    $role = Spatie\Permission\Models\Role::create(['name' => 'hr', 'guard_name' => 'web']);
    $role->givePermissionTo(Permission::ManageEmployees->value);
    $hr = tap(staff())->assignRole('hr');
    $target = staff();
    AuditLog::query()->create(['user_id' => $target->id, 'action' => 'order.status_changed']);

    Livewire::actingAs($hr)
        ->test(Form::class, ['user' => $target])
        ->assertDontSee('Changed order status');
});
