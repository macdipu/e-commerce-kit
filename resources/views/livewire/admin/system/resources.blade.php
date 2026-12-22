@php
    use App\Domain\Resources\UsageReport as R;

    $words = [
        R::FINE => ['c-delivered', 'Fine', 'Your hosting is coping well', 'Nothing is close to full right now.'],
        R::BUSY => ['c-pending', 'Getting busy', 'Your hosting is getting busy', 'It still works, but keep an eye on what is marked below.'],
        R::OVERLOADED => ['c-failed', 'Overloaded', 'Your hosting is overloaded', 'Visitors may notice slow or failing pages. See what to do below.'],
    ];
    [$stateChip, $stateWord, $headline, $explain] = $words[$state];
    $momentWords = [R::FINE => ['c-delivered', 'Handled well'], R::BUSY => ['c-pending', 'Some slow pages'], R::OVERLOADED => ['c-failed', 'Too much']];
    $tone = [R::FINE => 'var(--good)', R::BUSY => 'var(--accent)', R::OVERLOADED => 'var(--bad)'];
    $work = fn (float $s) => $s >= 90 ? number_format($s / 60, $s >= 600 ? 0 : 1).' min' : number_format($s, $s < 10 ? 1 : 0).' s';
    // A round number above the highest bar; long times in whole minutes.
    $nice = function (float $max, bool $time): float {
        $unit = $time && $max >= 90 ? 60 : 1;
        $step = 10 ** floor(log10(max(1, $max / $unit)));

        return (float) collect([1, 1.2, 1.6, 2, 3, 4, 6, 8, 10])->map(fn ($m) => $m * $step)->first(fn ($v) => $v >= $max / $unit) * $unit;
    };
    $n = count($bars);
    $charts = [
        ['key' => 'seconds', 'title' => 'How long the server worked', 'help' => 'Time spent on making pages and running jobs.', 'format' => $work],
        ['key' => 'visitors', 'title' => 'Visitors', 'help' => 'The most people in any ten minutes. Your team and bots are not counted.', 'format' => fn ($v) => number_format($v)],
    ];
@endphp
<div wire:poll.60s style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end">
        <h1 class="h1">Resource usage</h1>
        <div class="seg-tabs" role="group" aria-label="Period">
            @foreach (R::PERIODS as $key => [$name])
                <button type="button" wire:click="$set('period', '{{ $key }}')" aria-pressed="{{ $period === $key ? 'true' : 'false' }}">{{ $name }}</button>
            @endforeach
        </div>
    </div>

    @unless ($schedulerOk)
        <div class="banner-note warn"><span>Server load and storage are not being measured yet: the scheduler (cron job) has not run in the last 20 minutes. Page visits are still counted. The cron line is on <b>Settings → Updates</b>.</span></div>
    @endunless

    {{-- Right now --}}
    <section class="card" aria-label="Right now">
        <div style="padding:20px;display:flex;flex-direction:column;gap:20px">
            <div style="display:flex;gap:12px;align-items:center;flex-wrap:wrap"><h2 class="h2">{{ $headline }}</h2><span class="chip {{ $stateChip }}">{{ $stateWord }}</span><p class="sub" style="flex-basis:100%">{{ $explain }}</p></div>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:20px">
                @foreach ($signals as $s)
                    <div style="display:flex;flex-direction:column;gap:6px;min-width:0" data-signal>
                        <div style="display:flex;justify-content:space-between;gap:8px"><span>{{ $s['label'] }}</span>@if ($s['percent'] !== null)<b class="v">{{ $s['percent'] }}%</b>@endif</div>
                        @if ($s['percent'] !== null)<div class="bar"><span style="width:{{ min(100, $s['percent']) }}%;background:{{ $tone[$s['state']] }}"></span></div>@endif
                        <p class="k">{{ $s['text'] }}@if ($s['state'] !== R::FINE) · <b style="color:var(--{{ $s['state'] === R::BUSY ? 'warn' : 'bad' }}-ink)">{{ $words[$s['state']][1] }}</b>@endif</p>
                    </div>
                @endforeach
            </div>
            @if ($shared)<p class="help">On shared hosting the processor and memory are shared with other websites, and your host does not show this shop's part. Look at page speed instead, and at “Resource usage” in your hosting panel (cPanel, hPanel) for your plan's limits.</p>@endif
        </div>
    </section>

    {{-- What to do --}}
    <section style="display:flex;flex-direction:column;gap:12px" aria-label="What to do">
        @foreach ($advice as $a)
            <div class="banner-note {{ $a['tone'] }}" style="flex-direction:column;gap:4px"><p class="v">{{ $a['title'] }}</p><p>{{ $a['text'] }}</p></div>
        @endforeach
    </section>

    {{-- Work and visitors over time: the same hours under each other --}}
    <section style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,420px),1fr));gap:20px" aria-label="Over time" x-data="{ hot: null }">
        @foreach ($charts as $c)
            @php
                $top = $nice((float) max(array_column($bars, $c['key']) ?: [0]), $c['key'] === 'seconds');
            @endphp
            <div class="card" style="min-width:0" wire:key="chart-{{ $c['key'] }}-{{ $period }}">
                <div class="card-h">{{ $c['title'] }}</div>
                <div style="padding:12px 20px 16px;position:relative">
                    <p class="help" style="min-height:20px;margin-bottom:8px">{{ $c['help'] }}</p>
                    <div role="img" aria-label="{{ $c['title'] }}, {{ $label }}. The numbers are in the table below." style="display:grid;grid-template-columns:auto minmax(0,1fr);column-gap:8px" @mouseleave="hot = null">
                        <div class="k" style="display:flex;flex-direction:column;justify-content:space-between;text-align:right;height:176px;margin:-8px 0" aria-hidden="true"><span>{{ $c['format']($top) }}</span><span>{{ $c['key'] === 'seconds' || $top >= 2 ? $c['format']($top / 2) : '' }}</span><span>0</span></div>
                        <div style="height:160px;display:flex;align-items:flex-end;background:linear-gradient(var(--line),var(--line)) 0 0/100% 1px no-repeat,linear-gradient(var(--line),var(--line)) 0 50%/100% 1px no-repeat,linear-gradient(var(--line),var(--line)) 0 100%/100% 1px no-repeat">
                            @foreach ($bars as $i => $b)
                                <div style="flex:1 1 0;min-width:0;height:100%;display:flex;align-items:flex-end;justify-content:center;padding:0 1px" @mouseenter="hot = {{ $i }}" @click="hot = {{ $i }}">@if ($b[$c['key']] > 0)<i style="display:block;width:100%;max-width:24px;height:max(2px,{{ round($b[$c['key']] / $top * 100, 1) }}%);background:var(--brand);border-radius:4px 4px 0 0" :style="{ opacity: hot === null || hot === {{ $i }} ? 1 : .45 }"></i>@endif</div>
                            @endforeach
                        </div>
                        <span></span>
                        <div class="k" style="display:flex;justify-content:space-between;margin-top:6px" aria-hidden="true">@foreach ([0, intdiv($n - 1, 3), intdiv(2 * ($n - 1), 3), $n - 1] as $i)<span>{{ $bars[$i]['at']->format($period === 'day' ? 'g a' : 'j M') }}</span>@endforeach</div>
                    </div>
                    @foreach ($bars as $i => $b)
                        <template x-if="hot === {{ $i }}"><div style="position:absolute;top:36px;pointer-events:none;{{ $i < $n / 2 ? 'left:'.round(12 + $i / $n * 82).'%' : 'right:'.round(8 + ($n - 1 - $i) / $n * 88).'%' }};background:var(--surface);border:1px solid var(--line);border-radius:8px;box-shadow:var(--pop-shadow);padding:8px 12px;white-space:nowrap;z-index:2"><p class="k">{{ $b['label'] }}</p><p class="v">{{ $c['format']($b[$c['key']]) }}</p><p class="k">{{ number_format($b['requests']) }} requests · {{ R::seconds($b['average_ms']) }} each</p></div></template>
                    @endforeach
                </div>
            </div>
        @endforeach
    </section>
    <details class="card" style="margin-top:-8px"><summary class="v" style="cursor:pointer;padding:12px 20px">Show the numbers as a table</summary>
        <div class="scroll-x" style="max-height:360px;overflow:auto"><table class="tbl" style="min-width:560px"><thead><tr><th scope="col">When</th><th scope="col">Server worked</th><th scope="col">Most visitors</th><th scope="col">Requests</th><th scope="col">Average</th></tr></thead><tbody>
            @foreach (array_reverse($bars) as $b)<tr><td>{{ $b['label'] }}</td><td>{{ $work($b['seconds']) }}</td><td>{{ number_format($b['visitors']) }}</td><td>{{ number_format($b['requests']) }}</td><td>{{ $b['requests'] ? R::seconds($b['average_ms']) : '-' }}</td></tr>@endforeach
        </tbody></table></div>
    </details>

    {{-- Busy times --}}
    <section class="card" aria-label="Busy times">
        <div class="card-h">Busy times</div>
        @forelse ($moments as $m)
            <div style="padding:16px 20px;border-top:1px solid var(--line);display:flex;flex-direction:column;gap:6px" data-moment>
                <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap"><b class="v">{{ $m['from']->format('D j M, g:i a') }} – {{ $m['to']->format('g:i a') }}</b><span class="chip {{ $momentWords[$m['state']][0] }}">{{ $momentWords[$m['state']][1] }}</span></div>
                <p>@if ($m['times'] && $m['times'] >= 1.5)About {{ $m['times'] >= 10 ? number_format($m['times']) : rtrim(rtrim(number_format($m['times'], 1), '0'), '.') }} times the usual work. @endif Up to {{ number_format($m['visitors']) }} {{ Str::plural('visitor', $m['visitors']) }} in ten minutes, {{ number_format($m['requests']) }} requests, {{ number_format($m['orders']) }} {{ Str::plural('order', $m['orders']) }} placed. Pages took {{ R::seconds($m['average_ms']) }} on average.@if ($m['load'] !== null) The processor reached {{ $m['load'] }}%.@endif</p>
                <p class="k">What was going on: {{ collect($m['doing'])->map(fn ($d) => $d['label'].' '.$d['percent'].'%')->implode(' · ') }}@if ($m['slow']) · {{ number_format($m['slow']) }} slow @endif @if ($m['errors']) · {{ number_format($m['errors']) }} failed @endif</p>
            </div>
        @empty
            <div class="empty"><x-admin.lucide name="check-circle" class="i i-lg" width="22" height="22" /><p>No unusual rush in this period.</p></div>
        @endforelse
    </section>

    <section style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,420px),1fr));gap:20px;align-items:start">
        <div class="card" style="min-width:0">
            <div class="card-h">What uses the most</div>
            <div style="padding:16px 20px;display:flex;flex-direction:column;gap:16px">
                @forelse ($areas as $a)
                    <div style="display:flex;flex-direction:column;gap:6px"><div style="display:flex;justify-content:space-between;gap:12px"><span>{{ $a['label'] }}</span><b class="v">{{ $a['percent'] }}%</b></div><div class="bar"><span style="width:{{ $a['percent'] }}%"></span></div><p class="k">{{ number_format($a['requests']) }} times · {{ R::seconds($a['average_ms']) }} each @if ($a['slow']) · {{ number_format($a['slow']) }} slow @endif</p></div>
                @empty
                    <p class="help">Nothing measured yet. Open a few shop pages and come back.</p>
                @endforelse
            </div>
        </div>
        <div class="card" style="min-width:0">
            <div class="card-h">Where the time goes</div>
            <div style="padding:16px 20px;display:flex;flex-direction:column;gap:16px">
                @forelse ($split as $name => $percent)
                    <div style="display:flex;flex-direction:column;gap:6px"><div style="display:flex;justify-content:space-between;gap:12px"><span>{{ $name }}</span><b class="v">{{ $percent }}%</b></div><div class="bar"><span style="width:{{ $percent }}%"></span></div></div>
                @empty
                    <p class="help">Nothing measured yet.</p>
                @endforelse
                @if ($totals['requests'])<p class="help">{{ number_format($totals['requests']) }} requests, {{ R::seconds($totals['average_ms']) }} on average. The heaviest used {{ number_format($totals['memory_mb']) }} MB of memory. {{ number_format($totals['slow']) }} took over 2 seconds, {{ number_format($totals['errors']) }} failed.</p>@endif
            </div>
        </div>
        <div class="card" style="min-width:0">
            <div class="card-h">What fills the storage</div>
            <div style="padding:16px 20px;display:flex;flex-direction:column;gap:16px">
                @if ($storage)
                    @foreach ($storage['parts'] as $p)
                        <div style="display:flex;flex-direction:column;gap:6px"><div style="display:flex;justify-content:space-between;gap:12px"><span>{{ $p['label'] }}</span><b class="v" style="white-space:nowrap">{{ R::size($p['bytes']) }}</b></div><div class="bar"><span style="width:{{ $p['percent'] }}%"></span></div></div>
                    @endforeach
                    <p class="help">{{ R::size($storage['total']) }} in all. Measured {{ $storage['measured_at']->diffForHumans() }}.</p>
                @else
                    <p class="help">Measured by the scheduler every six hours. Nothing yet.</p>
                @endif
            </div>
        </div>
        <form wire:submit="save" class="card" style="min-width:0">
            <div class="card-h">Your hosting plan</div>
            <div style="padding:16px 20px;display:flex;flex-direction:column;gap:16px">
                <x-admin.settings-field label="Kind of hosting" for="r-hosting" error="hosting">
                    <select id="r-hosting" class="input" wire:model="hosting">
                        <option value="auto">Find out by itself ({{ config('hellosquare.queue_via_cron') ? 'shared hosting' : 'own server' }})</option>
                        <option value="shared">Shared hosting (cPanel, Hostinger …)</option>
                        <option value="own">Own server (VPS, cloud)</option>
                    </select>
                </x-admin.settings-field>
                <x-admin.settings-field label="Storage in your plan (GB)" for="r-disk" error="diskLimit" help="Optional. Write what your host sold you, and this page warns you before it is full.">
                    <input id="r-disk" class="input" type="text" inputmode="decimal" wire:model="diskLimit" placeholder="Example: 20">
                </x-admin.settings-field>
                <button type="submit" class="btn btn-primary" style="align-self:flex-start">Save</button>
            </div>
        </form>
    </section>
</div>
