<?php

use App\Domain\Access\Permission as P;
use App\Domain\Access\PermissionGrid;
use App\Domain\Access\Permissions;
use App\Domain\Access\Role;
use App\Livewire\Admin\Roles\Edit;
use App\Livewire\Admin\Roles\Index;
use Livewire\Livewire;
use Spatie\Permission\Models\Role as RoleModel;

it('places every permission exactly once in the grid or under Other', function () {
    foreach (['restaurant', 'riders', 'wholesale', 'due'] as $module) {
        settings()->set('modules.'.$module, true);
    }
    settings()->set('modules.counter', true);
    $placed = [];
    foreach (PermissionGrid::sections() as $rows) {
        foreach ($rows as $cells) {
            expect(array_diff(array_keys($cells), array_keys(PermissionGrid::COLUMNS)))->toBe([]);
            foreach ($cells as $permission) {
                $placed[] = $permission->value;
            }
        }
    }
    foreach (PermissionGrid::other() as $permission) {
        $placed[] = $permission->value;
    }

    sort($placed);
    $all = Permissions::values();
    sort($all);
    expect($placed)->toBe($all);
});

it('hides the permissions of a part of the shop that is switched off', function () {
    $shown = fn () => collect(PermissionGrid::sections())->flatten()->merge(PermissionGrid::other())->map(fn ($p) => $p->value)->all();
    expect($shown())->not->toContain(P::SellAtCounter->value);
    settings()->set('modules.counter', true);
    expect($shown())->toContain(P::SellAtCounter->value);
});

it('shows description, member count and permission count on the roles list', function () {
    staff(Role::Sales);
    staff(Role::Sales);

    Livewire::actingAs(staff(Role::SuperAdmin))->test(Index::class)
        ->assertSee('Takes and handles orders and customers.')
        ->assertSee('2 members')
        ->assertSee(RoleModel::findByName(Role::Sales->value)->permissions()->count().' permissions')
        ->assertSee('There are '.Permissions::count().' permissions in all.');
});

it('creates a custom role with a description', function () {
    Livewire::actingAs(staff(Role::SuperAdmin))->test(Index::class)
        ->set('newRole', 'Packing Staff')
        ->set('newDescription', 'Packs confirmed orders')
        ->call('createRole')
        ->assertHasNoErrors();

    $role = RoleModel::findByName('packing-staff');
    expect($role->description)->toBe('Packs confirmed orders');
    $this->assertDatabaseHas('audit_logs', ['action' => 'role.created', 'auditable_id' => $role->id]);
});

it('saves the description and grid permissions through the access manager', function () {
    $role = RoleModel::create(['name' => 'packers', 'guard_name' => 'web']);

    Livewire::actingAs(staff(Role::SuperAdmin))->test(Edit::class, ['role' => $role])
        ->assertSee('Other permissions')
        ->set('description', 'Packs orders')
        ->set('permissions', [P::ManageOrders->value, P::UpdateOrderStatus->value])
        ->call('save')
        ->assertHasNoErrors();

    $role->refresh();
    expect($role->description)->toBe('Packs orders')
        ->and($role->permissions->pluck('name')->sort()->values()->all())->toBe([P::ManageOrders->value, P::UpdateOrderStatus->value]);
    $this->assertDatabaseHas('audit_logs', ['action' => 'role.updated', 'auditable_id' => $role->id]);
    $this->assertDatabaseHas('audit_logs', ['action' => 'role.permissions_updated', 'auditable_id' => $role->id]);
});

it('select all only ticks permissions the editor holds', function () {
    $lead = RoleModel::create(['name' => 'lead', 'guard_name' => 'web']);
    $lead->givePermissionTo([P::ManagePermissions->value, P::ManageOrders->value]);
    $actor = tap(staff())->assignRole('lead');
    $target = RoleModel::create(['name' => 'helpers', 'guard_name' => 'web']);

    $c = Livewire::actingAs($actor)->test(Edit::class, ['role' => $target])->call('selectAll');
    expect($c->get('permissions'))->toEqualCanonicalizing([P::ManagePermissions->value, P::ManageOrders->value]);

    $c->call('save')->assertHasNoErrors();
    expect($target->fresh()->permissions->pluck('name')->all())->toEqualCanonicalizing([P::ManagePermissions->value, P::ManageOrders->value]);
});

it('does not let a member change the description of their own role', function () {
    $lead = RoleModel::create(['name' => 'lead', 'guard_name' => 'web']);
    $lead->givePermissionTo([P::ManagePermissions->value]);
    $actor = tap(staff())->assignRole('lead');

    Livewire::actingAs($actor)->test(Edit::class, ['role' => $lead])
        ->set('description', 'I am in charge')
        ->call('save')
        ->assertHasErrors('permissions');

    expect($lead->fresh()->description)->toBeNull();
});
