@php
    use App\Domain\Access\Models\AuditLog;
    $initials = fn (string $name) => collect(preg_split('/\s+/', trim($name)) ?: [])->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('') ?: '?';
@endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end"><div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Audit log</h1></div><div style="display:flex;gap:12px;flex-wrap:wrap">@if ($canExport)<button type="button" wire:click="export" class="btn btn-outline" wire:loading.attr="disabled" wire:target="export"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><path d="m7 10 5 5 5-5"></path><path d="M12 15V3"></path></svg> Export CSV</button>@endif</div></div>

    <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:center">
        <div class="search" style="flex:1 1 260px;max-width:420px"><input class="input" type="search" wire:model.live.debounce.300ms="search" placeholder="Search the log" aria-label="Search the log" autocomplete="off"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><path d="m20 20-3.5-3.5"></path></svg></div>
        <span style="margin-left:auto;display:flex;gap:12px;flex-wrap:wrap">
            <x-admin.select-menu label="User:" model="user" :value="$user" :options="['' => 'All', 'system' => 'System'] + $people->pluck('name', 'id')->all()" />
            <x-admin.select-menu label="Action:" model="action" :value="$action" :options="['' => 'All'] + $actions->mapWithKeys(fn ($a) => [$a => AuditLog::describe($a)])->all()" />
            <x-admin.select-menu label="" lead="calendar" aria="Date range" model="range" :value="$range" :options="$ranges" />
        </span>
    </div>

    @if ($range === 'custom')
        <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end">
            <label class="field"><span>From</span><input id="from" type="date" wire:model.live="from" class="input" max="{{ now()->toDateString() }}"></label>
            <label class="field"><span>To</span><input id="to" type="date" wire:model.live="to" class="input" max="{{ now()->toDateString() }}"></label>
        </div>
    @endif

    <section class="card" style="overflow:hidden;">
        <div class="card-h">Activity @if ($filtered)<span class="sp" style="display:flex;align-items:center;gap:10px"><span class="k">{{ number_format($logs->total()) }} found</span><button type="button" wire:click="clearFilters" class="btn btn-ghost btn-sm">Clear filters</button></span>@endif</div>
        <div class="scroll-x">
            <table class="tbl" style="min-width:860px">
                <thead>
                    <tr>
                        <th scope="col" style="width:14%">When</th>
                        <th scope="col" style="width:18%">Who</th>
                        <th scope="col" style="width:18%">Action</th>
                        <th scope="col" style="width:14%">Target</th>
                        <th scope="col" style="width:24%">Detail</th>
                        <th scope="col" style="width:12%">IP</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($logs as $log)
                        <tr wire:key="log-{{ $log->id }}">
                            <td><time datetime="{{ $log->created_at->toIso8601String() }}" title="{{ $log->created_at->format('j M Y, g:i:s a') }}">{{ $log->created_at->format($log->created_at->isCurrentYear() ? 'j M, g:i a' : 'j M Y, g:i a') }}</time></td>
                            <td>@if ($log->user)<span style="display:flex;align-items:center;gap:10px"><span class="ava">@if ($log->user->avatar_url)<img src="{{ $log->user->avatar_url }}" alt="">@else{{ $initials($log->user->name) }}@endif</span><span style="display:flex;flex-direction:column;line-height:1.3"><span class="v">{{ $log->user->name }}</span></span></span>@else<span class="k">System</span>@endif</td>
                            <td><span class="v" title="{{ $log->action }}">{{ AuditLog::describe($log->action) }}</span></td>
                            <td>{{ $log->targetLabel() ?: '—' }}</td>
                            <td>@php $sum = $log->summary(); @endphp
                                @if ($sum !== '')<span>{{ $sum }}</span>@else<span class="k">None</span>@endif
                                @if ($log->old_values || $log->new_values)
                                    <button type="button" wire:click="toggle({{ $log->id }})" class="link" style="display:block;font-size:12.5px;margin-top:2px" aria-expanded="{{ $expanded === $log->id ? 'true' : 'false' }}">{{ $expanded === $log->id ? 'Hide details' : 'Details' }}</button>
                                @endif
                            </td>
                            <td>@if ($log->ip)<span class="code">{{ $log->ip }}</span>@endif</td>
                        </tr>
                        @if ($expanded === $log->id)
                            <tr wire:key="log-detail-{{ $log->id }}">
                                <td colspan="6" style="background:var(--surface-2)">
                                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:16px">
                                        <div><p class="k" style="margin-bottom:4px">Before</p><pre class="code" style="display:block;overflow-x:auto;padding:10px;white-space:pre-wrap">{{ json_encode($log->old_values, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre></div>
                                        <div><p class="k" style="margin-bottom:4px">After</p><pre class="code" style="display:block;overflow-x:auto;padding:10px;white-space:pre-wrap">{{ json_encode($log->new_values, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre></div>
                                    </div>
                                    @if ($log->user_agent)<p class="k" style="margin-top:8px">Device: {{ $log->user_agent }}</p>@endif
                                </td>
                            </tr>
                        @endif
                    @empty
                        <tr><td colspan="6"><div class="empty"><x-icon name="archive" class="i-lg" /><span>{{ $filtered ? 'Nothing matches these filters.' : 'Nothing recorded yet.' }}</span></div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($logs->hasPages())<div style="padding:12px 16px;border-top:1px solid var(--line)"><x-admin.list-pager :paginator="$logs" noun="entries" one="entry" /></div>@endif
    </section>
    <p class="help">Passwords and keys are never stored in the log.</p>
</div>
