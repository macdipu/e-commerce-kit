@php
    use App\Domain\Support\Money;
    use App\Livewire\Admin\StockCounts\Show;
    $open = $count->isOpen();
    $left = $totals->lines - $totals->counted;
    $signed = fn (int $n) => ($n > 0 ? '+' : ($n < 0 ? '−' : '')).number_format(abs($n));
@endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end">
        <div style="display:flex;flex-direction:column;gap:4px">
            <a href="{{ route('admin.stock-counts') }}" wire:navigate class="link help">← Stock counts</a>
            <h1 class="h1">{{ $count->number }}: {{ $count->scope }} <span class="chip">{{ $count->statusLabel() }}</span></h1>
            <p class="help">Started {{ $count->created_at->format('d M Y, g:i a') }}@if ($count->user) by {{ $count->user->name }}@endif @if ($count->closed_at) · closed {{ $count->closed_at->format('d M Y, g:i a') }}@if ($count->closer) by {{ $count->closer->name }}@endif @endif @if ($count->note) · {{ $count->note }}@endif</p>
        </div>
        @if ($open)
            <div style="display:flex;gap:10px;flex-wrap:wrap">
                <a class="btn btn-ghost" href="{{ route('admin.stock-counts.sheet', $count) }}" target="_blank" rel="noopener"><x-admin.lucide name="printer" class="i" width="18" height="18" /> Print sheet</a>
                <button type="button" class="btn btn-ghost" wire:click="cancel" wire:confirm="Cancel this count? No stock changes and the count cannot be opened again.">Cancel count</button>
                @if ($left > 0 && $totals->counted > 0)<button type="button" class="btn btn-ghost" wire:click="zeroRest" wire:loading.attr="disabled" wire:confirm="Set the {{ number_format($left) }} not counted to 0? Do this only if you looked and they are not there.">Set the rest to 0</button>@endif
                <button type="button" class="btn btn-primary" wire:click="apply" wire:loading.attr="disabled" @disabled((int) $totals->counted === 0)
                    wire:confirm="Correct the stock of {{ number_format($totals->different) }} with a difference?{{ $left > 0 ? ' '.number_format($left).' not counted stay as they are.' : '' }} This closes the count.">Correct the stock</button>
            </div>
        @endif
    </div>

    @if ($error)<p class="err card" role="alert" style="padding:14px 20px">{{ $error }}</p>@endif

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:16px">
        <div class="card" style="padding:16px 20px"><p class="sub">Counted</p><p class="num">{{ number_format($totals->counted) }} of {{ number_format($totals->lines) }}</p></div>
        <div class="card" style="padding:16px 20px"><p class="sub">Units missing</p><p class="num">{{ number_format($totals->fewer) }}</p></div>
        <div class="card" style="padding:16px 20px"><p class="sub">Units too many</p><p class="num">{{ number_format($totals->more) }}</p></div>
        @if ($canCost)<div class="card" style="padding:16px 20px"><p class="sub">Difference at cost price</p><p class="num">{{ $totals->no_cost > 0 && $totals->no_cost == $totals->different ? '—' : ($totals->value < 0 ? '−' : '').Money::format(abs((int) $totals->value)) }}</p>@if ($totals->no_cost > 0)<p class="help">{{ number_format($totals->no_cost) }} without a cost price left out</p>@endif</div>@endif
    </div>

    @if ($open)
        {{-- The box empties at once and scans wait for each other, so a fast scanner loses nothing. --}}
        <form class="card" style="padding:16px 20px;display:flex;flex-direction:column;gap:8px" x-data="{ queue: Promise.resolve() }"
            x-on:submit.prevent="const code = $refs.code.value.trim(); $refs.code.value = ''; if (code) queue = queue.then(() => $wire.scan(code)).catch(() => {})">
            <label class="field"><span>Scan or type a SKU</span>
                <input id="sc-scan" x-ref="code" class="input" type="text" maxlength="64" autocomplete="off" autocapitalize="off" spellcheck="false" autofocus placeholder="Each scan adds one unit" style="max-width:420px">
            </label>
            <div aria-live="polite">
                @if ($scanError)<p class="err">{{ $scanError }}</p>@elseif ($scanned)<p class="v">{{ $scanned }}</p>@else<p class="help">Or type the numbers in the list. Leave out goods already packed for orders that have not been sent.</p>@endif
            </div>
        </form>
    @endif

    <div style="display:flex;gap:12px;flex-wrap:wrap;align-items:center">
        <div class="seg-tabs" role="group" aria-label="Show">
            @foreach (Show::TABS as $key => $label)
                <button type="button" wire:click="setTab('{{ $key }}')" aria-pressed="{{ $tab === $key ? 'true' : 'false' }}">{{ $label }} ({{ number_format(['all' => $totals->lines, 'left' => $left, 'different' => $totals->different][$key]) }})</button>
            @endforeach
        </div>
        <div class="search" style="flex:1;min-width:220px;max-width:360px">
            <x-admin.lucide name="search" /><input class="input" type="search" placeholder="Search product or SKU" aria-label="Search this count" wire:model.live.debounce.300ms="search" maxlength="80">
        </div>
    </div>

    <section class="card" style="overflow:hidden">
        @if ($items->isEmpty())
            <div class="empty"><p>{{ trim($search) !== '' ? 'Nothing on this count matches “'.$search.'”.' : ($tab === 'different' ? 'No differences.' : ($tab === 'left' ? 'Everything is counted.' : 'Scan the first product to begin.')) }}</p></div>
        @else
            <div class="scroll-x"><table class="tbl" style="min-width:560px">
                <thead><tr><th scope="col">Product</th><th scope="col" style="width:130px">Counted</th><th scope="col">In the system</th><th scope="col">Difference</th><th scope="col">By</th></tr></thead>
                <tbody>
                    @foreach ($items as $item)
                        @php $diff = $item->difference(); $units = $waiting[$item->product_id.'-'.(int) $item->product_variant_id] ?? 0; @endphp
                        <tr wire:key="line-{{ $item->id }}">
                            <td class="v">{{ $item->label() }}<span class="help" style="display:block">{{ $item->sku }}@if ($units) · {{ number_format($units) }} sold but not sent yet: do not count {{ $units === 1 ? 'it' : 'them' }}@endif</span></td>
                            <td>
                                @if ($open)
                                    <input class="input" type="number" inputmode="numeric" min="0" max="1000000" value="{{ $item->counted }}" wire:key="units-{{ $item->id }}-{{ $item->counted ?? 'none' }}"
                                        wire:change="record({{ $item->id }}, $event.target.value)" wire:keydown.enter.prevent="record({{ $item->id }}, $event.target.value)" aria-label="Units of {{ $item->label() }} counted">
                                @else
                                    {{ $item->counted === null ? 'Not counted' : number_format($item->counted) }}
                                @endif
                            </td>
                            <td>{{ $item->counted === null ? '—' : number_format((int) $item->expected) }}</td>
                            <td class="v" @if ($diff) style="color:var({{ $diff < 0 ? '--bad-ink' : '--good-ink' }})" @endif>{{ $diff === null ? '—' : $signed($diff) }}@if ($count->status === 'applied' && $diff && $item->applied_change === null)<span class="help" style="display:block">Product removed, not corrected</span>@endif</td>
                            <td>{{ $item->counter?->name ?? '—' }}@if ($item->counted_at)<span class="help" style="display:block">{{ $item->counted_at->format('d M, g:i a') }}</span>@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
            @if ($items->hasPages())<div style="padding:14px 20px;border-top:1px solid var(--line)"><x-admin.list-pager :paginator="$items" noun="products" one="product" /></div>@endif
        @endif
    </section>
</div>
