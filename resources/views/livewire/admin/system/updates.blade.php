@php
    $svg = 'class="i" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"';
    $released = fn ($at) => $at ? (\Illuminate\Support\Carbon::parse($at)->isToday() ? 'Today' : \Illuminate\Support\Carbon::parse($at)->format('j M')) : '';
@endphp
<div @if ($busy) wire:poll.5s @endif style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end"><div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Updates</h1></div><div style="display:flex;gap:12px;flex-wrap:wrap"></div></div>

    <form wire:submit="save" style="display:flex;flex-direction:column;gap:20px">
        <div style="display:flex;flex-wrap:wrap;gap:20px;align-items:flex-start">
            <div style="flex:1 1 480px;min-width:0;display:flex;flex-direction:column;gap:20px">
                <x-admin.settings-card title="Version">
                    <div style="display:flex;gap:12px;align-items:center;flex-wrap:wrap">
                        <span class="num">v{{ $current }}</span>
                        @if ($available)
                            <span class="chip c-hold">Update available</span>
                        @elseif ($latest && empty($state['check_error']))
                            <span class="chip c-delivered">Up to date</span>
                        @endif
                    </div>
                    @if ($available)
                        <p class="sub">Version {{ $latest['version'] }} is available. A backup is taken first, so you can go back if needed.</p>
                    @elseif (! empty($state['check_error']))
                        <div class="banner-note warn">Could not check: {{ $state['check_error'] }}</div>
                    @elseif ($latest)
                        <p class="sub">You have E-Commerce Kit {{ $current }}, the newest version.</p>
                    @else
                        <p class="sub">You have E-Commerce Kit {{ $current }}. Press Check again to look for a newer version.</p>
                    @endif
                    <x-admin.settings-switch label="Back up before updating" checked disabled title="Always on: the database and files are saved first and put back automatically if anything fails." />
                    <div style="display:flex;gap:12px;flex-wrap:wrap">
                        @if ($available && ! $busy && $blockers === [])
                            <button type="button" wire:click="install" wire:confirm="Install version {{ $latest['version'] }} now? The shop is offline for a minute or two. A backup is made first." class="btn btn-primary"><svg {!! $svg !!}><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><path d="m7 10 5 5 5-5"></path><path d="M12 15V3"></path></svg> Update to v{{ $latest['version'] }}</button>
                        @endif
                        <button type="button" wire:click="checkNow" wire:loading.attr="disabled" class="btn btn-outline" @disabled($busy)><svg {!! $svg !!}><path d="M3 7v6h6"></path><path d="M21 17a9 9 0 0 0-9-9 9 9 0 0 0-6 2.3L3 13"></path></svg> Check again</button>
                    </div>
                    @if (! empty($state['checked_at']))
                        <p class="help">Last checked {{ \Illuminate\Support\Carbon::parse($state['checked_at'])->diffForHumans() }}</p>
                    @endif
                </x-admin.settings-card>

                {{-- Extras: progress, last result, release notes, problems. --}}
                @if ($busy)
                    {{-- The public progress address only says which stage the update is in (a fixed sentence, no details),
                         so the detailed message below comes from this signed-in page and is replaced only when the stage changes. --}}
                    <section class="card" style="border-color:var(--brand)" x-data="{ msg: @js($state['message'] ?? ''), status: @js($state['status']) }"
                             x-init="setInterval(async () => { try { const r = await fetch('{{ route('update-status') }}', { cache: 'no-store' }); const d = await r.json(); if (d.status !== status) { msg = d.message; status = d.status; if (['done', 'failed'].includes(d.status)) location.reload(); } } catch (e) {} }, 3000)">
                        <div class="card-h">Updating to {{ $state['target']['version'] ?? '' }}…</div>
                        <div style="padding:20px;display:flex;flex-direction:column;gap:12px">
                            <p style="font-size:13.5px" x-text="msg">{{ $state['message'] ?? '' }}</p>
                            <p class="help">The shop shows a short “back soon” page for a minute or two. You can leave this page; the update continues by itself.</p>
                            @if (! $cronOk)
                                <div class="banner-note warn">Nothing has started yet? The scheduler (cron job) is not running on this server. See <strong>Setup → cron</strong> in the install guide.</div>
                            @endif
                        </div>
                    </section>
                @elseif (($state['status'] ?? '') === 'failed')
                    <div class="banner-note bad" style="flex-direction:column;gap:4px">
                        <p class="v">The last update did not finish</p>
                        <p>{{ $state['message'] ?? '' }}</p>
                        <p>Your shop was put back to version {{ $current }} and is online.</p>
                    </div>
                @elseif (($state['status'] ?? '') === 'done' && ! empty($state['installed_at']))
                    <div class="banner-note good"><svg {!! $svg !!}><path d="M20 6 9 17l-5-5"></path></svg> <span>{{ $state['message'] ?? '' }} ({{ \Illuminate\Support\Carbon::parse($state['installed_at'])->diffForHumans() }})</span></div>
                @endif

                @if ($available && ! $busy)
                    <x-admin.settings-card :title="'What is new in '.$latest['version']">
                        <p class="help">{{ $patch ? 'Small fixes' : 'New features' }}@if (! empty($latest['published_at'])) · released {{ \Illuminate\Support\Carbon::parse($latest['published_at'])->toFormattedDateString() }}@endif</p>
                        @if ($notes)
                            <div class="release-notes" style="display:flex;flex-direction:column;gap:8px;font-size:13.5px">{!! $notes !!}</div>
                        @endif
                        @if ($modified)
                            <div class="banner-note warn" style="flex-direction:column;gap:4px">
                                <p class="v">{{ count($modified) }} E-Commerce Kit {{ Str::plural('file', count($modified)) }} were changed on this server.</p>
                                <p>Updating replaces them with the new version. Your changed copies are kept in <span class="code">storage/app/updates/{{ $latest['version'] }}/rollback/</span>. Automatic updates are paused while files are changed.</p>
                                <ul style="max-height:128px;overflow:auto;padding-left:18px;list-style:disc;font-family:ui-monospace,Menlo,Consolas,monospace;font-size:12px">@foreach (array_slice($modified, 0, 50) as $file)<li>{{ $file }}</li>@endforeach</ul>
                            </div>
                        @endif
                    </x-admin.settings-card>
                @endif

                @if ($error)
                    <div class="banner-note bad">{{ $error }}</div>
                @endif

                @if ($blockers)
                    <x-admin.settings-card title="Updates from this page are not possible here">
                        <ul style="padding-left:18px;list-style:disc;display:flex;flex-direction:column;gap:4px;font-size:13.5px">@foreach ($blockers as $reason)<li>{{ $reason }}</li>@endforeach</ul>
                    </x-admin.settings-card>
                @endif
            </div>

            <div style="flex:0 1 340px;min-width:0;display:flex;flex-direction:column;gap:20px">
                <x-admin.settings-card title="Recent releases" pad="8px">
                    @if ($available)
                        <div class="row"><div><p class="v">v{{ $latest['version'] }} <span class="k">{{ $released($latest['published_at'] ?? null) ?: 'New' }}</span></p><p class="help">{{ Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags($notes))), 60) ?: ($patch ? 'Small fixes' : 'New features') }}</p></div></div>
                    @endif
                    <div class="row"><div><p class="v">v{{ $current }} <span class="k">Installed</span></p><p class="help">The version this shop runs now</p></div></div>
                </x-admin.settings-card>

                {{-- Extras: automatic fixes and the scheduler. --}}
                <x-admin.settings-card title="Automatic updates">
                    <x-admin.settings-switch label="Install small fixes automatically" help="Security and bug fixes (like 1.4.2 → 1.4.3) are installed at night, with a backup first and automatic undo if anything fails. Bigger versions always wait for you." wire:model="auto" />
                </x-admin.settings-card>

                <x-admin.settings-card title="Scheduler">
                    <x-slot:actions>
                        @if ($cronOk)<span class="chip c-delivered">Running</span>@else<span class="chip c-pending">Not running</span>@endif
                    </x-slot:actions>
                    @if ($cronOk)
                        <p class="help">Needed for updates, SMS and courier sync. All good.</p>
                    @else
                        <p style="font-size:13.5px">Add this cron job in your hosting panel (every minute):</p>
                        <pre class="code" style="display:block;padding:10px 12px;white-space:pre;overflow-x:auto">* * * * * cd {{ base_path() }} && {{ PHP_BINARY ?: 'php' }} artisan schedule:run >> /dev/null 2>&1</pre>
                    @endif
                    @if (! empty($state['log']))
                        <details>
                            <summary class="v" style="cursor:pointer">Last update log</summary>
                            <pre class="code" style="display:block;margin-top:8px;max-height:256px;overflow:auto;padding:10px 12px;white-space:pre-wrap">{{ implode("\n", $state['log']) }}</pre>
                        </details>
                    @endif
                </x-admin.settings-card>
            </div>
        </div>

        <x-admin.settings-save-bar />
    </form>
</div>
