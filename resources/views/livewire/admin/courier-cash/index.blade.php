@php
    use App\Domain\Support\Money;
    $canOrders = auth()->user()->can(\App\Domain\Access\Permission::ManageOrders->value);
    $owedTotal = (int) $summary->sum('owed');
    $lateTotal = (int) $summary->sum('late');
@endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end">
        <div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Courier cash</h1></div>
        <div style="display:flex;gap:12px;flex-wrap:wrap"><a href="{{ route('admin.courier-cash.create') }}" wire:navigate class="btn btn-primary"><x-icon name="plus" class="i" /> Add payout</a></div>
    </div>

    @if ($countFrom === '' && $lateTotal > 0)
        <div class="banner-note" role="status"><span>Parcels from before you used this page are counted too. Set “Count parcels delivered from” below to leave out the ones that were already paid.</span></div>
    @endif

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
        @foreach ([['wallet', 't-orange', 'Couriers owe you', $owedTotal], ['clock', 't-red', 'Late (over '.\App\Domain\Shipping\Cash\CourierCash::LATE_DAYS.' days)', $lateTotal], ['truck', 't-brand', 'Not delivered yet', $onTheWay]] as [$icon, $tone, $label, $amount])
            <div class="card" style="padding:16px 20px;display:flex;gap:14px;align-items:center"><span class="tile {{ $tone }}"><x-admin.lucide :name="$icon" /></span><div><p class="sub">{{ $label }}</p><p class="num">{{ Money::format($amount) }}</p></div></div>
        @endforeach
    </div>

    @if ($summary->isNotEmpty())
        <section class="card" style="overflow:hidden"><div class="card-h">By courier</div><div class="scroll-x"><table class="tbl" style="min-width:560px">
            <thead><tr><th scope="col">Courier</th><th scope="col">Parcels</th><th scope="col">Owes you</th><th scope="col">Late</th><th scope="col">Oldest</th></tr></thead>
            <tbody>
                @foreach ($summary as $s)
                    <tr wire:key="sum-{{ $s->courier }}"><td class="v">{{ $names[$s->courier] ?? ucfirst($s->courier) }}</td><td>{{ $s->parcels }}</td><td>{{ Money::format((int) $s->owed) }}</td><td @if ($s->late > 0) style="color:var(--bad)" @endif>{{ Money::format((int) $s->late) }}</td><td>{{ \Illuminate\Support\Carbon::parse($s->oldest)->format('j M Y') }}</td></tr>
                @endforeach
            </tbody>
        </table></div></section>
    @endif

    <section class="card" style="overflow:hidden">
        <div class="card-h" style="flex-wrap:wrap">Parcels not paid yet<span class="sp" style="display:flex;gap:12px;flex-wrap:wrap;align-items:center">
            <label style="display:inline-flex;align-items:center;gap:8px;cursor:pointer;font-size:14px;font-weight:400"><input type="checkbox" class="cb" wire:model.live="late"> Only late</label>
            <x-admin.select-menu label="Courier:" model="courier" :value="$courier" :options="['' => 'All'] + $names" />
            @if ($parcels->isNotEmpty())<button type="button" wire:click="export" class="btn btn-outline btn-sm">Export</button>@endif
        </span></div>
        @if ($parcels->isEmpty())
            <div class="empty"><p>{{ $courier !== '' || $late ? 'No parcels match these filters.' : 'No courier owes you money for a delivered parcel.' }}</p></div>
        @else
            <div class="scroll-x"><table class="tbl" style="min-width:680px">
                <thead><tr><th scope="col">Parcel</th><th scope="col">Order</th><th scope="col">Courier</th><th scope="col">Delivered</th><th scope="col">Cash</th><th scope="col">Not paid yet</th></tr></thead>
                <tbody>
                    @foreach ($parcels as $p)
                        <tr wire:key="parcel-{{ $p->id }}">
                            <td><span class="code">{{ $p->consignment_id ?: '—' }}</span></td>
                            <td>@if ($p->order && $canOrders)<a href="{{ route('admin.orders.show', $p->order->order_number) }}" wire:navigate>#{{ $p->order->order_number }}</a>@else{{ $p->order ? '#'.$p->order->order_number : '—' }}@endif</td>
                            <td>{{ $names[$p->courier] ?? ucfirst($p->courier) }}</td>
                            <td>{{ $p->delivered_at?->format('j M Y') ?? '—' }}</td>
                            <td>{{ Money::format($p->cod_amount) }}</td>
                            <td class="v">{{ Money::format((int) $p->owed) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
            @if ($parcels->hasPages())<div style="padding:14px 20px;border-top:1px solid var(--line)"><x-admin.list-pager :paginator="$parcels" noun="parcels" one="parcel" /></div>@endif
        @endif
        <form wire:submit="saveCountFrom" style="display:flex;flex-wrap:wrap;gap:12px;align-items:center;padding:14px 20px;border-top:1px solid var(--line)">
            <label for="count-from" class="sub">Count parcels delivered from</label>
            <input id="count-from" type="date" class="input input-sm" style="width:170px" wire:model="countFrom" max="{{ now()->toDateString() }}">
            <button type="submit" class="btn btn-ghost btn-sm">Save</button>
            @error('countFrom')<span class="err">{{ $message }}</span>@enderror
        </form>
    </section>

    <section class="card" style="overflow:hidden">
        <div class="card-h">Payouts</div>
        @if ($payouts->isEmpty())
            <div class="empty"><p>No payouts yet. When a courier pays you, add the payout with its list of parcels.</p></div>
        @else
            <div class="scroll-x"><table class="tbl" style="min-width:720px">
                <thead><tr><th scope="col">Date</th><th scope="col">Courier</th><th scope="col">Payout number</th><th scope="col">Parcels</th><th scope="col">Received</th><th scope="col">Difference</th><th scope="col">Status</th><th scope="col"></th></tr></thead>
                <tbody>
                    @foreach ($payouts as $p)
                        @php $diff = $p->received_amount - (int) $p->lines_sum_collected + (int) $p->lines_sum_fee; @endphp
                        <tr wire:key="payout-{{ $p->id }}">
                            <td>{{ $p->paid_on->format('j M Y') }}</td><td>{{ $names[$p->courier] ?? ucfirst($p->courier) }}</td><td>{{ $p->reference ?: '—' }}</td><td>{{ $p->lines_count }}</td>
                            <td>{{ Money::format($p->received_amount) }}</td><td @if ($diff !== 0) style="color:var(--bad)" @endif>{{ $diff === 0 ? '—' : Money::format($diff) }}</td>
                            <td><span class="chip {{ $p->isDraft() ? 'c-pending' : 'c-paid' }}">{{ $p->isDraft() ? 'To confirm' : 'Confirmed' }}</span></td>
                            <td style="text-align:right"><a href="{{ route('admin.courier-cash.show', $p->id) }}" wire:navigate class="btn btn-outline btn-sm" aria-label="Open payout of {{ $p->paid_on->format('j M Y') }}">Open</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
            @if ($payouts->hasPages())<div style="padding:14px 20px;border-top:1px solid var(--line)"><x-admin.list-pager :paginator="$payouts" noun="payouts" one="payout" /></div>@endif
        @endif
    </section>
</div>
