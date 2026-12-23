@php use App\Domain\Support\Money; @endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end">
        <div style="display:flex;flex-direction:column;gap:4px">
            <a href="{{ route('admin.purchases') }}" wire:navigate class="link help">← Purchases</a>
            <h1 class="h1">{{ $purchase->number }} <span class="chip">{{ $purchase->statusLabel() }}</span></h1>
            <p class="sub">From <a class="link" href="{{ route('admin.suppliers.show', $supplier) }}" wire:navigate>{{ $supplier->name }}</a> · ordered {{ $purchase->ordered_on->format('d M Y') }}@if ($purchase->expected_on) · expected {{ $purchase->expected_on->format('d M Y') }}@endif @if ($purchase->user) · by {{ $purchase->user->name }}@endif</p>
            @if ($purchase->note)<p class="help">{{ $purchase->note }}</p>@endif
        </div>
        <div style="display:flex;gap:10px;flex-wrap:wrap">
            @if ($purchase->isEditable())<a href="{{ route('admin.purchases.edit', $purchase) }}" wire:navigate class="btn btn-ghost">Edit</a>@endif
            @if ($purchase->isOpen())
                <button type="button" class="btn btn-ghost" wire:click="close" wire:confirm="{{ $purchase->received_value > 0 ? 'Nothing more will come for '.$purchase->number.'? It will be closed short.' : 'Cancel '.$purchase->number.'? Nothing has come in.' }}">{{ $purchase->received_value > 0 ? 'Close short' : 'Cancel purchase' }}</button>
            @endif
            <button type="button" class="btn btn-ghost" wire:click="startPay({{ $purchase->id }})">Record payment</button>
            @if ($purchase->isOpen())<button type="button" class="btn btn-primary" wire:click="startReceive">Receive goods</button>@endif
        </div>
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:16px">
        <section class="card" style="padding:16px 20px"><p class="help">Ordered</p><p class="v" style="font-size:22px">{{ Money::format($purchase->total) }}</p></section>
        <section class="card" style="padding:16px 20px"><p class="help">Received</p><p class="v" style="font-size:22px">{{ Money::format($purchase->received_value) }}</p></section>
        <section class="card" style="padding:16px 20px"><p class="help">Paid for this purchase</p><p class="v" style="font-size:22px">{{ Money::format($paid) }}</p></section>
        <section class="card" style="padding:16px 20px"><p class="help">{{ $supplier->owed() < 0 ? 'Paid ahead to '.$supplier->name : 'You owe '.$supplier->name.' in all' }}</p><p class="v" style="font-size:22px">{{ Money::format(abs($supplier->owed())) }}</p></section>
    </div>

    <section class="card">
        <div class="card-h">Items</div>
        <div class="scroll-x"><table class="tbl" style="min-width:640px">
            <thead><tr><th scope="col">Product</th><th scope="col">Ordered</th><th scope="col">Came in</th><th scope="col">Still to come</th><th scope="col">Cost per unit</th><th scope="col">Line</th></tr></thead>
            <tbody>
                @foreach ($purchase->items as $item)
                    <tr wire:key="item-{{ $item->id }}">
                        <td class="v">{{ $item->label() }}@if ($item->sku)<span class="help" style="display:block">{{ $item->sku }}</span>@endif</td>
                        <td>{{ $item->quantity }}</td>
                        <td>{{ $item->received_quantity }}</td>
                        <td>@if ($purchase->isOpen()){{ $item->remaining() ?: '—' }}@else — @endif</td>
                        <td>{{ Money::format($item->unit_cost) }}</td>
                        <td>{{ Money::format($item->quantity * $item->unit_cost) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table></div>
    </section>

    @if ($purchase->payments->isNotEmpty())
        <section class="card">
            <div class="card-h">Payments for this purchase</div>
            <div class="scroll-x"><table class="tbl" style="min-width:480px">
                <thead><tr><th scope="col">Date</th><th scope="col">Amount</th><th scope="col">Paid by</th><th scope="col">Note</th></tr></thead>
                <tbody>
                    @foreach ($purchase->payments as $pay)
                        <tr wire:key="pay-{{ $pay->id }}"><td>{{ $pay->paid_on->format('d M Y') }}</td><td class="v">{{ Money::format($pay->amount) }}</td><td>{{ $pay->methodLabel() }}@if ($pay->reference) · {{ $pay->reference }}@endif</td><td>{{ $pay->note }}<span class="help" style="display:block">{{ $pay->user?->name }}</span></td></tr>
                    @endforeach
                </tbody>
            </table></div>
        </section>
    @endif

    @if ($receiving)
        <div class="modal-bg" role="dialog" aria-modal="true" aria-labelledby="rcv-title" wire:keydown.escape="cancelReceive">
            <form wire:submit="receive" class="card modal" style="width:100%;max-width:560px">
                <div class="card-h" style="font-size:18px"><span id="rcv-title">Goods that came in</span><button type="button" class="icon-btn sp" aria-label="Close" wire:click="cancelReceive"><x-admin.lucide name="x" class="i" width="18" height="18" /></button></div>
                <div style="padding:20px;display:flex;flex-direction:column;gap:14px;max-height:60vh;overflow:auto">
                    <p class="help">Count what came in. Change a number if less came; the rest stays to come later.</p>
                    @foreach ($purchase->items as $item)
                        @if ($item->remaining() > 0)
                            <div style="display:grid;grid-template-columns:1fr 96px;gap:12px;align-items:center" wire:key="rcv-{{ $item->id }}">
                                <div><p class="v">{{ $item->label() }}</p><p class="help">{{ $item->remaining() }} still to come · {{ Money::format($item->unit_cost) }} each</p></div>
                                <input class="input" type="number" min="0" max="{{ $item->remaining() }}" wire:model="receiveUnits.{{ $item->id }}" aria-label="Units of {{ $item->label() }} that came in">
                                @if (\App\Domain\ShopTypes\Modules::on('expiry'))
                                    <div style="grid-column:1/-1;display:flex;flex-wrap:wrap;gap:12px">
                                        <label class="field"><span>Expires on</span><input class="input" type="date" wire:model="dates.{{ $item->id }}.on">@error('dates.'.$item->id.'.on')<span class="err">{{ $message }}</span>@enderror</label>
                                        <label class="field"><span>Batch number <span class="help">(optional)</span></span><input class="input" type="text" wire:model="dates.{{ $item->id }}.batch" maxlength="60"></label>
                                    </div>
                                @endif
                            </div>
                        @endif
                    @endforeach
                    @error('receiveUnits')<p class="err" role="alert">{{ $message }}</p>@enderror
                    @error('receiveUnits.*')<p class="err" role="alert">{{ $message }}</p>@enderror
                    @if ($branches->count() > 1)
                        <label class="field"><span>Branch</span><select class="input" wire:model="branchId" @error('branchId') aria-invalid="true" @enderror><option value="">Choose…</option>@foreach ($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select>@error('branchId')<span class="err" role="alert">{{ $message }}</span>@enderror</label>
                    @endif
                    <label class="field"><span>Note <span class="help">(optional)</span></span>
                        <input id="rcv-note" class="input" type="text" wire:model="receiveNote" maxlength="120" placeholder="e.g. Challan 778">
                    </label>
                </div>
                <div style="display:flex;gap:12px;justify-content:flex-end;padding:16px 20px;border-top:1px solid var(--line)">
                    <button type="button" class="btn btn-ghost" wire:click="cancelReceive">Cancel</button>
                    <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="receive">Add to stock</button>
                </div>
            </form>
        </div>
    @endif

    @include('livewire.admin.purchases.pay-dialog')
</div>
