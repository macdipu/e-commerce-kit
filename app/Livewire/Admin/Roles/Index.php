<?php

namespace App\Livewire\Admin\Roles;

use App\Domain\Access\AccessManager;
use App\Domain\Access\Permission as P;
use App\Domain\Access\Permissions;
use App\Domain\Access\Role as R;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;
use Spatie\Permission\Models\Role as RoleModel;

#[Layout('layouts::admin')]
#[Title('Roles & permissions')]
class Index extends Component
{
    use WithPagination;

    public string $newRole = '';

    public string $newDescription = '';

    public bool $creating = false;

    public function mount(): void
    {
        $this->authorize(P::ManagePermissions->value);
    }

    public function createRole(AccessManager $access): void
    {
        $this->authorize(P::ManagePermissions->value);
        $this->newRole = Str::slug($this->newRole);

        $this->validate([
            'newRole' => ['required', 'string', 'min:3', 'max:50', Rule::unique('roles', 'name')],
            'newDescription' => ['nullable', 'string', 'max:255'],
        ], [], ['newRole' => 'role name', 'newDescription' => 'description']);

        $role = $access->createRole(auth()->user(), $this->newRole, $this->newDescription);
        $this->reset('newRole', 'newDescription', 'creating');
        $this->redirectRoute('admin.roles.edit', ['role' => $role->id], navigate: true);
    }

    public function deleteRole(int $roleId, AccessManager $access): void
    {
        $this->authorize(P::ManagePermissions->value);

        try {
            $access->deleteRole(auth()->user(), RoleModel::query()->findOrFail($roleId));
            $this->dispatch('hs-toast', message: 'Role deleted.');
        } catch (AuthorizationException $e) {
            $this->addError('general', $e->getMessage());
        }
    }

    public function render(): View
    {
        $roles = RoleModel::query()->withCount(['permissions', 'users'])->orderBy('id')->paginate(12)
            ->through(fn (RoleModel $r) => [
                'id' => $r->id,
                'name' => $r->name,
                'label' => R::tryFrom($r->name)?->label() ?? Str::headline($r->name),
                'description' => $r->getAttribute('description') ?: (R::tryFrom($r->name)?->description() ?? ''),
                'builtIn' => R::tryFrom($r->name) !== null,
                'permissions' => $r->name === R::SuperAdmin->value ? Permissions::count() : $r->permissions_count,
                'users' => $r->users_count,
                'locked' => $r->name === R::SuperAdmin->value,
            ]);

        return view('livewire.admin.roles.index', ['roles' => $roles, 'total' => Permissions::count()]);
    }
}
