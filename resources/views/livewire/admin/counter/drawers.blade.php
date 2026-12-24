@php use App\Domain\Support\Money; @endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end">
        <div style="display:flex;flex-direction:column;gap:4px">
            <h1 class="h1">Cash drawers</h1>
            <p class="sub">Each cashier's drawer from opening to closing. Missing in the last 30 days: {{ Money::format($missing) }}.</p>
        </div>
        @can(\App\Domain\Access\Permission::SellAtCounter->value)<a href="{{ route('admin.counter') }}" wire:navigate class="btn btn-ghost">Back to the counter</a>@endcan
    </div>
    <div class="seg-tabs" role="group" aria-label="Show">
        @foreach (['' => 'All', 'open' => 'Open now', 'short' => 'Cash missing'] as $key => $label)
            <button type="button" wire:click="$set('show', '{{ $key }}')" aria-pressed="{{ $show === $key ? 'true' : 'false' }}">{{ $label }}</button>
        @endforeach
    </div>
    <section class="card">
        @if ($drawers->isEmpty())
            <p class="help" style="padding:20px">No drawers here yet.</p>
        @else
            <div class="scroll-x"><table class="tbl" style="min-width:760px">
                <thead><tr><th scope="col">Cashier</th><th scope="col">Opened</th><th scope="col">Closed</th><th scope="col">Sales</th><th scope="col">Cash expected</th><th scope="col">Counted</th><th scope="col">Difference</th><th scope="col"><span class="sr-only">Report</span></th></tr></thead>
                <tbody>
                    @foreach ($drawers as $d)
                        @php $diff = $d->difference(); @endphp
                        <tr wire:key="drawer-{{ $d->id }}">
                            <td class="v">{{ $d->cashier?->name ?? 'Removed staff member' }}@if ($d->branch)<span class="sub" style="display:block">{{ $d->branch->name }}</span>@endif</td>
                            <td>{{ $d->opened_at->format('d M, h:i A') }}</td>
                            <td>@if ($d->closed_at){{ $d->closed_at->format('d M, h:i A') }}@else<span class="chip">Open</span>@endif</td>
                            <td>{{ $d->orders_count }}</td>
                            <td>{{ Money::format($d->expected_cash ?? max(0, $d->opening_cash + (int) $d->cash_taken - (int) $d->cash_back)) }}</td>
                            <td>{{ $d->counted_cash !== null ? Money::format($d->counted_cash) : '—' }}</td>
                            <td>@if ($diff === null)—@elseif ($diff === 0)Right @else<span class="{{ $diff < 0 ? 'bad' : '' }}">{{ ($diff < 0 ? '− ' : '+ ').Money::format(abs($diff)) }}</span>@if ($d->note)<span class="help" style="display:block">{{ $d->note }}</span>@endif @endif</td>
                            <td style="white-space:nowrap"><a class="link" href="{{ route('admin.counter.drawer', ['drawer' => $d->id]) }}" target="_blank" rel="noopener">Report</a>@if (! $d->closed_at) · <button type="button" class="link" wire:click="startClose({{ $d->id }})">Close</button>@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
            <div style="padding:12px 20px">{{ $drawers->links() }}</div>
        @endif
    </section>

    @if ($closing)
        @php $counted = preg_match('/^\d{1,7}(\.\d{1,2})?$/', $countedCash) ? Money::toPoisha($countedCash) : null; @endphp
        <div class="modal-bg" role="dialog" aria-modal="true" aria-labelledby="close-for-title" wire:keydown.escape="cancelClose">
            <form wire:submit="closeFor" class="card modal" style="width:100%;max-width:480px">
                <div class="card-h" style="font-size:18px"><span id="close-for-title">Close {{ $closing->cashier?->name ?? 'this cashier' }}'s drawer</span><button type="button" class="icon-btn sp" aria-label="Close" wire:click="cancelClose"><x-admin.lucide name="x" class="i" width="18" height="18" /></button></div>
                <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
                    <p class="help">Opened {{ $closing->opened_at->format('d M, h:i A') }}. Count the cash in the drawer, then close it.</p>
                    <p class="v">Cash that should be in the drawer: {{ Money::format($closingTotals['expected']) }}</p>
                    <label class="field"><span>Cash you counted ({{ \App\Domain\Support\Money::symbol() }})</span>
                        <input id="cd-counted" class="input" type="text" inputmode="decimal" wire:model.live.debounce.300ms="countedCash" maxlength="10" @error('countedCash') aria-invalid="true" @enderror>
                        @error('countedCash')<span class="err">{{ $message }}</span>@enderror
                    </label>
                    @if ($counted !== null)
                        @php $diff = $counted - $closingTotals['expected']; @endphp
                        <p class="v {{ $diff < 0 ? 'bad' : '' }}" role="status">{{ $diff === 0 ? 'The cash is right.' : Money::format(abs($diff)).($diff < 0 ? ' missing' : ' too much') }}</p>
                    @endif
                    <label class="field"><span>Why are you closing it?</span>
                        <input id="cd-note" class="input" type="text" wire:model="closeNote" maxlength="255" placeholder="e.g. Cashier went home without closing" @error('closeNote') aria-invalid="true" @enderror>
                        @error('closeNote')<span class="err">{{ $message }}</span>@enderror
                    </label>
                </div>
                <div style="display:flex;gap:12px;justify-content:flex-end;padding:16px 20px;border-top:1px solid var(--line)">
                    <button type="button" class="btn btn-ghost" wire:click="cancelClose">Cancel</button>
                    <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="closeFor">Close drawer</button>
                </div>
            </form>
        </div>
    @endif
</div>
