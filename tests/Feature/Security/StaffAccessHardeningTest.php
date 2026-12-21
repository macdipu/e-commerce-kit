<?php

use App\Domain\Access\AccessManager;
use App\Domain\Access\Permission as P;
use App\Domain\Access\Role;
use App\Http\Middleware\EnsureStaffIsActive;
use App\Livewire\Admin\Employees\Form as EmployeeForm;
use App\Livewire\Admin\Employees\Index as EmployeeIndex;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

/*
| Deactivated staff pass no permission check, on page loads and on Livewire requests.
*/

it('denies every permission check for a deactivated account, even a super admin', function () {
    $gone = User::factory()->inactive()->create();
    $gone->assignRole(Role::SuperAdmin->value);

    expect($gone->can(P::ViewDashboard->value))->toBeFalse()
        ->and($gone->can(P::ManageSettings->value))->toBeFalse()
        ->and($gone->can(P::ManageEmployees->value))->toBeFalse()
        ->and(Gate::forUser($gone)->allows(P::ManageOrders->value))->toBeFalse();
});

it('denies a deactivated account that holds a permission directly', function () {
    $gone = User::factory()->inactive()->create();
    $gone->givePermissionTo(P::ManageOrders->value);

    expect($gone->can(P::ManageOrders->value))->toBeFalse();
});

it('still lets active staff through', function () {
    expect(staff(Role::SuperAdmin)->can(P::ManageSettings->value))->toBeTrue()
        ->and(staff(Role::Sales)->can(P::ManageOrders->value))->toBeTrue()
        ->and(staff(Role::Sales)->can(P::ManageSettings->value))->toBeFalse();
});

it('stops allowing a staff member the moment they are deactivated', function () {
    $user = staff(Role::Admin);
    expect($user->can(P::ViewDashboard->value))->toBeTrue();

    $user->forceFill(['is_active' => false])->save();

    expect($user->fresh()->can(P::ViewDashboard->value))->toBeFalse();
});

it('checks the active-employee rule on Livewire update requests too', function () {
    expect(Livewire::getPersistentMiddleware())->toContain(EnsureStaffIsActive::class);
});

it('refuses a Livewire page for a deactivated account', function () {
    $gone = User::factory()->inactive()->create();
    $gone->assignRole(Role::SuperAdmin->value);

    Livewire::actingAs($gone)->test(EmployeeIndex::class)->assertForbidden();
});

/*
| Managing an employee = being able to sign in as them (email, password), so the
| employee may not hold any permission the manager lacks.
*/

it('does not let an employee manager manage someone with permissions they lack', function () {
    $hr = tap(staff())->givePermissionTo(P::ManageEmployees->value);
    $sales = staff(Role::Sales);
    $admin = staff(Role::Admin);

    $access = app(AccessManager::class);

    expect($access->canManageUser($hr, $sales))->toBeFalse()
        ->and($access->canManageUser($hr, $admin))->toBeFalse()
        ->and($access->canManageUser($hr, staff(Role::SuperAdmin)))->toBeFalse();
});

it('lets an employee manager manage someone whose permissions are a subset of theirs', function () {
    $hr = tap(staff())->givePermissionTo([P::ManageEmployees->value, P::ManageOrders->value, P::ViewDashboard->value]);
    $noAccess = staff();
    $subset = tap(staff())->givePermissionTo(P::ManageOrders->value);
    $same = tap(staff())->givePermissionTo([P::ManageEmployees->value, P::ManageOrders->value, P::ViewDashboard->value]);
    $more = tap(staff())->givePermissionTo([P::ManageOrders->value, P::ManageSettings->value]);

    $access = app(AccessManager::class);

    expect($access->canManageUser($hr, $noAccess))->toBeTrue()
        ->and($access->canManageUser($hr, $subset))->toBeTrue()
        ->and($access->canManageUser($hr, $same))->toBeTrue()
        ->and($access->canManageUser($hr, $more))->toBeFalse();
});

it('lets a super admin manage anyone, and nobody without the employees permission', function () {
    $super = staff(Role::SuperAdmin);
    $access = app(AccessManager::class);

    expect($access->canManageUser($super, staff(Role::Admin)))->toBeTrue()
        ->and($access->canManageUser($super, staff(Role::Sales)))->toBeTrue()
        ->and($access->canManageUser($super, staff(Role::SuperAdmin)))->toBeTrue()
        ->and($access->canManageUser($super, staff()))->toBeTrue()
        // Sales has no "manage employees" permission at all.
        ->and($access->canManageUser(staff(Role::Sales), staff()))->toBeFalse();
});

it('blocks the employee form for a target with permissions the manager lacks', function () {
    $hr = tap(staff())->givePermissionTo(P::ManageEmployees->value);
    $sales = staff(Role::Sales, ['email' => 'sales@example.com']);
    $oldHash = $sales->password;

    // Opening the edit page (where email and password can be changed) is refused.
    Livewire::actingAs($hr)->test(EmployeeForm::class, ['user' => $sales])->assertForbidden();

    $fresh = $sales->fresh();
    expect($fresh->email)->toBe('sales@example.com')
        ->and($fresh->password)->toBe($oldHash)
        ->and(Hash::check('password', $fresh->password))->toBeTrue();
});

it('blocks deactivating a target with permissions the manager lacks', function () {
    $hr = tap(staff())->givePermissionTo(P::ManageEmployees->value);
    $sales = staff(Role::Sales);

    Livewire::actingAs($hr)->test(EmployeeIndex::class)
        ->call('toggleActive', $sales->id)
        ->assertForbidden();

    expect($sales->fresh()->is_active)->toBeTrue();
});

it('lets the manager open the form and deactivate a target with no extra permissions', function () {
    $hr = tap(staff())->givePermissionTo(P::ManageEmployees->value);
    $plain = staff();

    Livewire::actingAs($hr)->test(EmployeeForm::class, ['user' => $plain])->assertOk();

    Livewire::actingAs($hr)->test(EmployeeIndex::class)
        ->call('toggleActive', $plain->id)
        ->assertHasNoErrors();

    expect($plain->fresh()->is_active)->toBeFalse();
});

it('ADM-140 does not let staff change their own e-mail or password from the employee form', function () {
    $admin = staff(Role::Admin);
    $oldHash = $admin->password;

    Livewire::actingAs($admin)->test(EmployeeForm::class, ['user' => $admin])
        ->set('password', 'A-new-password-91')->set('password_confirmation', 'A-new-password-91')
        ->call('save')->assertHasErrors('password');

    Livewire::actingAs($admin)->test(EmployeeForm::class, ['user' => $admin])
        ->set('email', 'somebody-else@example.com')
        ->call('save')->assertHasErrors('email');

    expect($admin->fresh()->password)->toBe($oldHash)
        ->and($admin->fresh()->email)->toBe($admin->email);

    // Their name can still be corrected there.
    Livewire::actingAs($admin)->test(EmployeeForm::class, ['user' => $admin])
        ->set('name', 'New Name')->call('save')->assertHasNoErrors();
    expect($admin->fresh()->name)->toBe('New Name');
});
