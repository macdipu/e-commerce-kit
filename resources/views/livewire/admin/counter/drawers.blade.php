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
                            <td class="v">{{ $d->cashier?->name ?? 'Removed staff member' }}</td>
                            <td>{{ $d->opened_at->format('d M, h:i A') }}</td>
                            <td>@if ($d->closed_at){{ $d->closed_at->format('d M, h:i A') }}@else<span class="chip">Open</span>@endif</td>
                            <td>{{ $d->orders_count }}</td>
                            <td>{{ Money::format($d->expected_cash ?? max(0, $d->opening_cash + (int) $d->cash_taken - (int) $d->cash_back)) }}</td>
                            <td>{{ $d->counted_cash !== null ? Money::format($d->counted_cash) : '—' }}</td>
                            <td>@if ($diff === null)—@elseif ($diff === 0)Right @else<span class="{{ $diff < 0 ? 'bad' : '' }}">{{ ($diff < 0 ? '− ' : '+ ').Money::format(abs($diff)) }}</span>@if ($d->note)<span class="help" style="display:block">{{ $d->note }}</span>@endif @endif</td>
                            <td><a class="link" href="{{ route('admin.counter.drawer', ['drawer' => $d->id]) }}" target="_blank" rel="noopener">Report</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
            <div style="padding:12px 20px">{{ $drawers->links() }}</div>
        @endif
    </section>
</div>
