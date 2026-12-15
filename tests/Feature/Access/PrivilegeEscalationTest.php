<?php

use App\Domain\Access\AccessManager;
use App\Domain\Access\Permission as P;
use App\Domain\Access\Role;
use App\Livewire\Admin\Employees\Form as EmployeeForm;
use App\Livewire\Admin\Roles\Edit as RoleEdit;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Role as RoleModel;

function access(): AccessManager
{
    return app(AccessManager::class);
}

/** A "team lead" custom role that may manage permissions but holds only a few. */
function teamLead(): User
{
    $role = RoleModel::create(['name' => 'team-lead', 'guard_name' => 'web']);
    $role->givePermissionTo([P::ManagePermissions->value, P::ManageEmployees->value, P::ManageOrders->value, P::ViewDashboard->value]);

    return tap(User::factory()->create())->assignRole('team-lead');
}

it('lets a super admin change any non-super role', function () {
    $sales = RoleModel::findByName(Role::Sales->value);

    access()->syncRolePermissions(staff(Role::SuperAdmin), $sales, [P::ManageOrders->value, P::ManageSettings->value]);

    expect($sales->fresh()->permissions->pluck('name')->all())
        ->toEqualCanonicalizing([P::ManageOrders->value, P::ManageSettings->value]);
});

it('does not let anyone edit the super admin role', function () {
    access()->syncRolePermissions(staff(Role::SuperAdmin), RoleModel::findByName(Role::SuperAdmin->value), []);
})->throws(AuthorizationException::class);

it('blocks granting a permission the actor does not have', function () {
    $lead = teamLead();

    access()->syncRolePermissions($lead, RoleModel::findByName(Role::Sales->value), [P::ManageSettings->value]);
})->throws(AuthorizationException::class, 'do not have it yourself');

it('blocks removing a permission the actor does not have', function () {
    $lead = teamLead();
    // Sales currently has ViewCustomerPhone, which the lead lacks.
    access()->syncRolePermissions($lead, RoleModel::findByName(Role::Sales->value), [P::ManageOrders->value, P::ViewDashboard->value]);
})->throws(AuthorizationException::class);

it('allows granting permissions the actor holds', function () {
    $lead = teamLead();
    $moderator = RoleModel::findByName(Role::Moderator->value);
    $before = $moderator->permissions->pluck('name')->all();

    access()->syncRolePermissions($lead, $moderator, [...$before, P::ManageOrders->value]);

    expect($moderator->fresh()->hasPermissionTo(P::ManageOrders->value))->toBeTrue();
});

it('blocks editing a role you belong to (self-elevation)', function () {
    $lead = teamLead();

    access()->syncRolePermissions($lead, RoleModel::findByName('team-lead'), [P::ManagePermissions->value]);
})->throws(AuthorizationException::class, 'role you belong to');

it('blocks changing your own roles', function () {
    $admin = staff(Role::Admin);

    access()->syncUserRoles($admin, $admin, [Role::SuperAdmin->value]);
})->throws(AuthorizationException::class, 'your own roles');

it('blocks a non-super-admin from creating super admins', function () {
    access()->syncUserRoles(staff(Role::Admin), staff(), [Role::SuperAdmin->value]);
})->throws(AuthorizationException::class, 'Only a Super Admin');

it('blocks assigning a role with permissions the actor lacks', function () {
    // Admin lacks ManagePermissions; a custom role with it cannot be assigned by Admin.
    RoleModel::create(['name' => 'auditor', 'guard_name' => 'web'])->givePermissionTo(P::ManagePermissions->value);

    access()->syncUserRoles(staff(Role::Admin), staff(), ['auditor']);
})->throws(AuthorizationException::class);

it('keeps at least one super admin', function () {
    $super = staff(Role::SuperAdmin);
    $other = staff(Role::SuperAdmin);
    $other->forceFill(['is_active' => false])->save();

    access()->syncUserRoles($other->fresh(), $super, [Role::Admin->value]);
})->throws(AuthorizationException::class);

it('rejects tampered role checkboxes in the employee form', function () {
    $admin = staff(Role::Admin);
    $target = staff(Role::Sales);

    Livewire::actingAs($admin)
        ->test(EmployeeForm::class, ['user' => $target])
        ->set('roles', [Role::SuperAdmin->value])
        ->call('save')
        ->assertHasErrors('roles');

    expect($target->fresh()->hasRole(Role::SuperAdmin->value))->toBeFalse();
});

it('rejects tampered permission checkboxes in the role editor', function () {
    $lead = teamLead();
    $sales = RoleModel::findByName(Role::Sales->value);

    Livewire::actingAs($lead)
        ->test(RoleEdit::class, ['role' => $sales])
        ->set('permissions', [...$sales->permissions->pluck('name')->all(), P::ManageSettings->value])
        ->call('save')
        ->assertHasErrors('permissions');

    expect($sales->fresh()->hasPermissionTo(P::ManageSettings->value))->toBeFalse();
});

it('does not let an admin edit a super admin account', function () {
    $super = staff(Role::SuperAdmin);

    Livewire::actingAs(staff(Role::Admin))
        ->test(EmployeeForm::class, ['user' => $super])
        ->assertForbidden();
});

it('records role changes in the audit log', function () {
    $super = staff(Role::SuperAdmin);
    $target = staff(Role::Support);
    $this->actingAs($super);

    access()->syncUserRoles($super, $target, [Role::Sales->value]);

    $this->assertDatabaseHas('audit_logs', [
        'action' => 'user.roles_updated',
        'user_id' => $super->id,
        'auditable_id' => $target->id,
    ]);
});
