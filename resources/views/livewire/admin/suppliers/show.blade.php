@php use App\Domain\Support\Money; $owed = $supplier->owed(); @endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end">
        <div style="display:flex;flex-direction:column;gap:4px">
            <a href="{{ route('admin.suppliers') }}" wire:navigate class="link help">← Suppliers</a>
            <h1 class="h1">{{ $supplier->name }}@unless ($supplier->is_active) <span class="chip">Archived</span>@endunless</h1>
            <p class="sub">{{ collect([$supplier->phone, $supplier->address, $supplier->note])->filter()->implode(' · ') ?: 'No phone or address saved.' }}</p>
        </div>
        <div style="display:flex;gap:10px;flex-wrap:wrap">
            <button type="button" class="btn btn-ghost" wire:click="startPay">Record payment</button>
            @if ($supplier->is_active)<a href="{{ route('admin.purchases.create', ['supplier' => $supplier->id]) }}" wire:navigate class="btn btn-primary"><x-admin.lucide name="plus" class="i" width="18" height="18" /> New purchase</a>@endif
        </div>
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:16px">
        <section class="card" style="padding:16px 20px"><p class="help">Goods received</p><p class="v" style="font-size:22px">{{ Money::format((int) $supplier->received_sum) }}</p></section>
        <section class="card" style="padding:16px 20px"><p class="help">Paid</p><p class="v" style="font-size:22px">{{ Money::format((int) $supplier->paid_sum) }}</p></section>
        <section class="card" style="padding:16px 20px"><p class="help">{{ $owed < 0 ? 'Paid ahead' : 'You owe' }}</p><p class="v {{ $owed > 0 ? 'bad' : '' }}" style="font-size:22px">{{ Money::format(abs($owed)) }}</p></section>
    </div>

    <section class="card">
        <div class="card-h">Purchases</div>
        @if ($purchases->isEmpty())
            <p class="help" style="padding:20px">Nothing bought from {{ $supplier->name }} yet.</p>
        @else
            <div class="scroll-x"><table class="tbl" style="min-width:600px">
                <thead><tr><th scope="col">Purchase</th><th scope="col">Ordered</th><th scope="col">Status</th><th scope="col">Ordered value</th><th scope="col">Received</th></tr></thead>
                <tbody>
                    @foreach ($purchases as $p)
                        <tr wire:key="pur-{{ $p->id }}">
                            <td><a class="link v" href="{{ route('admin.purchases.show', $p) }}" wire:navigate>{{ $p->number }}</a></td>
                            <td>{{ $p->ordered_on->format('d M Y') }}</td>
                            <td><span class="chip">{{ $p->statusLabel() }}</span></td>
                            <td>{{ Money::format($p->total) }}</td>
                            <td>{{ Money::format($p->received_value) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
        @endif
    </section>

    <section class="card">
        <div class="card-h">Payments</div>
        @if ($payments->isEmpty())
            <p class="help" style="padding:20px">No payments yet.</p>
        @else
            <div class="scroll-x"><table class="tbl" style="min-width:600px">
                <thead><tr><th scope="col">Date</th><th scope="col">Amount</th><th scope="col">Paid by</th><th scope="col">For</th><th scope="col">Note</th></tr></thead>
                <tbody>
                    @foreach ($payments as $pay)
                        <tr wire:key="pay-{{ $pay->id }}">
                            <td>{{ $pay->paid_on->format('d M Y') }}</td>
                            <td class="v">{{ Money::format($pay->amount) }}</td>
                            <td>{{ $pay->methodLabel() }}@if ($pay->reference)<span class="help" style="display:block">{{ $pay->reference }}</span>@endif</td>
                            <td>@if ($pay->purchase)<a class="link" href="{{ route('admin.purchases.show', $pay->purchase) }}" wire:navigate>{{ $pay->purchase->number }}</a>@else What you owe @endif</td>
                            <td>{{ $pay->note ?? '' }}<span class="help" style="display:block">{{ $pay->user?->name }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
        @endif
    </section>

    @include('livewire.admin.purchases.pay-dialog')
</div>
