<?php

namespace App\Livewire\Admin\Roles;

use App\Domain\Access\AccessManager;
use App\Domain\Access\Permission as P;
use App\Domain\Access\PermissionGrid;
use App\Domain\Access\Permissions;
use App\Domain\Access\Role as R;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Spatie\Permission\Models\Role as RoleModel;

/**
 * Edit a role: its short description and its permissions, shown as a grid
 * (areas × View/Create/Edit/Delete/Export) built from the granular permissions.
 * All changes go through AccessManager, which enforces the no-escalation rules.
 */
#[Layout('layouts::admin')]
class Edit extends Component
{
    #[Locked]
    public int $roleId;

    public string $description = '';

    /** @var list<string> */
    public array $permissions = [];

    public function mount(RoleModel $role): void
    {
        $this->authorize(P::ManagePermissions->value);

        if ($role->name === R::SuperAdmin->value) {
            abort(403, 'The Super Admin role cannot be edited.');
        }

        $this->roleId = $role->id;
        $this->description = (string) ($role->getAttribute('description') ?: R::tryFrom($role->name)?->description());
        $this->permissions = $role->permissions->pluck('name')->all();
    }

    /** Tick every permission this user may grant (others keep their current state). */
    public function selectAll(): void
    {
        $this->authorize(P::ManagePermissions->value);
        $this->permissions = array_values(array_unique(array_merge($this->permissions, $this->grantable())));
    }

    public function save(AccessManager $access): void
    {
        $this->authorize(P::ManagePermissions->value);
        $this->validate([
            'description' => ['nullable', 'string', 'max:255'],
            'permissions' => ['array'],
            'permissions.*' => ['string'],
        ]);

        $role = RoleModel::query()->findOrFail($this->roleId);
        // The built-in default text is not stored, so changing nothing stays "nothing".
        $default = R::tryFrom($role->name)?->description();
        $description = $this->description === $default && $role->getAttribute('description') === null ? null : $this->description;

        try {
            DB::transaction(function () use ($access, $role, $description) {
                $access->updateRoleDescription(auth()->user(), $role, $description);
                $access->syncRolePermissions(auth()->user(), $role, $this->permissions);
            });
        } catch (AuthorizationException $e) {
            $this->addError('permissions', $e->getMessage());

            return;
        }

        session()->flash('status', 'Role saved.');
        $this->redirectRoute('admin.roles.index', navigate: true);
    }

    /** @return list<string> permissions the current user may change (must hold them) */
    private function grantable(): array
    {
        $actor = auth()->user();

        return app(AccessManager::class)->isSuperAdmin($actor)
            ? Permissions::values()
            : $actor->getAllPermissions()->pluck('name')->all();
    }

    public function render(): View
    {
        $role = RoleModel::query()->withCount('users')->findOrFail($this->roleId);
        $actor = auth()->user();
        $isSuper = app(AccessManager::class)->isSuperAdmin($actor);
        $label = R::tryFrom($role->name)?->label() ?? Str::headline($role->name);

        return view('livewire.admin.roles.edit', [
            'role' => $role,
            'label' => $label,
            'builtIn' => R::tryFrom($role->name) !== null,
            'sections' => PermissionGrid::sections(),
            'columns' => PermissionGrid::COLUMNS,
            'other' => PermissionGrid::other(),
            'grantable' => $this->grantable(),
            'ownRole' => ! $isSuper && $actor->hasRole($role->name),
        ])->title('Edit role: '.$label);
    }
}
