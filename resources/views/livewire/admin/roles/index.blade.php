<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end"><div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Roles &amp; permissions</h1></div><div style="display:flex;gap:12px;flex-wrap:wrap"><button type="button" class="btn btn-primary" wire:click="$set('creating', true)"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"></path></svg> New role</button></div></div>

    @error('general')<div class="banner-note bad" role="alert"><x-icon name="warning" class="i" /> <span>{{ $message }}</span></div>@enderror

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:16px">
        @foreach ($roles as $role)
            <div wire:key="role-{{ $role['id'] }}" class="card" style="padding:18px 20px;display:flex;flex-direction:column;gap:10px"><div style="display:flex;justify-content:space-between;align-items:center;gap:8px"><span class="v" style="font-size:16px">{{ $role['label'] }}</span><span class="chip c-draft">{{ $role['users'] }} {{ Str::plural('member', $role['users']) }}</span></div><p class="sub">{{ $role['description'] ?: 'No description yet.' }}</p><p class="k">@if ($role['locked'])All permissions @else{{ $role['permissions'] }} permissions @endif @unless ($role['builtIn'])· Custom role @endunless</p><div style="display:flex;gap:8px;flex-wrap:wrap">
                @if ($role['locked'])
                    <button type="button" class="btn btn-outline btn-sm" disabled title="The owner role always has every permission"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20h9"></path><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"></path></svg> Edit role</button>
                @else
                    <a href="{{ route('admin.roles.edit', $role['id']) }}" wire:navigate class="btn btn-outline btn-sm"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20h9"></path><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"></path></svg> Edit role</a>
                    @unless ($role['builtIn'])
                        <button type="button" wire:click="deleteRole({{ $role['id'] }})" wire:confirm="Delete the role “{{ $role['label'] }}”? People with this role will lose its permissions." class="btn btn-ghost btn-sm" style="color:var(--bad)"><x-icon name="trash" class="i-sm" /> Delete</button>
                    @endunless
                @endif
            </div></div>
        @endforeach
    </div>
    @if ($roles->hasPages())<x-admin.list-pager :paginator="$roles" noun="roles" one="role" />@endif
    <p class="help">Give everyone the smallest role that fits their job. There are {{ $total }} permissions in all.</p>

    @if ($creating || $errors->has('newRole') || $errors->has('newDescription'))
        <div class="modal-bg" wire:keydown.escape="$set('creating', false)">
            <form wire:submit="createRole" class="modal" role="dialog" aria-modal="true" aria-labelledby="new-role-title">
                <div class="card-h"><span id="new-role-title">New role</span></div>
                <div class="card-b" style="display:flex;flex-direction:column;gap:16px">
                    <div class="field">
                        <label for="newRole">Role name</label>
                        <input id="newRole" type="text" wire:model="newRole" placeholder="e.g. Packing staff" class="input" autofocus @error('newRole') aria-invalid="true" @enderror>
                        <p class="help">Saved in short form, for example “packing-staff”.</p>
                        @error('newRole')<p class="err">{{ $message }}</p>@enderror
                    </div>
                    <div class="field">
                        <label for="newDescription">Short description <span class="muted">(optional)</span></label>
                        <input id="newDescription" type="text" wire:model="newDescription" maxlength="255" placeholder="e.g. Packs confirmed orders and prints labels" class="input" @error('newDescription') aria-invalid="true" @enderror>
                        @error('newDescription')<p class="err">{{ $message }}</p>@enderror
                    </div>
                    <p class="help">A new role starts with no permissions. You choose them on the next screen.</p>
                </div>
                <div style="display:flex;justify-content:flex-end;gap:8px;padding:14px 20px;border-top:1px solid var(--line)">
                    <button type="button" class="btn btn-ghost" wire:click="$set('creating', false)">Cancel</button>
                    <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="createRole">Create role</button>
                </div>
            </form>
        </div>
    @endif
</div>
