<?php

namespace App\Livewire\Admin\Employees;

use App\Domain\Access\AccessManager;
use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts::admin')]
#[Title('Employees')]
class Index extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    /** all | active | suspended */
    #[Url(except: 'all')]
    public string $status = 'all';

    public function mount(): void
    {
        $this->authorize(P::ManageEmployees->value);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function toggleActive(int $userId, AccessManager $access, AuditLogger $audit): void
    {
        $this->authorize(P::ManageEmployees->value);

        $actor = auth()->user();
        $target = User::query()->findOrFail($userId);

        if ($actor->is($target)) {
            $this->addError('general', 'You cannot deactivate your own account.');

            return;
        }
        if (! $access->canManageUser($actor, $target)) {
            abort(403);
        }
        if ($target->is_active && $access->isSuperAdmin($target) && $access->superAdminCount() <= 1) {
            $this->addError('general', 'At least one active Super Admin must remain.');

            return;
        }

        $target->forceFill(['is_active' => ! $target->is_active])->save();
        $audit->log($target->is_active ? 'user.activated' : 'user.deactivated', $target);
        $this->dispatch('hs-toast', message: $target->is_active ? $target->name.' can sign in again.' : $target->name.' is suspended and signed out.');
    }

    public function render(): View
    {
        $access = app(AccessManager::class);
        $term = trim($this->search);
        $actor = auth()->user();

        $users = User::query()
            ->with('roles:id,name')
            ->when($term !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', '%'.$term.'%')
                ->orWhere('email', 'like', '%'.$term.'%')
                ->orWhere('phone', 'like', '%'.$term.'%')))
            ->when($this->status === 'active', fn ($q) => $q->where('is_active', true))
            ->when($this->status === 'suspended', fn ($q) => $q->where('is_active', false))
            ->orderByDesc('is_active')->orderBy('name')
            ->paginate(10);

        return view('livewire.admin.employees.index', [
            'users' => $users,
            'manageable' => $users->getCollection()->mapWithKeys(fn (User $u) => [$u->id => $access->canManageUser($actor, $u)])->all(),
            'total' => User::query()->count(),
        ]);
    }
}
