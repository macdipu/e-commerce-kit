@php
    $when = fn ($at) => $at->isToday() ? 'Today, '.$at->format('g:i a') : ($at->isYesterday() ? 'Yesterday, '.$at->format('g:i a') : $at->format('j M Y, g:i a'));
    $chosen = collect($availableRoles)->whereIn('name', $roles)->values();
@endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end"><div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1" style="overflow-wrap:anywhere">{{ $userId ? 'Edit employee: '.$employee?->name : 'Add employee' }}</h1></div><div style="display:flex;gap:12px;flex-wrap:wrap"><a href="{{ route('admin.employees.index') }}" wire:navigate class="btn btn-ghost">Cancel</a><button type="submit" form="employee-form" class="btn btn-primary" wire:loading.attr="disabled" wire:target="save"><span wire:loading.remove wire:target="save">Save employee</span><span wire:loading wire:target="save">Saving…</span></button></div></div>
    <nav class="crumb" aria-label="Breadcrumb"><a href="{{ route('admin.employees.index') }}" wire:navigate>Employees</a><svg class="i i-sm" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path d="m9 6 6 6-6 6"></path></svg><b aria-current="page">{{ $userId ? $employee?->name : 'New employee' }}</b></nav>

    <div style="display:flex;flex-wrap:wrap;gap:20px;align-items:flex-start">
        <form id="employee-form" wire:submit="save" style="flex:1 1 520px;min-width:0;display:flex;flex-direction:column;gap:20px">
            <section class="card">
                <div class="card-h">Employee details</div>
                <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
                        <label class="field">
                            <span>Full name</span>
                            <input id="name" class="input" type="text" wire:model="name" autocomplete="off" @error('name') aria-invalid="true" @enderror>
                            @error('name')<span class="err">{{ $message }}</span>@enderror
                        </label>
                        <label class="field">
                            <span>Phone</span>
                            <input id="phone" class="input" type="text" inputmode="tel" wire:model="phone" placeholder="01XXXXXXXXX (optional)" @error('phone') aria-invalid="true" @enderror>
                            @error('phone')<span class="err">{{ $message }}</span>@enderror
                        </label>
                        <label class="field">
                            <span>Email</span>
                            <input id="email" class="input" type="email" wire:model="email" autocomplete="off" @error('email') aria-invalid="true" @enderror>
                            @error('email')<span class="err">{{ $message }}</span>@enderror
                        </label>
                        <label class="field">
                            <span>Role</span>
                            <select id="role" class="input" @disabled($editingSelf) x-on:change="$wire.set('roles', $event.target.value ? [$event.target.value] : [])">
                                <option value="" @selected($roles === [])>No role</option>
                                @foreach ($availableRoles as $role)
                                    <option value="{{ $role['name'] }}" wire:key="role-{{ $role['name'] }}" @selected(($roles[0] ?? null) === $role['name']) @disabled(! $role['assignable'] && ! in_array($role['name'], $roles, true))>{{ $role['label'] }}{{ $role['assignable'] ? '' : ' (not allowed)' }}</option>
                                @endforeach
                            </select>
                            @if ($editingSelf)
                                <span class="help">You cannot change your own role. Ask another administrator.</span>
                            @else
                                <span class="help">What they can see and do comes from the role.</span>
                                @if (count($roles) > 1)<span class="help">Also has: {{ collect($availableRoles)->whereIn('name', array_slice($roles, 1))->pluck('label')->implode(', ') }}. Choosing a role here replaces them.</span>@endif
                            @endif
                            @error('roles')<span class="err" role="alert">{{ $message }}</span>@enderror
                        </label>
                        @if ($branches->isNotEmpty())
                            <label class="field"><span>Branch</span>
                                <select id="branchId" class="input" wire:model="branchId" @disabled($editingSelf) @error('branchId') aria-invalid="true" @enderror>
                                    <option value="">All branches</option>
                                    @foreach ($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach
                                </select>
                                <span class="help">With one branch chosen, they see only its orders and stock.</span>
                                @error('branchId')<span class="err">{{ $message }}</span>@enderror
                            </label>
                        @endif
                    </div>
                </div>
            </section>

            <section class="card">
                <div class="card-h">Password</div>
                <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
                        <label class="field">
                            <span>{{ $userId ? 'New password' : 'Password' }}</span>
                            <input id="password" class="input" type="password" wire:model="password" autocomplete="new-password" @error('password') aria-invalid="true" @enderror>
                            @if ($userId)<span class="help">Leave empty to keep the current one</span>@endif
                            @error('password')<span class="err">{{ $message }}</span>@enderror
                        </label>
                        <label class="field">
                            <span>Confirm password</span>
                            <input id="password_confirmation" class="input" type="password" wire:model="password_confirmation" autocomplete="new-password">
                        </label>
                    </div>
                </div>
            </section>

            <section class="card">
                <div class="card-h">Access</div>
                <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
                    @if ($editingSelf)
                        <div class="row"><div style="min-width:0"><p class="v">This is your own account</p><p class="help">You cannot suspend yourself or change your own two-step rule.</p></div></div>
                    @else
                        <div class="row">
                            <div style="min-width:0"><p class="v">Active</p><p class="help">Can sign in</p></div>
                            <label class="swl"><input id="isActive" type="checkbox" wire:model="isActive" aria-label="Active"><span class="sw"></span></label>
                        </div>
                        @error('isActive')<p class="err">{{ $message }}</p>@enderror
                        <div class="row">
                            <div style="min-width:0"><p class="v">Require two-step verification</p><p class="help">Asks for an authenticator code{{ $employee?->two_factor_confirmed_at ? " · already turned on" : ($employee ? " · not set up yet" : "") }}</p></div>
                            <label class="swl"><input id="twoFactorRequired" type="checkbox" wire:model="twoFactorRequired" aria-label="Require two-step verification"><span class="sw"></span></label>
                        </div>
                        @if ($employee?->two_factor_secret)
                            <div class="row">
                                <div style="min-width:0"><p class="v">Lost their authenticator phone?</p><p class="help">Turns their two-step off so they can sign in with their password, and signs them out everywhere. Use only after checking it is really them.</p></div>
                                <button type="button" wire:click="$set('resetOpen', true)" class="btn btn-ghost btn-sm">Reset two-step</button>
                            </div>
                        @endif
                    @endif
                </div>
            </section>
        </form>

        <div style="flex:0 1 320px;min-width:0;display:flex;flex-direction:column;gap:20px">
            <section class="card">
                <div class="card-h">Role summary</div>
                <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
                    @forelse ($chosen as $role)
                        <p class="v">{{ $role['label'] }}</p>
                        <p class="sub">{{ $role['description'] ?: $role['permissions'].' permissions' }}</p>
                        @can(\App\Domain\Access\Permission::ManagePermissions->value)
                            @if ($role['name'] !== \App\Domain\Access\Role::SuperAdmin->value)
                                <a href="{{ route('admin.roles.edit', $role['id']) }}" wire:navigate class="btn btn-outline btn-sm"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"></path></svg> Edit role</a>
                            @endif
                        @endcan
                    @empty
                        <p class="sub">No role yet. Without a role they can only open their own profile.</p>
                    @endforelse
                </div>
            </section>

            @if ($userId)
                <section class="card">
                    <div class="card-h">Activity</div>
                    <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
                        @if ($activity)
                            <div class="tl">
                                @foreach ($activity as $a)
                                    <div class="tl-i">
                                        <span @class(['tl-dot', 'done' => $a['done']])><x-icon :name="$a['icon']" class="i" /></span>
                                        <div style="min-width:0">
                                            <p class="v">{{ $a['label'] }}@if (! empty($a['target'])) <span class="muted" style="font-weight:400">· {{ $a['target'] }}</span>@endif</p>
                                            <p class="k">{{ $when($a['at']) }}@if ($a['ip']) · {{ $a['ip'] }}@endif</p>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @else
                            <p class="sub">Nothing yet. They have not signed in.</p>
                        @endif
                        @if ($canSeeLog && $activity)
                            <a href="{{ route('admin.audit-log', ['user' => $userId]) }}" wire:navigate class="link">See all in the audit log</a>
                        @endif
                    </div>
                </section>
            @endif
        </div>
    </div>

    @if ($resetOpen && $employee?->two_factor_secret && ! $editingSelf)
        <div class="modal-bg" x-data x-on:keydown.escape.window="$wire.set('resetOpen', false)" role="dialog" aria-modal="true" aria-labelledby="reset-2fa-title">
            <form wire:submit="resetTwoFactor" class="modal">
                <div class="card-h"><span id="reset-2fa-title">Reset two-step verification</span>
                    <button type="button" wire:click="$set('resetOpen', false)" class="icon-btn icon-btn-sm sp" aria-label="Close"><x-icon name="x" class="i" /></button>
                </div>
                <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
                    <p class="k">{{ $employee->name }} will sign in with only their password{{ $employee->two_factor_required ? ', then set up two-step again before using the admin' : '' }}. They are signed out on every device now.</p>
                    <div class="field">
                        <label for="resetPassword">Your own password</label>
                        <input id="resetPassword" type="password" wire:model="resetPassword" autocomplete="current-password" class="input" @error('resetPassword') aria-invalid="true" @enderror x-init="$el.focus()">
                        @error('resetPassword')<p class="err">{{ $message }}</p>@enderror
                    </div>
                </div>
                <div class="flex justify-end gap-2 border-t px-5 py-4" style="border-color:var(--line)">
                    <button type="button" wire:click="$set('resetOpen', false)" class="btn btn-ghost">Cancel</button>
                    <button type="submit" class="btn btn-danger-solid">Reset two-step</button>
                </div>
            </form>
        </div>
    @endif
</div>
