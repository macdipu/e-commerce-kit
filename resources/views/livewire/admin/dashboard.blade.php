@php
    use App\Domain\Support\Money;
    use App\Domain\Support\Phone;
    use Illuminate\Support\Carbon;
    use Illuminate\Support\Str;

    $first = Str::before(auth()->user()->name, ' ');
    $hour = (int) now()->format('G');
    $greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
    $periodName = ['today' => 'today', '7d' => 'last 7 days', '30d' => 'last 30 days'][$period];
    // Short taka for chart axes: ৳48k, ৳1.2L.
    $short = function (int $poisha): string {
        $t = $poisha / 100;

        return $t >= 100000 ? rtrim(rtrim(number_format($t / 100000, 1), '0'), '.').'L' : ($t >= 1000 ? rtrim(rtrim(number_format($t / 1000, 1), '0'), '.').'k' : number_format($t));
    };
    $payLabel = fn ($o) => strtolower((string) $o->payment_method) === 'cod'
        ? ($o->payment_status === 'paid' ? 'Cash on delivery (paid)' : 'Cash on delivery')
        : Str::headline((string) $o->payment_method).($o->payment_status === 'paid' ? ' (paid)' : '');
    $initials = fn (?string $name) => collect(preg_split('/\s+/', trim((string) $name)) ?: [])->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('') ?: '?';
    // 01711-223344, as the design writes phone numbers.
    $phone = fn (?string $p) => $can['phone'] ? (preg_match('/^\d{11}$/', (string) $p) ? substr($p, 0, 5).'-'.substr($p, 5) : (string) $p) : Phone::mask($p);
    $toneVar = ['accent' => 'var(--accent)', 'brand' => 'var(--brand)', 'violet' => '#7C6CF0', 'good' => 'var(--good)', 'bad' => 'var(--bad)'];
    $attIcon = ['cube' => 'package'];
    // Smooth line through points (Catmull-Rom as cubic curves).
    $curve = function (array $p, float $floor = INF): string {
        $d = 'M'.round($p[0][0], 1).' '.round($p[0][1], 1);
        for ($i = 0; $i < count($p) - 1; $i++) {
            $p0 = $p[max(0, $i - 1)]; $p1 = $p[$i]; $p2 = $p[$i + 1]; $p3 = $p[min(count($p) - 1, $i + 2)];
            $c1 = [$p1[0] + ($p2[0] - $p0[0]) / 6, min($floor, $p1[1] + ($p2[1] - $p0[1]) / 6)];
            $c2 = [$p2[0] - ($p3[0] - $p1[0]) / 6, min($floor, $p2[1] - ($p3[1] - $p1[1]) / 6)];
            $d .= ' C'.round($c1[0], 1).' '.round($c1[1], 1).' '.round($c2[0], 1).' '.round($c2[1], 1).' '.round($p2[0], 1).' '.round($p2[1], 1);
        }

        return $d;
    };
@endphp

<div style="display:flex;flex-direction:column;gap:24px" wire:poll.30s.visible>
    {{-- Greeting only, no line under it (owner's choice). --}}
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;align-items:flex-end;justify-content:space-between">
        {{-- Wider screens greet by name; phones show "Dashboard" with today's date and weekday. --}}
        <h1 class="h1 dash-greet">{{ $greeting }}, {{ $first }}</h1>
        <div class="dash-title-m">
            <h1 class="h1">Dashboard</h1>
            <p class="sub" style="display:flex;align-items:center;gap:6px;white-space:nowrap"><x-admin.lucide name="calendar" class="i i-sm" width="16" height="16" /> {{ bn_today() }}</p>
        </div>
        <div class="dash-actions" style="display:flex;gap:12px;flex-wrap:wrap">
            <x-admin.select-menu label="Period:" model="period" :value="$period" :options="['today' => 'Today', '7d' => 'Last 7 days', '30d' => 'Last 30 days']" />
            @if ($canCreate)
                <a href="{{ route('admin.orders.create') }}" wire:navigate class="btn btn-primary"><x-admin.lucide name="plus" /> New order</a>
            @endif
        </div>
    </div>

    {{-- Row 1: today + status mix + two stats --}}
    @if ($strip && ($can['money'] || $can['orders']))
        <section class="dash-glance" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:16px" aria-label="At a glance, {{ $periodName }}">
            @if ($can['money'])
                @php
                    $salesNow = $strip['sales'][0];
                @endphp
                <div class="navy" style="padding:20px;display:flex;flex-direction:column;gap:16px">
                    <div style="display:flex;justify-content:space-between;align-items:center">
                        <span class="tile t-green"><x-admin.lucide name="wallet" class="i i-lg" width="22" height="22" /></span>
                        @if ($can['orders'])<a href="{{ route('admin.orders.index') }}" wire:navigate class="btn btn-sm" style="background:var(--brand);color:#fff">View orders</a>@endif
                    </div>
                    <div><p style="opacity:.85">Sales {{ $periodName }}</p><p class="num" style="font-size:34px">{{ Money::format($salesNow) }}</p></div>
                    <div><p style="opacity:.85">Sales this month so far</p><p class="num">{{ Money::format($monthSales) }}</p></div>
                </div>
            @endif

            @if ($mixData)
                @php
                    $c = 2 * M_PI * 62;
                    $segments = [['Delivered', $mixData['delivered'], 'var(--brand)'], ['In progress', $mixData['progress'], 'var(--accent)'], ['Cancelled / returned', $mixData['closed'], 'var(--bad)']];
                    $offset = 0;
                @endphp
                <div class="card" style="display:flex;flex-direction:column">
                    <div class="card-h">Order statistics
                        <span class="sp sub" style="font-size:13px;font-weight:400">{{ ucfirst($periodName) }}</span>
                    </div>
                    <div style="padding:16px 20px;display:flex;flex-direction:column;align-items:center;gap:14px">
                        <svg viewBox="0 0 200 200" width="168" height="168" role="img" aria-label="{{ number_format($mixData['total']) }} orders: {{ $mixData['delivered'] }} delivered, {{ $mixData['progress'] }} in progress, {{ $mixData['closed'] }} cancelled or returned">
                            <g fill="none" stroke-width="26" transform="rotate(-90 100 100)">
                                @if ($mixData['total'] === 0)<circle cx="100" cy="100" r="62" stroke="var(--surface-2)"></circle>@endif
                                @foreach ($segments as [$label, $n, $color])
                                    @if ($n > 0)
                                        @php $len = $n / $mixData['total'] * $c; @endphp
                                        <circle cx="100" cy="100" r="62" stroke="{{ $color }}" stroke-dasharray="{{ round($len, 2) }} {{ round($c, 2) }}" stroke-dashoffset="{{ round(-$offset, 2) }}"><title>{{ $label }}: {{ $n }}</title></circle>
                                        @php $offset += $len; @endphp
                                    @endif
                                @endforeach
                            </g>
                            <text x="100" y="98" text-anchor="middle" font-size="26" font-weight="600" fill="var(--ink)">{{ number_format($mixData['total']) }}</text>
                            <text x="100" y="118" text-anchor="middle" font-size="11" fill="var(--muted)">orders</text>
                        </svg>
                    </div>
                    {{-- Parcels and their value: with the courier now, delivered in the period, coming back now.
                         The taka value shows only to people who may see money. --}}
                    @if ($parcels)
                        <div style="border-top:1px solid var(--line);margin-top:auto" aria-label="Parcels and their value">
                            @foreach ($parcels as $p)
                                <a href="{{ route('admin.orders.index', $p['params']) }}" wire:navigate data-parcel="{{ $p['key'] }}"
                                   style="display:flex;align-items:center;gap:10px;padding:10px 20px;{{ $loop->last ? '' : 'border-bottom:1px solid var(--line);' }}">
                                    <i style="width:10px;height:10px;border-radius:50%;flex:none;background:{{ $toneVar[$p['tone']] }}"></i>
                                    <span class="v" style="flex:1;min-width:0">{{ $p['label'] }}</span>
                                    <b class="v" style="min-width:36px;text-align:right">{{ number_format($p['count']) }}</b>
                                    @if ($can['money'])<b class="v" data-parcel-amount style="min-width:92px;text-align:right">{{ Money::format($p['amount']) }}</b>@endif
                                </a>
                            @endforeach
                        </div>
                    @endif
                </div>
            @endif

            @if ($can['orders'])
                @php
                    // "Sales" above already counts placed orders, so this card shows the next step:
                    // orders confirmed by call in the period, and how many still wait for a courier.
                    $oNow = $strip['confirmed'][0];
                    $rates = $strip['rates'];
                    $retDelta = ($rates['returned'] !== null && ($prevRates['returned'] ?? null) !== null) ? round($rates['returned'] - $prevRates['returned'], 1) : null;
                @endphp
                <div class="dash-stack" style="display:flex;flex-direction:column;gap:16px">
                    <div class="card" style="padding:16px 20px;display:flex;gap:16px;align-items:center;flex:1" data-card="confirmed">
                        <span class="tile t-orange"><x-admin.lucide name="check" class="i i-lg" width="22" height="22" /></span>
                        <div style="display:flex;flex-direction:column;gap:2px;min-width:0"><span class="sub">Confirmed {{ $periodName }}</span>
                            <span style="display:flex;gap:10px;align-items:baseline;flex-wrap:wrap"><span class="num">{{ number_format($oNow) }}</span>@if ($can['money'])<span class="v">{{ Money::format($strip['confirmedValue']) }}</span>@endif</span>
                            <a href="{{ route('admin.orders.index', ['queue' => 'book']) }}" wire:navigate class="link k">{{ number_format($strip['toBook']) }} waiting to ship</a></div>
                    </div>
                    <div class="card" style="padding:16px 20px;display:flex;gap:16px;align-items:center;flex:1">
                        <span class="tile t-violet"><x-admin.lucide name="truck" class="i i-lg" width="22" height="22" /></span>
                        <div style="display:flex;flex-direction:column;gap:2px"><span class="sub">Delivery success {{ $periodName }}</span><span class="num">{{ $rates['delivered'] !== null ? $rates['delivered'].'%' : '—' }}</span>
                        <span class="sub" style="display:flex;gap:8px;align-items:center">
                            @if ($rates['returned'] !== null)
                                Returns {{ $rates['returned'] }}%
                                {{-- More returns is bad: red when up. --}}
                                @if ($retDelta !== null && $retDelta != 0)<span @class(['delta', 'neg' => $retDelta > 0]) title="Change against the same length of time just before"><x-admin.lucide :name="$retDelta > 0 ? 'arrow-up' : 'arrow-down'" class="i i-sm" width="16" height="16" /> {{ abs($retDelta) }}%</span>@endif
                            @else
                                No finished deliveries yet
                            @endif
                        </span></div>
                    </div>
                </div>
            @endif
        </section>
    @endif

    {{-- Needs attention (Attention: only what this person may act on) --}}
    @if ($attention)
        <section class="card" aria-label="Needs your attention">
            <div class="card-h">Needs your attention</div>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr))">
                @foreach ($attention as $item)
                    <a href="{{ route($item['route'], $item['params']) }}" wire:navigate style="padding:18px 20px;display:flex;flex-direction:column;gap:6px;{{ $loop->last ? '' : 'border-right:1px solid var(--line);' }}border-bottom:1px solid var(--line)">
                        <span class="k" style="display:flex;gap:6px;align-items:center"><x-admin.lucide :name="$attIcon[$item['icon']] ?? $item['icon']" class="i i-sm" width="16" height="16" /> {{ $item['label'] }}</span><span class="num" @if ($item['tone'] === 'bad') style="color:var(--bad-ink)" @endif>{{ number_format($item['count']) }}</span><span class="link v">{{ $item['hint'] }}</span></a>
                @endforeach
            </div>
        </section>
    @endif

    {{-- Visitors: who came to the shop in the Period and what they did (Reports\StoreVisits) --}}
    @if ($traffic)
        @php
            $duration = fn (int $s) => $s >= 60 ? intdiv($s, 60).'m '.($s % 60).'s' : $s.'s';
            $visitCards = [
                ['users', 'Total visitors', number_format($traffic['visitors']), 'People who opened the shop (each counted once a day)'],
                ['search', 'Organic visitors', number_format($traffic['organic']), 'Came from Google, social posts, links or typed the address'],
                ['megaphone', 'Visitors from ads', number_format($traffic['ads']), 'Came from an ad link (Google or TikTok ads, or a link tagged utm_medium=paid / cpc)'],
                ['clock', 'Time spent per visitor', $duration($traffic['seconds']), 'Average time the shop was on their screen'],
                ['check', 'Clicks per visitor', number_format($traffic['clicks'], 1), 'Average clicks or taps on shop pages'],
                ['eye', 'Page views per visitor', number_format($traffic['pages'], 1), 'Average pages opened'],
            ];
        @endphp
        <section aria-label="Visitors, {{ $periodName }}" class="visit-cards">
            @foreach ($visitCards as [$icon, $label, $shown, $help])
                <div class="card" style="padding:16px;display:flex;flex-direction:column;gap:6px" title="{{ $help }}">
                    <span class="sub" style="display:flex;gap:6px;align-items:center"><x-admin.lucide :name="$icon" class="i i-sm" width="16" height="16" /> {{ $label }}</span>
                    <span class="num">{{ $shown }}</span>
                    <span class="k">{{ ucfirst($periodName) }}</span>
                </div>
            @endforeach
        </section>
    @endif

    {{-- Chart + sources --}}
    @if ($weeks || $can['orders'])
        <section style="display:flex;flex-wrap:wrap;gap:16px">
            @if ($weeks)
                @php
                    $monthly = $growth === 'monthly';
                    $n = count($weeks['this']);
                    $peak = max(1, max(array_merge($weeks['this'], $weeks['last'])));
                    // Round the top of the axis up to a tidy number.
                    $mag = 10 ** max(0, (int) floor(log10($peak)));
                    $top = (int) (ceil($peak / $mag) * $mag);
                    $x = fn (int $i) => 70 + $i * (600 / max(1, $n - 1));
                    $y = fn (int $v) => 220 - $v / $top * 200;
                    $line = fn (array $vals) => $curve(array_map(fn ($v, $i) => [$x($i), $y($v)], $vals, array_keys($vals)), 220);
                    $best = array_search(max($weeks['this']), $weeks['this'], true);
                    $bx = $x($best);
                    $by = $y($weeks['this'][$best]);
                    $tx = $bx + 144 > 690 ? $bx - 144 : $bx + 16;
                @endphp
                <div class="card" style="flex:2 1 460px;min-width:0">
                    <div class="card-h">Sales growth <span class="sub" style="display:flex;gap:14px;font-weight:400;font-size:13px;margin-left:8px"><span style="display:inline-flex;gap:6px;align-items:center"><i style="width:10px;height:3px;background:var(--brand)"></i>{{ $monthly ? 'Last 30 days' : 'This week' }}</span><span style="display:inline-flex;gap:6px;align-items:center"><i style="width:10px;height:3px;background:var(--good)"></i>{{ $monthly ? '30 days before' : 'Last week' }}</span></span>
                        <label class="select sp" style="height:32px;font-size:13px">
                            <select wire:model.live="growth" style="height:30px" aria-label="Sales growth span">
                                <option value="weekly">Weekly</option>
                                <option value="monthly">Monthly</option>
                            </select>
                        </label>
                    </div>
                    <div style="padding:12px 20px 16px">
                        <svg viewBox="0 0 700 270" width="100%" role="img" aria-label="Sales by day: {{ $monthly ? 'last 30 days' : 'this week' }} {{ Money::format($weeks['thisTotal']) }}, {{ $monthly ? 'the 30 days before' : 'last week' }} {{ Money::format($weeks['lastTotal']) }}" style="display:block;max-width:100%">
                            <g stroke="var(--line)" stroke-width="1"><path d="M48 20H690M48 70H690M48 120H690M48 170H690M48 220H690"></path></g>
                            <g fill="var(--muted)" font-size="11" text-anchor="end">@foreach (range(0, 4) as $g)<text x="40" y="{{ 24 + $g * 50 }}">{{ $short((int) round($top * (4 - $g) / 4)) }}</text>@endforeach</g>
                            <g fill="var(--muted)" font-size="11" text-anchor="middle">
                                @foreach ($weeks['days'] as $i => $day)
                                    @if (! $monthly || $i % 5 === 4 || $i === 0)<text x="{{ round($x($i), 1) }}" y="250">{{ $monthly ? Carbon::parse($day)->format('j M') : Carbon::parse($day)->format('D') }}</text>@endif
                                @endforeach
                            </g>
                            <path d="{{ $line($weeks['this']) }}" fill="none" stroke="var(--brand)" stroke-width="2.5"></path>
                            <path d="{{ $line($weeks['last']) }}" fill="none" stroke="var(--good)" stroke-width="2.5"></path>
                            @if ($weeks['this'][$best] > 0)
                                <path d="M{{ round($bx, 1) }} {{ round($by, 1) }}V220" stroke="var(--muted)" stroke-dasharray="4 4"></path><circle cx="{{ round($bx, 1) }}" cy="{{ round($by, 1) }}" r="5" fill="var(--brand)" stroke="#fff" stroke-width="2"></circle>
                                <g transform="translate({{ round($tx, 1) }} {{ round(max(4, $by - 26), 1) }})"><rect width="128" height="46" rx="8" fill="var(--surface-2)" stroke="var(--line)"></rect><text x="12" y="19" font-size="11" fill="var(--ink-2)">{{ Carbon::parse($weeks['days'][$best])->format($monthly ? 'D, j M' : 'l, j M') }}</text><text x="12" y="37" font-size="16" font-weight="600" fill="var(--ink)">{{ Money::format($weeks['this'][$best]) }}</text></g>
                            @endif
                        </svg>
                    </div>
                </div>
            @endif

            @if ($can['orders'])
                @php $barTone = ['web' => 'var(--brand)', 'landing' => 'var(--good)', 'phone' => 'var(--accent)', 'admin' => 'var(--link)', 'other' => '#7C6CF0']; @endphp
                <div class="card" style="flex:1 1 300px;min-width:0">
                    <div class="card-h">Where orders come from</div>
                    <div style="padding:16px 20px;display:flex;flex-direction:column;gap:16px">
                        @foreach ($sources as $s)
                            <div style="display:flex;flex-direction:column;gap:6px" title="{{ number_format($s['count']) }} {{ Str::plural('order', $s['count']) }}"><div style="display:flex;justify-content:space-between"><span>{{ $s['label'] }}</span><b class="v">{{ $s['percent'] }}%</b></div><div style="height:8px;border-radius:4px;background:var(--surface-2)"><div style="width:{{ $s['percent'] }}%;height:100%;border-radius:4px;background:{{ $barTone[$s['key']] ?? 'var(--muted)' }}"></div></div></div>
                        @endforeach
                        <p class="help">{{ $sources ? 'Share of orders in the last 30 days.' : 'No orders in the last 30 days yet.' }}</p>
                    </div>
                </div>
            @endif
        </section>
    @endif

    {{-- Recent orders --}}
    @if ($can['orders'])
        <section class="card" aria-label="Recent orders">
            <div class="card-h">Recent orders @if ($newLastHour)<span class="chip c-confirmed" style="margin-left:4px" title="Placed in the last hour">+{{ $newLastHour }} new</span>@endif<a href="{{ route('admin.orders.index') }}" wire:navigate class="btn btn-primary btn-sm sp">View all orders</a></div>
            @if ($recent->isEmpty())
                <div class="empty"><x-admin.lucide name="cart" class="i i-lg" width="22" height="22" /><p>No orders yet. New orders show here as they come in.</p></div>
            @else
                <div class="scroll-x">
                    <table class="tbl" style="min-width:860px">
                        <thead><tr><th scope="col" style="width:12%">Order</th><th scope="col" style="width:26%">Customer</th><th scope="col" style="width:12%">Total</th><th scope="col" style="width:14%">Payment</th><th scope="col" style="width:14%">Courier</th><th scope="col" style="width:14%">Status</th><th scope="col" style="width:8%"><span class="sr-only">Actions</span></th></tr></thead>
                        <tbody>
                            @foreach ($recent as $o)
                                @php $parcel = $o->shipments->first(); @endphp
                                <tr wire:key="recent-{{ $o->id }}">
                                    <td style="white-space:nowrap"><a href="{{ route('admin.orders.show', $o) }}" wire:navigate title="Placed {{ $o->placed_at?->format('j M, g:i a') }}">{{ $o->order_number }}</a></td>
                                    <td><div style="display:flex;gap:10px;align-items:center"><span class="ava">{{ $initials($o->shipping_name) }}</span><div><div class="v">{{ $o->shipping_name }}</div><div class="k">{{ $phone($o->shipping_phone) }}</div></div></div></td>
                                    <td>{{ Money::format($o->total) }}</td>
                                    <td>{{ $payLabel($o) }}</td>
                                    <td>{{ $parcel ? Str::headline($parcel->courier) : 'Not booked' }}</td>
                                    <td><span class="{{ $o->status->chipClass() }}">{{ $o->status->label() }}</span></td>
                                    <td>
                                        <div style="position:relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false">
                                            <button type="button" class="icon-btn" aria-label="Row actions for {{ $o->order_number }}" :aria-expanded="open" @click="open = !open"><x-admin.lucide name="more" /></button>
                                            <div x-cloak x-show="open" class="pop" style="right:calc(100% + 4px);{{ $loop->last ? 'bottom:0' : 'top:0' }}" role="menu">
                                                <a href="{{ route('admin.orders.show', $o) }}" wire:navigate class="pop-i" role="menuitem">Open order</a>
                                                <a href="{{ route('admin.orders.invoices', ['ids' => $o->id]) }}" target="_blank" rel="noopener" class="pop-i" role="menuitem">Print invoice</a>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    @endif

    {{-- Extras below the design: setup steps, couriers, money and stock --}}
    @if ($checklist)
        @php $left = collect($checklist)->where('done', false); @endphp
        <details class="card">
            <summary class="card-h" style="cursor:pointer;list-style:none;border-bottom:0">
                <span class="tile t-orange" style="width:32px;height:32px"><x-admin.lucide name="info" /></span>
                <span>Finish setting up your store</span>
                <span class="sub" style="font-weight:400">{{ count($checklist) - $left->count() }} of {{ count($checklist) }} done</span>
                <span class="btn btn-ghost btn-sm sp">Show steps</span>
            </summary>
            <div class="card-b" style="padding-top:0">
                @foreach ($left as $item)
                    <div class="row">
                        <div><p class="v">{{ $item['label'] }}</p><p class="help">{{ $item['help'] }}</p></div>
                        @if ($item['route'] && Route::has($item['route']))
                            <a href="{{ route($item['route']) }}" wire:navigate class="btn btn-primary btn-sm">Set up</a>
                        @endif
                    </div>
                @endforeach
            </div>
        </details>
    @endif

    @if ($can['orders'] || $stock)
        <section style="display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:16px;align-items:start">
            @if ($can['orders'])
                <div class="card">
                    <div class="card-h">Courier performance <span class="sp k" style="font-weight:400">{{ ucfirst($periodName) }}</span></div>
                    <div class="card-b" style="padding-top:4px;padding-bottom:8px">
                        @forelse ($couriers as $c)
                            <div class="row">
                                <div style="display:flex;gap:12px;align-items:center">
                                    <span class="ava">{{ mb_strtoupper(mb_substr($c['courier'], 0, 1)) }}</span>
                                    <div><p class="v">{{ Str::headline($c['courier']) }}</p><p class="k">{{ $c['sent'] }} sent</p></div>
                                </div>
                                <b @class(['v', 'bad' => $c['rate'] !== null && $c['rate'] < 85, 'good' => $c['rate'] !== null && $c['rate'] >= 85, 'muted' => $c['rate'] === null])>{{ $c['rate'] !== null ? $c['rate'].'% delivered' : 'in progress' }}</b>
                            </div>
                        @empty
                            <p class="muted" style="padding:12px 0">No parcels booked {{ $periodName }}.</p>
                        @endforelse
                        <div class="row"><span class="sub">On the way now</span><b class="v">{{ number_format($inTransit) }}</b></div>
                    </div>
                </div>
            @endif

            @if ($stock)
                <div class="card">
                    <div class="card-h">Inventory</div>
                    <div class="card-b" style="padding-top:4px;padding-bottom:8px">
                        <a href="{{ route('admin.products.index', ['tab' => 'out']) }}" wire:navigate class="row"><span class="sub">Out of stock</span><b @class(['v', 'bad' => $stock['out'] > 0])>{{ $stock['out'] }}</b></a>
                        <a href="{{ route('admin.products.index', ['tab' => 'low']) }}" wire:navigate class="row"><span class="sub">Low stock</span><b class="v">{{ $stock['low'] }}</b></a>
                        <div class="row"><span class="sub">Pre-order waitlist</span><b class="v">{{ $stock['waitlist'] }}</b></div>
                        <div class="row"><span class="sub">Waiting for restock SMS</span><b class="v">{{ $stock['backInStock'] }}</b></div>
                    </div>
                </div>
            @endif
        </section>
    @endif
</div>
