<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end"><div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Edit role: {{ $label }}</h1></div><div style="display:flex;gap:12px;flex-wrap:wrap"><a href="{{ route('admin.roles.index') }}" wire:navigate class="btn btn-ghost">Cancel</a>@unless ($ownRole)<button type="submit" form="role-form" class="btn btn-primary" wire:loading.attr="disabled" wire:target="save">Save role</button>@endunless</div></div>
    <nav class="crumb" aria-label="Breadcrumb"><a href="{{ route('admin.roles.index') }}" wire:navigate>Roles &amp; permissions</a><svg class="i i-sm" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path d="m9 6 6 6-6 6"></path></svg><b aria-current="page">{{ $label }}</b></nav>

    @if ($ownRole)
        <div class="banner-note warn" role="note"><x-icon name="lock" class="i" /> <span>You belong to this role, so you cannot change it. Ask a Super Admin.</span></div>
    @endif

    <form id="role-form" wire:submit="save" style="display:flex;flex-direction:column;gap:20px">
        <section class="card">
            <div class="card-h">Role details</div>
            <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
                    <label class="field">
                        <span>Role name</span>
                        <input id="role-name" class="input" type="text" value="{{ $label }}" disabled title="{{ $builtIn ? 'Built-in role names stay the same.' : 'Role names cannot be changed. Create a new role for a different name.' }}">
                    </label>
                    <label class="field">
                        <span>Short description</span>
                        <input id="description" class="input" type="text" wire:model="description" maxlength="255" placeholder="e.g. Handles orders and couriers" @disabled($ownRole) @error('description') aria-invalid="true" @enderror>
                        @error('description')<span class="err">{{ $message }}</span>@enderror
                    </label>
                </div>
            </div>
        </section>

        <section class="card" style="overflow:hidden">
            <div class="card-h">Permissions<span class="sp">@unless ($ownRole)<button type="button" class="btn btn-ghost btn-sm" wire:click="selectAll">Select all</button>@endunless</span></div>
            <div class="scroll-x">
                <div style="min-width:520px">
                <div class="pm" role="table" aria-label="Permissions for {{ $label }}">
                    <div class="hd" role="columnheader">Area</div>
                    @foreach ($columns as $col)
                        <div class="hd ctr" role="columnheader">{{ $col }}</div>
                    @endforeach

                    @foreach ($sections as $section => $rows)
                        <div role="rowheader" style="grid-column:1 / -1;font-size:12px;font-weight:600;color:var(--muted);background:var(--surface-2);text-transform:uppercase;letter-spacing:.04em">{{ $section }}</div>
                        @foreach ($rows as $area => $cells)
                            <div role="rowheader" style="font-weight:500">{{ $area }}</div>
                            @foreach (array_keys($columns) as $col)
                                @php $perm = $cells[$col] ?? null; @endphp
                                <div class="ctr" role="cell" wire:key="cell-{{ Str::slug($area) }}-{{ $col }}">
                                    @if ($perm)
                                        @php $locked = $ownRole || ! in_array($perm->value, $grantable, true); @endphp
                                        <input type="checkbox" class="cb" value="{{ $perm->value }}" wire:model="permissions"
                                               aria-label="{{ $perm->label() }}" title="{{ $perm->label() }}{{ $locked && ! $ownRole ? ' (you do not have this permission yourself)' : '' }}"
                                               @disabled($locked)>
                                    @else
                                        <span class="muted" aria-label="Not used">–</span>
                                    @endif
                                </div>
                            @endforeach
                        @endforeach
                    @endforeach
                </div>
                </div>
            </div>
        </section>

        @error('permissions')<div class="banner-note bad" role="alert"><x-icon name="warning" class="i" /> <span>{{ $message }}</span></div>@enderror

        <div class="banner-note"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"></path></svg><span>Employees with this role will see only the menu items they have permission for. You can only give or take away permissions you have yourself.</span></div>

        @if ($other)
            <section class="card">
                <div class="card-h">Other permissions</div>
                <div style="padding:6px 20px;display:flex;flex-direction:column">
                    @foreach ($other as $perm)
                        @php $locked = $ownRole || ! in_array($perm->value, $grantable, true); @endphp
                        <label class="row" wire:key="other-{{ $perm->value }}" style="justify-content:flex-start;cursor:{{ $locked ? 'not-allowed' : 'pointer' }}">
                            <input type="checkbox" class="cb" value="{{ $perm->value }}" wire:model="permissions" @disabled($locked)>
                            <span><span class="v" style="display:block">{{ $perm->label() }}</span><span class="k">{{ $perm->group() }}</span></span>
                        </label>
                    @endforeach
                </div>
            </section>
        @endif
    </form>
</div>
