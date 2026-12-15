<div x-data
     x-on:fraud-alarm.window="
        const main = document.getElementById('main') ?? $el;
        main.classList.remove('hs-shake'); void main.offsetWidth; main.classList.add('hs-shake');
        setTimeout(() => main.classList.remove('hs-shake'), 700);
        if (navigator.vibrate) navigator.vibrate([180, 80, 180, 80, 260]);
     " style="display:flex;flex-direction:column;gap:20px">
    @php
        $shield = '<svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"></path><path d="m9 12 2 2 4-4"></path></svg>';
    @endphp
    <div data-page-head style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px">
        <h1 class="h1">Fraud check</h1>
        @if ($steadfast['accounts'] > 0)
            {{-- Steadfast searches left today across the saved accounts (each account has its own daily limit). --}}
            @php $sf = $steadfast; $low = $sf['unknown'] === 0 && $sf['left'] === 0; @endphp
            <span class="fc-quota" role="status" title="{{ $sf['accounts'] }} Steadfast {{ $sf['accounts'] === 1 ? 'account' : 'accounts' }}@if ($sf['resting']), {{ $sf['resting'] }} used up for today @endif @if ($sf['unknown']) · {{ $sf['unknown'] }} not used yet, so its limit is not known @endif"
                  style="display:inline-flex;align-items:center;gap:10px;padding:6px 12px;border:1px solid var(--line);border-radius:999px;background:var(--surface);font-size:13px;white-space:nowrap">
                <b>Steadfast</b>
                <span class="k">{{ $sf['accounts'] }} {{ $sf['accounts'] === 1 ? 'account' : 'accounts' }}</span>
                <span style="width:1px;height:14px;background:var(--line)" aria-hidden="true"></span>
                <span @style(['color:var(--bad-ink)' => $low, 'color:var(--good-ink)' => ! $low])><b>{{ $sf['left'] }}{{ $sf['unknown'] ? '+' : '' }}</b>@if ($sf['limit']) / {{ $sf['limit'] }}@endif searches left today</span>
            </span>
        @endif
    </div>

    {{-- One wide rounded search bar (like a web search box): type or paste, then check. --}}
    <form wire:submit="check" class="fc-search" x-data="{
            pasting: false, noClipboard: false,            async pasteAndSearch() {
                this.noClipboard = false;
                try {
                    const text = await navigator.clipboard.readText();
                    if (! text.trim()) { this.noClipboard = true; return; }
                    this.pasting = true;
                    await $wire.usePasted(text);
                } catch (e) {
                    this.noClipboard = true; $refs.box.focus();
                } finally { this.pasting = false; }
            }
        }">
        <div class="fc-bar">
            <svg class="i fc-ico" width="20" height="20" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><path d="m20 20-3.5-3.5"></path></svg>
            <textarea x-ref="box" rows="1" wire:model="phone" autofocus aria-label="Customer phone number" placeholder="Phone number"
                      @keydown.enter.prevent="$el.form.requestSubmit()" @error('phone') aria-invalid="true" @enderror></textarea>
            <button type="button" @click="pasteAndSearch()" :disabled="pasting" class="btn btn-ghost fc-paste" aria-label="Paste & search" title="Paste & search"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><rect x="8" y="2" width="8" height="4" rx="1"></rect><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"></path></svg> <span x-text="pasting ? 'Searching…' : 'Paste & search'">Paste & search</span></button>
            <button type="submit" class="btn btn-primary fc-go" aria-label="Check number" title="Check number" wire:loading.attr="disabled" wire:target="check,refresh,usePasted,pick"><span class="fc-shield">{!! $shield !!}</span><svg class="i fc-mag" width="20" height="20" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><path d="m20 20-3.5-3.5"></path></svg> <span wire:loading.remove wire:target="check">Check number</span><span wire:loading wire:target="check">Checking…</span></button>
        </div>
        <p x-show="noClipboard" x-cloak class="help">Paste with Ctrl+V (or long-press → Paste), then Check number.</p>
        @error('phone')<p class="err">{{ $message }}</p>@enderror
        @if ($found)
            <div class="banner-note" role="status" style="flex-direction:column">
                <p class="v">{{ count($found) }} numbers found. Pick one:</p>
                <div style="display:flex;flex-wrap:wrap;gap:8px">
                    @foreach ($found as $number)
                        <button type="button" wire:click="pick('{{ $number }}')" class="btn btn-ghost btn-sm">{{ $number }}</button>
                    @endforeach
                </div>
            </div>
        @endif
    </form>

    @if ($result)
        @php
            $v = $result['verdict'];
            $level = ['red' => ['high', $v[0] === 'High risk' ? 'High risk: call first' : $v[0]], 'amber' => ['med', $v[0]], 'green' => ['', $v[0]], 'stone' => ['none', $v[0]]][$v[1]];
            $returned = $result['total'] - $result['delivered'];
            $rateClass = fn (?int $p) => $p === null ? 'none' : ($p < 50 ? 'high' : ($p < 70 ? 'med' : ''));
            $own = $result['own'];
        @endphp

        <section style="display:flex;flex-wrap:wrap;gap:20px;align-items:stretch" aria-label="Result">
            <div class="card" style="flex:1 1 320px;min-width:0" aria-live="polite">
                <div class="card-h">Result <span class="risk {{ $level[0] }} sp">{{ $level[1] }}</span></div>
                <div class="fc-res" style="padding:24px;display:flex;gap:24px;align-items:center;flex-wrap:wrap">
                    <x-admin.success-ring :percent="$result['percent']" :size="120" :stroke="4.3" title="Parcels received" />
                    <div style="display:flex;flex-direction:column;gap:6px;min-width:0">
                        <p class="v" style="font-size:18px">@if ($result['total'] > 0)Delivered {{ number_format($result['delivered']) }} · Returned {{ number_format($returned) }} · Total {{ number_format($result['total']) }}@else{{ $v[0] }}@endif</p>
                        @if ($result['customerName'])<p class="k" title="Name at {{ $result['customerName']['from'] }}">{{ $result['customerName']['name'] }}</p>@endif
                        @if ($result['reports'])
                            <p class="sub bad">{{ $result['reports'] }} fraud {{ $result['reports'] === 1 ? 'report' : 'reports' }}</p>
                        @endif
                    </div>
                </div>
                @if ($canManageList)
                    <div class="fc-acts" style="display:flex;gap:12px;padding:0 24px 24px;flex-wrap:wrap">
                        @if ($result['listed'])
                            <button type="button" wire:click="unblockNumber" wire:confirm="Remove this number from the blocklist?" class="btn btn-ghost">Unblock number</button>
                        @else
                            <button type="button" wire:click="blockNumber" wire:confirm="Block this number? New orders from it will wait for your review." class="btn btn-danger">Block this number</button>
                        @endif
                        @if ($result['trusted'])
                            <button type="button" wire:click="untrustNumber" class="btn btn-ghost">Remove trust</button>
                        @elseif (! $result['listed'])
                            <button type="button" wire:click="trustNumber" wire:confirm="Trust this number? Checkout will let it order with cash on delivery without fraud checks." class="btn btn-ghost">Mark as trusted</button>
                        @endif
                        <input type="text" wire:model="listNote" placeholder="Reason (optional), e.g. refused 3 parcels" class="input" style="flex:1 1 220px" aria-label="Reason (optional)">
                        @error('listNote')<p class="err" style="flex-basis:100%">{{ $message }}</p>@enderror
                    </div>
                @else
                    <p class="help" style="padding:0 24px 24px">To block or trust a number, ask someone who manages fraud rules.</p>
                @endif
                @if ($result['trusted'])
                    <div style="padding:0 24px 24px"><div class="banner-note good"><span>Marked as trusted{{ $result['trusted']['by'] ? ' by '.$result['trusted']['by'] : '' }}{{ $result['trusted']['at'] ? ' on '.$result['trusted']['at'] : '' }}. Checkout lets this number through.@if ($result['trusted']['note']) “{{ $result['trusted']['note'] }}”@endif</span></div></div>
                @endif
            </div>

            <div class="card" style="flex:2 1 480px;min-width:0;overflow:hidden">
                @php $cache = $result['cache'] ?? null; @endphp
                <div class="card-h">Record by courier
                    <span class="sp" style="display:inline-flex;align-items:center;gap:8px">
                    @if ($cache && $cache['count'] > 0)
                        <span class="chip c-hold" title="Saved {{ $cache['at'] }}">From cache</span>
                    @elseif ($cache && $result['rows'])
                        <span class="chip c-delivered">New search</span>
                    @endif
                    <button type="button" wire:click="refresh" class="btn btn-ghost btn-sm" wire:loading.attr="disabled" wire:target="refresh" title="Skip the saved copy and ask the couriers again now (uses courier checks)"><span wire:loading.remove wire:target="refresh">Fresh check</span><span wire:loading wire:target="refresh">Asking…</span></button>
                    </span>
                </div>
                @if ($result['noSources'])
                    <div class="banner-note warn" style="margin:16px"><span>No courier set up. @if ($canSetUp)<a href="{{ route('admin.settings.courier-records') }}" wire:navigate class="link">Set up</a>@else Ask an admin.@endif</span></div>
                @endif
                <div class="scroll-x"><table class="tbl fc-tbl" style="min-width:480px">
                    <thead><tr><th scope="col" style="width:34%">Courier</th><th scope="col" style="width:16%"><span class="fc-l">Parcels</span><span class="fc-s" title="Parcels">Total</span></th><th scope="col" style="width:18%"><span class="fc-l">Delivered</span><span class="fc-s" title="Delivered">Deliv.</span></th><th scope="col" style="width:16%"><span class="fc-l">Returned</span><span class="fc-s" title="Returned">Ret.</span></th><th scope="col" style="width:16%"><span class="fc-l">Success</span><span class="fc-s" title="Success">Rate</span></th></tr></thead>
                    <tbody>
                        @foreach ($result['rows'] as $row)
                            <tr wire:key="cc-{{ $row['key'] }}">
                                <td><span class="v">{{ $row['name'] }}</span>@if ($row['checked'])<br><span class="k fc-age" title="{{ $row['saved'] ? 'Saved answer from an earlier check (cache). Press Fresh check for a live one.' : 'Live answer from the courier just now.' }}">{{ $row['saved'] ? 'Saved' : 'Live' }} · {{ $row['checked'] }}</span>@endif</td>
                                @if ($row['total'] !== null)
                                    <td>{{ $row['total'] }}</td>
                                    <td>{{ $row['delivered'] }}</td>
                                    <td>{{ $row['cancelled'] }}</td>
                                    <td>
                                        @if ($row['total'] === 0)
                                            <span class="muted">No parcels yet</span>
                                        @else
                                            <span class="risk {{ $rateClass($row['percent']) }}">{{ $row['percent'] !== null ? $row['percent'].'%' : '—' }}</span>@if ($row['estimated'])<span class="k"> estimated</span>@endif
                                        @endif
                                        @if ($row['reports'])
                                            <p class="k bad">{{ $row['reports'] }} fraud {{ $row['reports'] === 1 ? 'report' : 'reports' }}</p>
                                        @elseif ($row['label'])
                                            <p @class(['k', 'bad' => $row['level'] === 'bad', 'good' => $row['level'] === 'good'])>{{ $row['label'] }}</p>
                                        @endif
                                    </td>
                                @else
                                    <td colspan="3" class="muted" title="{{ $row['name'] }} did not share parcel counts with this merchant account, only its rating. Accounts that get counts from {{ $row['name'] }} see them here.">Count not available</td>
                                    <td>
                                        @if ($row['reports'])
                                            <p class="k bad">{{ $row['reports'] }} fraud {{ $row['reports'] === 1 ? 'report' : 'reports' }}</p>
                                        @elseif ($row['label'])
                                            <p @class(['k', 'bad' => $row['level'] === 'bad', 'good' => $row['level'] === 'good'])>{{ $row['label'] }}</p>
                                        @else
                                            <span class="muted">—</span>
                                        @endif
                                    </td>
                                @endif
                            </tr>
                            @if ($row['notes'])
                                @php
                                    // Newest report first; several reports: the first two open, the rest behind "Show more".
                                    $notes = collect($row['notes'])->sortByDesc(fn ($n) => $n['date'] ?? '')->values();
                                    $many = $notes->count() > 1;
                                @endphp
                                <tr wire:key="cc-notes-{{ $row['key'] }}">
                                    <td colspan="5">
                                        <div style="display:flex;flex-direction:column;gap:8px" x-data="{ all: false }">
                                            @if ($many)
                                                <p class="v bad" style="font-size:13px">{{ $notes->count() }} fraud reports @if (($row['reports'] ?? 0) > $notes->count())<span class="k">(showing {{ $notes->count() }} of {{ $row['reports'] }})</span>@endif</p>
                                            @endif
                                            @foreach ($notes as $note)
                                                <div class="banner-note bad" style="display:block" @if ($loop->index >= 2) x-show="all" x-cloak @endif>
                                                    <p class="v">Fraud report @if ($many){{ $loop->iteration }} @endif @if (! empty($note['date']))<span class="k">· {{ \Illuminate\Support\Carbon::parse($note['date'])->format('j M Y') }}</span>@endif</p>
                                                    @if (! empty($note['note']))<p>“{{ $note['note'] }}”</p>@endif
                                                    @if (! empty($note['categories']))<p class="k">{{ implode(', ', $note['categories']) }}</p>@endif
                                                    @if (! empty($note['about']))<p class="k">{{ $note['about'] }}</p>@endif
                                                </div>
                                            @endforeach
                                            @if ($notes->count() > 2)
                                                <button type="button" class="btn btn-ghost btn-sm" style="align-self:flex-start" x-on:click="all = ! all"
                                                    x-text="all ? 'Show fewer' : 'Show {{ $notes->count() - 2 }} more {{ $notes->count() - 2 === 1 ? 'report' : 'reports' }}'">Show {{ $notes->count() - 2 }} more</button>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endif
                        @endforeach
                        @foreach ($result['unavailable'] as $row)
                            <tr wire:key="cc-off-{{ $row['key'] }}">
                                <td><span class="v">{{ $row['name'] }}</span></td>
                                @if (str_starts_with($row['reason'], 'Error'))
                                    <td colspan="4"><span class="risk high">Error</span> <span class="k">Try again later. Other couriers are not affected.</span></td>
                                @else
                                    <td colspan="4" style="color:var(--warn-ink)">{{ $row['reason'] }}</td>
                                @endif
                            </tr>
                        @endforeach
                        {{-- This shop's own orders with the number --}}
                        <tr>
                            <td><span class="v">This shop</span>@if ($own && $canSeeCustomer)<br><a href="{{ route('admin.customers.show', $own['id']) }}" wire:navigate class="link k">Open customer</a>@endif</td>
                            @if ($own)
                                <td>{{ $own['orders'] }}</td>
                                <td>{{ $own['delivered'] }}</td>
                                <td>{{ $own['returned'] }}</td>
                                <td>
                                    @if ($own['percent'] !== null)<span class="risk {{ $rateClass($own['percent']) }}">{{ $own['percent'] }}%</span>@else<span class="muted">—</span>@endif
                                    <p class="k">{{ $own['returned'] }} returned or failed, {{ $own['cancelled'] }} cancelled</p>
                                </td>
                            @else
                                <td colspan="4" class="muted">No orders yet</td>
                            @endif
                        </tr>
                    </tbody>
                </table></div>
            </div>
        </section>
    @else
        {{-- Before any check: the same layout, empty, so the page is never blank. No courier is asked. --}}
        <section style="display:flex;flex-wrap:wrap;gap:20px;align-items:stretch" aria-label="Result">
            <div class="card" style="flex:1 1 320px;min-width:0">
                <div class="card-h">Result <span class="risk none sp">Not checked yet</span></div>
                <div class="fc-res" style="padding:24px;display:flex;gap:24px;align-items:center;flex-wrap:wrap">
                    <x-admin.success-ring :percent="null" :size="120" :stroke="4.3" title="Parcels received" />
                    <div style="display:flex;flex-direction:column;gap:6px;min-width:0">
                        <p class="v" style="font-size:18px">Waiting for a number</p>
                        <p class="sub">Type or paste a phone number above. Parcels delivered and returned show here.</p>
                    </div>
                </div>
            </div>

            <div class="card" style="flex:2 1 480px;min-width:0;overflow:hidden">
                <div class="card-h">Record by courier</div>
                @if ($couriers === [])
                    <div class="banner-note warn" style="margin:16px"><span>No courier set up. @if ($canSetUp)<a href="{{ route('admin.settings.courier-records') }}" wire:navigate class="link">Set up</a>@else Ask an admin.@endif</span></div>
                @endif
                <div class="scroll-x"><table class="tbl fc-tbl" style="min-width:480px">
                    <thead><tr><th scope="col" style="width:34%">Courier</th><th scope="col" style="width:16%"><span class="fc-l">Parcels</span><span class="fc-s" title="Parcels">Total</span></th><th scope="col" style="width:18%"><span class="fc-l">Delivered</span><span class="fc-s" title="Delivered">Deliv.</span></th><th scope="col" style="width:16%"><span class="fc-l">Returned</span><span class="fc-s" title="Returned">Ret.</span></th><th scope="col" style="width:16%"><span class="fc-l">Success</span><span class="fc-s" title="Success">Rate</span></th></tr></thead>
                    <tbody>
                        @foreach ([...$couriers, 'This shop'] as $name)
                            <tr wire:key="cc-empty-{{ $loop->index }}">
                                <td><span class="v">{{ $name }}</span></td>
                                <td class="muted">—</td><td class="muted">—</td><td class="muted">—</td><td class="muted">—</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
            </div>
        </section>
    @endif
</div>
