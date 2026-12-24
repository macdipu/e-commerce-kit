@php use App\Domain\Credit\CustomerCredit; use App\Domain\Support\Money; @endphp
<div style="display:flex;flex-direction:column;gap:20px;max-width:960px">
    <div data-page-head style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">{{ $customer->name ?: 'Unnamed customer' }}</h1><p class="sub"><a class="link" href="{{ route('admin.credit') }}" wire:navigate>Money owed</a> · <a class="link" href="{{ route('admin.customers.show', $customer) }}" wire:navigate>Customer details</a></p></div>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:20px;align-items:start">
        <form wire:submit="saveLimit" class="card" style="padding:20px;display:flex;flex-direction:column;gap:14px">
            <div><p class="sub">Owes now</p><p class="num" data-owed>{{ Money::format($owed) }}</p></div>
            <label class="field"><span>May owe at most ({{ \App\Domain\Support\Money::symbol() }})</span><input id="cr-limit" class="input" type="text" inputmode="decimal" wire:model="limit" maxlength="11"><span class="help">Empty: may not buy on account. What they already owe stays.</span>@error('limit')<span class="err">{{ $message }}</span>@enderror</label>
            <button type="submit" class="btn btn-outline" style="align-self:flex-start">Save limit</button>
        </form>
        @if ($owed > 0)
            <form wire:submit="take" class="card" style="padding:20px;display:flex;flex-direction:column;gap:14px">
                <label class="field"><span>Money that came in ({{ \App\Domain\Support\Money::symbol() }})</span><input id="cr-amount" class="input" type="text" inputmode="decimal" wire:model="amount" maxlength="11">@error('amount')<span class="err">{{ $message }}</span>@enderror</label>
                <label class="field"><span>Paid by</span><select id="cr-method" class="input" wire:model="method">@foreach (CustomerCredit::METHODS as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></label>
                <label class="field"><span>Reference <span class="help">(optional)</span></span><input class="input" type="text" wire:model="reference" maxlength="100" placeholder="Transaction ID or cheque number"></label>
                <p class="help">It pays the oldest orders first. Keep this cash apart from a counter drawer: the drawer does not count it.</p>
                <button type="submit" class="btn btn-primary" style="align-self:flex-start" wire:loading.attr="disabled" wire:target="take">Save payment</button>
            </form>
        @endif
    </div>
    @if ($orders->isNotEmpty())
        <section class="card"><div class="card-h">Still to pay</div>
            <div class="scroll-x"><table class="tbl" style="min-width:520px">
                <thead><tr><th scope="col">Order</th><th scope="col">Date</th><th scope="col">Status</th><th scope="col">Bill</th><th scope="col">Paid</th><th scope="col">Left</th></tr></thead>
                <tbody>@foreach ($orders as $o)<tr wire:key="o-{{ $o->id }}"><td>@can(\App\Domain\Access\Permission::ManageOrders->value)<a class="link v" href="{{ route('admin.orders.show', $o) }}" wire:navigate>{{ $o->order_number }}</a>@else{{ $o->order_number }}@endcan</td><td>{{ $o->placed_at->format('j M Y') }}</td><td>{{ $o->status->label() }}</td><td>{{ Money::format($o->bill()) }}</td><td>{{ Money::format($o->paid_amount) }}</td><td class="v">{{ Money::format($o->owed()) }}</td></tr>@endforeach</tbody>
            </table></div>
        </section>
    @endif
    @if ($payments->isNotEmpty())
        <section class="card"><div class="card-h">Paid</div>
            <div class="scroll-x"><table class="tbl" style="min-width:520px">
                <thead><tr><th scope="col">Date</th><th scope="col">Amount</th><th scope="col">By</th><th scope="col">Saved by</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>@foreach ($payments as $p)<tr wire:key="p-{{ $p->id }}"><td>{{ $p->created_at->format('j M Y, g:i a') }}</td><td class="v" @if ($p->undone_at) style="text-decoration:line-through" @endif>{{ Money::format($p->amount) }}</td><td>{{ CustomerCredit::METHODS[$p->method] ?? $p->method }}@if ($p->reference)<span class="help" style="display:block">{{ $p->reference }}</span>@endif</td><td>{{ $p->user?->name ?? '—' }}</td><td style="text-align:right">@if ($p->undone_at)<span class="help">Undone</span>@else<button type="button" class="link" wire:click="undo({{ $p->id }})" wire:confirm="Was this payment entered by mistake? The customer owes it again.">Undo</button>@endif</td></tr>@endforeach</tbody>
            </table></div>
        </section>
    @endif
</div>
