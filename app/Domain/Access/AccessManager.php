<?php

namespace App\Domain\Access;

use App\Addons\Hooks;
use App\Domain\Access\Permission as P;
use App\Domain\Access\Role as R;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\Models\Role as RoleModel;
use Spatie\Permission\PermissionRegistrar;

/**
 * Every change to roles and permissions goes through this class so the
 * "no privilege escalation" rules are enforced in one place (brief §8):
 *
 *  - You can only grant or revoke permissions you hold yourself.
 *  - You cannot change your own roles or a role you belong to.
 *  - Only a Super Admin can touch the Super Admin role or Super Admin users.
 */
class AccessManager
{
    public function __construct(private AuditLogger $audit) {}

    /** Create missing permissions/roles. Never removes admin-granted permissions. */
    public function syncCatalogue(): void
    {
        DB::transaction(function () {
            foreach (P::cases() as $permission) {
                PermissionModel::findOrCreate($permission->value, 'web');
            }
            // Add-on permissions: Super Admin always; the add-on's default roles once, when it is first installed.
            $fresh = [];
            foreach (app(Hooks::class)->permissions() as $permission) {
                if (PermissionModel::findOrCreate($permission->value, 'web')->wasRecentlyCreated) {
                    $fresh[] = $permission;
                }
            }
            foreach (R::cases() as $role) {
                $model = RoleModel::findOrCreate($role->value, 'web');
                if ($model->wasRecentlyCreated || $role === R::SuperAdmin) {
                    $model->givePermissionTo(array_map(fn (P $p) => $p->value, $role->defaultPermissions()));
                }
                $addonPermissions = $role === R::SuperAdmin
                    ? array_keys(app(Hooks::class)->permissions())
                    : array_map(fn ($p) => $p->value, array_filter($fresh, fn ($p) => in_array($role, $p->defaultRoles, true)));
                if ($addonPermissions) {
                    $model->givePermissionTo($addonPermissions);
                }
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * @param  list<string>  $permissions  full desired permission list for the role
     *
     * @throws AuthorizationException
     */
    public function syncRolePermissions(User $actor, RoleModel $role, array $permissions): void
    {
        $this->requirePermission($actor, P::ManagePermissions);

        if ($role->name === R::SuperAdmin->value) {
            throw new AuthorizationException('The Super Admin role always has every permission and cannot be edited.');
        }
        if (! $this->isSuperAdmin($actor) && $actor->hasRole($role->name)) {
            throw new AuthorizationException('You cannot change the permissions of a role you belong to.');
        }

        $permissions = array_values(array_unique(array_intersect($permissions, Permissions::values())));
        $current = $role->permissions->pluck('name')->all();
        $changed = array_merge(array_diff($permissions, $current), array_diff($current, $permissions));

        $this->requireHoldsAll($actor, $changed);

        $role->syncPermissions($permissions);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->audit->log('role.permissions_updated', $role, ['permissions' => $current], ['permissions' => $permissions]);
    }

    /**
     * @param  list<string>  $roles  full desired role list for the target user
     *
     * @throws AuthorizationException
     */
    public function syncUserRoles(User $actor, User $target, array $roles): void
    {
        $this->requirePermission($actor, P::ManageEmployees);

        if ($actor->is($target)) {
            throw new AuthorizationException('You cannot change your own roles.');
        }

        $roles = array_values(array_unique(array_intersect($roles, RoleModel::query()->pluck('name')->all())));
        $current = $target->getRoleNames()->all();
        $changed = array_merge(array_diff($roles, $current), array_diff($current, $roles));

        if (! $this->isSuperAdmin($actor)) {
            if (in_array(R::SuperAdmin->value, array_merge($changed, $current), true)) {
                throw new AuthorizationException('Only a Super Admin can manage Super Admin accounts.');
            }
            foreach ($changed as $roleName) {
                $rolePermissions = RoleModel::findByName($roleName, 'web')->permissions->pluck('name')->all();
                $this->requireHoldsAll($actor, $rolePermissions);
            }
        }

        if ($this->isSuperAdmin($target) && ! in_array(R::SuperAdmin->value, $roles, true) && $this->superAdminCount() <= 1) {
            throw new AuthorizationException('At least one active Super Admin must remain.');
        }

        $target->syncRoles($roles);

        $this->audit->log('user.roles_updated', $target, ['roles' => $current], ['roles' => $roles]);
    }

    /** Create a custom role (no permissions yet). */
    public function createRole(User $actor, string $name, ?string $description = null): RoleModel
    {
        $this->requirePermission($actor, P::ManagePermissions);

        // forceFill: description is our own column; mass-assignment checks can miss it when migrations ran in the same process.
        $role = RoleModel::query()->make(['name' => $name, 'guard_name' => 'web']);
        $role->forceFill(['description' => $this->cleanDescription($description)])->save();
        $this->audit->log('role.created', $role, [], ['name' => $name, 'description' => $role->getAttribute('description')]);

        return $role;
    }

    /**
     * Change a role's short description (shown on Roles & permissions). Same rules as
     * changing its permissions: not the Super Admin role, not a role you belong to.
     *
     * @throws AuthorizationException
     */
    public function updateRoleDescription(User $actor, RoleModel $role, ?string $description): void
    {
        $this->requirePermission($actor, P::ManagePermissions);

        if ($role->name === R::SuperAdmin->value) {
            throw new AuthorizationException('The Super Admin role cannot be edited.');
        }
        if (! $this->isSuperAdmin($actor) && $actor->hasRole($role->name)) {
            throw new AuthorizationException('You cannot change a role you belong to.');
        }

        $old = $role->getAttribute('description');
        $new = $this->cleanDescription($description);
        if ($old === $new) {
            return;
        }

        $role->forceFill(['description' => $new])->save();
        $this->audit->log('role.updated', $role, ['description' => $old], ['description' => $new]);
    }

    private function cleanDescription(?string $description): ?string
    {
        $description = trim(strip_tags((string) $description));

        return $description === '' ? null : mb_substr($description, 0, 255);
    }

    /** Delete a custom role. Built-in roles cannot be deleted. */
    public function deleteRole(User $actor, RoleModel $role): void
    {
        $this->requirePermission($actor, P::ManagePermissions);

        if (R::tryFrom($role->name) !== null) {
            throw new AuthorizationException('Built-in roles cannot be deleted.');
        }
        if (! $this->isSuperAdmin($actor) && $actor->hasRole($role->name)) {
            throw new AuthorizationException('You cannot delete a role you belong to.');
        }

        $this->audit->log('role.deleted', $role, ['name' => $role->name, 'permissions' => $role->permissions->pluck('name')->all()]);
        $role->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** Can $actor edit the profile/status/password of $target at all? */
    public function canManageUser(User $actor, User $target): bool
    {
        if (! $actor->can(P::ManageEmployees->value)) {
            return false;
        }

        if ($this->isSuperAdmin($actor)) {
            return true;
        }
        if ($this->isSuperAdmin($target)) {
            return false;
        }

        // Changing someone's email or password means being able to sign in as them,
        // so the target may not hold any permission the actor lacks.
        // Loaded here in one go (employee lists call this for every row).
        $target->loadMissing(['permissions', 'roles.permissions']);
        $actor->loadMissing(['permissions', 'roles.permissions']);

        return $target->getAllPermissions()->pluck('name')
            ->diff($actor->getAllPermissions()->pluck('name'))
            ->isEmpty();
    }

    public function isSuperAdmin(User $user): bool
    {
        return $user->hasRole(R::SuperAdmin->value);
    }

    public function superAdminCount(): int
    {
        return User::role(R::SuperAdmin->value)->where('is_active', true)->count();
    }

    private function requirePermission(User $actor, P $permission): void
    {
        if (! $actor->can($permission->value)) {
            throw new AuthorizationException('You do not have permission to do this.');
        }
    }

    /** @param list<string> $permissions */
    private function requireHoldsAll(User $actor, array $permissions): void
    {
        if ($this->isSuperAdmin($actor)) {
            return;
        }
        foreach ($permissions as $permission) {
            if (! $actor->hasPermissionTo($permission)) {
                throw new AuthorizationException("You cannot grant or remove \"{$permission}\" because you do not have it yourself.");
            }
        }
    }
}
