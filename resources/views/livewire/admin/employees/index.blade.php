@php
    use App\Domain\Access\Role as R;
    $initials = fn (string $name) => collect(preg_split('/\s+/', trim($name)) ?: [])->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('') ?: '?';
    $seen = function ($at) {
        if (! $at) { return 'Never'; }
        if ($at->isToday()) { return 'Today, '.$at->format('g:i a'); }
        if ($at->isYesterday()) { return 'Yesterday, '.$at->format('g:i a'); }
        return $at->diffInDays(now()) < 7 ? $at->diffForHumans() : $at->format('j M Y');
    };
@endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end"><div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Employees</h1></div><div style="display:flex;gap:12px;flex-wrap:wrap"><a href="{{ route('admin.employees.create') }}" wire:navigate class="btn btn-primary"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"></path></svg> Add employee</a></div></div>

    <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:center">
        <div class="search" style="flex:1 1 260px;max-width:420px"><input class="input" type="search" wire:model.live.debounce.300ms="search" placeholder="Search employees" aria-label="Search employees" autocomplete="off"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><path d="m20 20-3.5-3.5"></path></svg></div>
        <span style="margin-left:auto"><x-admin.select-menu label="Status:" model="status" :value="$status" :options="['all' => 'All', 'active' => 'Active', 'suspended' => 'Suspended']" /></span>
    </div>

    @error('general')<div class="banner-note bad" role="alert"><x-icon name="warning" class="i" /> <span>{{ $message }}</span></div>@enderror

    <section class="card" style="overflow:hidden;">
        <div class="card-h">Team ({{ $total }})</div>
        <div class="scroll-x">
            <table class="tbl" style="min-width:700px">
                <thead>
                    <tr>
                        <th scope="col" style="width:30%">Employee</th>
                        <th scope="col" style="width:18%">Role</th>
                        <th scope="col" style="width:20%">Last sign in</th>
                        <th scope="col" style="width:14%">Status</th>
                        <th scope="col" style="width:18%"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($users as $user)
                        <tr wire:key="user-{{ $user->id }}">
                            <td><span style="display:flex;align-items:center;gap:10px"><span class="ava">@if ($user->avatar_url)<img src="{{ $user->avatar_url }}" alt="">@else{{ $initials($user->name) }}@endif</span><span style="display:flex;flex-direction:column;line-height:1.3;min-width:0"><span class="v">{{ $user->name }}@if (auth()->user()->is($user)) <span class="k">(you)</span>@endif</span><span class="k" style="overflow-wrap:anywhere">{{ $user->email }}</span>@if ($user->phone)<span class="k">{{ $user->phone }}</span>@endif</span></span></td>
                            <td>
                                @forelse ($user->roles as $role)
                                    <span style="display:block">{{ R::tryFrom($role->name)?->label() ?? str($role->name)->headline() }}</span>
                                @empty
                                    <span class="muted">No role</span>
                                @endforelse
                            </td>
                            <td title="{{ $user->last_login_at?->format('j M Y, g:i a') }}">{{ $seen($user->last_login_at) }}</td>
                            <td>
                                <span style="display:flex;flex-wrap:wrap;gap:4px">
                                @if ($user->is_active)<span class="chip c-active">Active</span>@else<span class="chip c-blocked">Suspended</span>@endif
                                @if ($user->two_factor_confirmed_at)
                                    <span class="chip no-dot" title="Uses two-step verification" style="border:1px solid var(--line)"><x-icon name="lock" class="i-sm" /> 2-step</span>
                                @elseif ($user->two_factor_required)
                                    <span class="chip c-pending no-dot" title="Must set up two-step verification at next sign in">2-step needed</span>
                                @endif
                                </span>
                            </td>
                            <td style="white-space:nowrap">
                                @if ($manageable[$user->id] ?? false)
                                    <a href="{{ route('admin.employees.edit', $user) }}" wire:navigate class="btn btn-ghost btn-sm"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20h9"></path><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"></path></svg> Edit</a>
                                    @unless (auth()->user()->is($user))
                                        <button type="button" wire:click="toggleActive({{ $user->id }})"
                                                wire:confirm="{{ $user->is_active ? 'Suspend '.$user->name.'? They will be signed out immediately.' : 'Let '.$user->name.' sign in again?' }}"
                                                class="btn btn-ghost btn-sm" @if ($user->is_active) style="color:var(--bad)" @endif>{{ $user->is_active ? 'Suspend' : 'Activate' }}</button>
                                    @endunless
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><div class="empty"><x-icon name="users" class="i-lg" /><span>No employees found.</span></div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($users->hasPages())<div style="padding:12px 16px;border-top:1px solid var(--line)"><x-admin.list-pager :paginator="$users" noun="employees" one="employee" /></div>@endif
    </section>
</div>
