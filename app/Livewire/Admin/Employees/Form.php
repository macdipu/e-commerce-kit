<?php

namespace App\Livewire\Admin\Employees;

use App\Domain\Access\AccessManager;
use App\Domain\Access\AuditLogger;
use App\Domain\Access\Models\AuditLog;
use App\Domain\Access\Permission as P;
use App\Domain\Access\Permissions;
use App\Domain\Access\Role as R;
use App\Domain\Access\SignedInDevices;
use App\Domain\Branches\Branches;
use App\Domain\ShopTypes\Modules;
use App\Domain\Support\Phone;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Spatie\Permission\Models\Role as RoleModel;

#[Layout('layouts::admin')]
class Form extends Component
{
    /** The employee being edited; null when creating. Locked: cannot be changed from the browser. */
    #[Locked]
    public ?int $userId = null;

    public string $name = '';

    public string $email = '';

    public string $phone = '';

    public string $password = '';

    public string $password_confirmation = '';

    /** @var list<string> */
    public array $roles = [];

    public bool $isActive = true;

    /** The only branch they work in; '' = all branches. */
    public string $branchId = '';

    /** Must use two-step verification: sent to set it up before using the admin. */
    public bool $twoFactorRequired = false;

    /** Your own password, to reset someone's two-step verification. */
    public string $resetPassword = '';

    public bool $resetOpen = false;

    public function mount(?User $user = null): void
    {
        $this->authorize(P::ManageEmployees->value);

        if ($user?->exists) {
            if (! app(AccessManager::class)->canManageUser(auth()->user(), $user)) {
                abort(403);
            }
            $this->userId = $user->id;
            $this->name = $user->name;
            $this->email = $user->email;
            $this->phone = (string) $user->phone;
            $this->isActive = $user->is_active;
            $this->branchId = (string) $user->branch_id;
            $this->twoFactorRequired = (bool) $user->two_factor_required;
            $this->roles = $user->getRoleNames()->all();
        }
    }

    /** Roles the current user is allowed to assign (they must hold every permission of the role). */
    private function assignableRoles(): array
    {
        $actor = auth()->user();
        $access = app(AccessManager::class);
        $isSuper = $access->isSuperAdmin($actor);
        $mine = $actor->getAllPermissions()->pluck('name')->all();

        return RoleModel::query()->with('permissions:id,name')->orderBy('id')->get()
            ->map(fn (RoleModel $role) => [
                'id' => $role->id,
                'name' => $role->name,
                'label' => R::tryFrom($role->name)?->label() ?? Str::headline($role->name),
                'description' => $role->getAttribute('description') ?: (R::tryFrom($role->name)?->description() ?? ''),
                'permissions' => $role->name === R::SuperAdmin->value ? Permissions::count() : $role->permissions->count(),
                'assignable' => $isSuper || ($role->name !== R::SuperAdmin->value
                    && array_diff($role->permissions->pluck('name')->all(), $mine) === []),
            ])->all();
    }

    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:190', Rule::unique('users', 'email')->ignore($this->userId)],
            'phone' => ['nullable', 'string', 'max:20', fn ($attr, $value, $fail) => filled($value) && ! Phone::isValid((string) $value) ? $fail('Enter a valid phone number.') : null],
            'password' => [$this->userId ? 'nullable' : 'required', 'string', 'confirmed', Password::defaults()],
            'roles' => ['array'],
            'roles.*' => ['string', Rule::exists('roles', 'name')],
            'isActive' => ['boolean'],
            'branchId' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('is_active', true)],
            'twoFactorRequired' => ['boolean'],
        ];
    }

    protected function messages(): array
    {
        return [];
    }

    public function save(AccessManager $access, AuditLogger $audit): void
    {
        $this->authorize(P::ManageEmployees->value);
        $actor = auth()->user();
        $this->email = Str::lower(trim($this->email));
        $data = $this->validate();

        $existing = $this->userId ? User::query()->findOrFail($this->userId) : null;
        if ($existing && ! $access->canManageUser($actor, $existing)) {
            abort(403);
        }
        // Your own sign-in details change on the Profile page, which asks for the current password.
        // Here they could be changed from a session somebody else left open.
        if ($existing && $actor->is($existing) && ($data['email'] !== Str::lower((string) $existing->email) || filled($data['password']))) {
            $this->addError(filled($data['password']) ? 'password' : 'email', 'Change your own e-mail and password on your Profile page.');

            return;
        }
        // Someone who works in one branch cannot give people more than that.
        $own = Branches::of($actor);
        if ($own && ! $actor->is($existing) && (int) $data['branchId'] !== $own->id) {
            $this->addError('branchId', 'You can only choose your own branch.');

            return;
        }
        if ($existing && $existing->is_active && ! $data['isActive'] && $access->isSuperAdmin($existing) && $access->superAdminCount() <= 1) {
            $this->addError('isActive', 'At least one active Super Admin must remain.');

            return;
        }

        try {
            DB::transaction(function () use ($data, $existing, $actor, $access, $audit) {
                $user = $existing ?? new User;
                $old = $existing ? $this->auditValues($existing) : [];

                $user->fill([
                    'name' => $data['name'],
                    'email' => $data['email'],
                    'phone' => $data['phone'] ?: null,
                ]);
                if (filled($data['password'])) {
                    $user->password = $data['password'];
                }
                // You cannot deactivate yourself or change your own two-step rule.
                if (! $actor->is($user)) {
                    $user->is_active = $data['isActive'];
                    if (Modules::on('branches')) {
                        $user->branch_id = (int) $data['branchId'] ?: null;
                    }
                    $user->two_factor_required = $data['twoFactorRequired'];
                }
                $user->save();

                // Role changes go through the escalation guard. Editing your own
                // account never changes your roles.
                if (! $actor->is($user)) {
                    $access->syncUserRoles($actor, $user, $data['roles']);
                }

                // A new password set by someone else: whoever had the old one is signed out everywhere.
                if ($existing && filled($data['password']) && ! $actor->is($user)) {
                    app(SignedInDevices::class)->signOutAll($user);
                }

                $audit->log($existing ? 'user.updated' : 'user.created', $user, $old, $this->auditValues($user)
                    + (filled($data['password']) && $existing ? ['sign_in_details_reset' => true] : []));
                $this->userId = $user->id;
            });
        } catch (AuthorizationException $e) {
            $this->addError('roles', $e->getMessage());

            return;
        }

        session()->flash('status', 'Employee saved.');
        $this->redirectRoute('admin.employees.index', navigate: true);
    }

    /**
     * The employee lost their authenticator phone and their recovery codes: switch two-step off so
     * they can sign in with their password, and sign them out everywhere. If the shop requires
     * two-step for them, they are asked to set it up again straight after signing in.
     */
    public function resetTwoFactor(AccessManager $access, SignedInDevices $devices, AuditLogger $audit): void
    {
        $this->authorize(P::ManageEmployees->value);
        $actor = auth()->user();
        $user = User::query()->findOrFail((int) $this->userId);
        if ($actor->is($user) || ! $access->canManageUser($actor, $user)) {
            abort(403);
        }
        $key = 'employee-2fa-reset:'.$actor->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['resetPassword' => 'Too many attempts. Please wait a minute and try again.']);
        }
        RateLimiter::hit($key, 60);
        $this->validate(['resetPassword' => ['required', 'current_password:web']],
            ['resetPassword.required' => 'Type your own password to confirm.', 'resetPassword.current_password' => 'Your password is not correct.']);

        $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();
        $devices->signOutAll($user);
        $audit->log('user.two_factor_reset', $user);
        $this->reset('resetPassword', 'resetOpen');
        $this->dispatch('hs-toast', message: 'Two-step verification reset. '.$user->name.' can sign in with their password'.($user->two_factor_required ? ' and will be asked to set it up again.' : '.'));
    }

    /** @return array<string, mixed> (key avoids "two_factor", which the audit log redacts) */
    private function auditValues(User $user): array
    {
        return $user->only(['name', 'email', 'phone', 'is_active', 'branch_id']) + ['requires_two_step' => (bool) $user->two_factor_required];
    }

    public function render(): View
    {
        $actor = auth()->user();
        $editingSelf = $this->userId !== null && $this->userId === $actor->id;
        $employee = $this->userId ? User::query()->find($this->userId) : null;

        // Recent activity: their last sign in, plus what they changed (only for people who may read the audit log).
        $activity = [];
        if ($employee?->last_login_at) {
            $activity[] = ['icon' => 'check', 'done' => true, 'label' => 'Signed in', 'at' => $employee->last_login_at, 'ip' => $employee->last_login_ip];
        }
        $canSeeLog = $actor->can(P::ViewAuditLog->value);
        if ($employee && $canSeeLog) {
            foreach (AuditLog::query()->where('user_id', $employee->id)->latest('id')->limit(8)->get() as $log) {
                $activity[] = ['icon' => 'pencil', 'done' => false, 'label' => AuditLog::describe($log->action), 'target' => $log->targetLabel(), 'at' => $log->created_at, 'ip' => $log->ip];
            }
        }

        return view('livewire.admin.employees.form', [
            'availableRoles' => $this->assignableRoles(),
            'editingSelf' => $editingSelf,
            'branches' => Modules::on('branches') ? Branches::choices($actor) : collect(),
            'employee' => $employee,
            'activity' => $activity,
            'canSeeLog' => $canSeeLog,
        ])->title($this->userId ? 'Edit employee' : 'Add employee');
    }
}
