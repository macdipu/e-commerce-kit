@php use App\Domain\Riders\Deliveries; use App\Domain\Riders\Models\RiderCash; use App\Domain\Support\Money; @endphp
<div style="display:flex;flex-direction:column;gap:20px" wire:poll.30s.visible>
    <div data-page-head style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Delivery staff</h1><p class="sub">Give orders to your own people, and take in the cash they collected.</p></div>
    @if ($error)<div class="banner-note bad" role="alert"><span>{{ $error }}</span></div>@endif
    @if ($riders->isEmpty())
        <div class="card" style="padding:24px"><p class="sub">Nobody can deliver yet. In Roles &amp; permissions, make a role with “Deliver orders”, then give it to an employee. They see their orders under My deliveries on their own phone.</p></div>
    @endif
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,300px),1fr));gap:16px;align-items:start">
        @foreach ($riders as $r)
            @php $cashHeld = $held[$r->id] ?? 0; @endphp
            <section class="card" aria-label="{{ $r->name }}" wire:key="r-{{ $r->id }}">
                <div class="card-h">{{ $r->name }}</div>
                <div style="padding:16px 20px;display:flex;flex-direction:column;gap:12px">
                    <div style="display:flex;justify-content:space-between"><span class="sub">Cash with them</span><b>{{ Money::format($cashHeld) }}</b></div>
                    @if ($cashHeld > 0)
                        <form wire:submit="handIn({{ $r->id }})" style="display:flex;gap:8px;align-items:flex-start">
                            <label class="field" style="flex:1"><span class="sr-only">Cash received from {{ $r->name }} ({{ \App\Domain\Support\Money::symbol() }})</span><input class="input" type="text" inputmode="decimal" wire:model="cash.{{ $r->id }}" placeholder="{{ Money::toInput($cashHeld) }}">@error("cash.$r->id")<span class="err">{{ $message }}</span>@enderror</label>
                            <button type="submit" class="btn btn-outline">Cash received</button>
                        </form>
                    @endif
                    @forelse ($orders[$r->id] ?? [] as $o)
                        <div style="display:flex;justify-content:space-between;gap:8px;align-items:center;flex-wrap:wrap" wire:key="ro-{{ $o->id }}">
                            <span><b class="v">{{ $o->order_number }}</b> <span class="k">{{ $o->thana_name ?? $o->district_name }} · {{ $o->stepLabel() }}</span></span>
                            @if (in_array($o->status, Deliveries::OPEN, true))<button type="button" class="link" wire:click="assign({{ $o->id }}, '')">Take back</button>@endif
                        </div>
                    @empty
                        <p class="help">No orders now.</p>
                    @endforelse
                </div>
            </section>
        @endforeach
    </div>
    <section class="card" aria-label="Orders without a delivery person">
        <div class="card-h">Orders without a delivery person</div>
        @if ($waiting->isEmpty())<p class="help" style="padding:16px 20px">None. Confirmed orders that are not with a courier show here.</p>
        @else
            <div style="padding:6px 20px">
                @foreach ($waiting as $o)
                    <div style="display:flex;flex-wrap:wrap;gap:8px 16px;align-items:center;justify-content:space-between;padding:10px 0;border-bottom:1px solid var(--line)" wire:key="w-{{ $o->id }}">
                        <span style="min-width:0"><b class="v">{{ $o->order_number }}</b> <span class="k">{{ implode(', ', array_filter([$o->shipping_address, $o->thana_name, $o->district_name])) }} · {{ $o->stepLabel() }}@if ($o->wanted_from) · {{ $o->wantedText() }}@endif</span></span>
                        <select class="input" style="width:200px" aria-label="Who brings {{ $o->order_number }}" x-on:change="$wire.assign({{ $o->id }}, $event.target.value)"><option value="">Choose who brings it…</option>@foreach ($active as $r)<option value="{{ $r->id }}">{{ $r->name }}</option>@endforeach</select>
                    </div>
                @endforeach
            </div>
        @endif
    </section>
    @if ($entries->isNotEmpty())
        <section class="card" aria-label="Cash, latest first"><div class="card-h">Cash, latest first</div>
            <div class="scroll-x"><table class="tbl" style="min-width:520px"><thead><tr><th scope="col">When</th><th scope="col">Who</th><th scope="col">What</th><th scope="col" style="text-align:right">Amount</th></tr></thead><tbody>
                @foreach ($entries as $e)<tr wire:key="e-{{ $e->id }}"><td>{{ $e->created_at->format('d M, g:i a') }}</td><td>{{ $e->rider->name }}</td><td>{{ $e->kind === RiderCash::TAKEN ? 'Took from customer'.($e->order ? ', '.$e->order->order_number : '') : 'Handed in to '.($e->user->name ?? 'the shop') }}</td><td style="text-align:right">{{ $e->kind === RiderCash::TAKEN ? '' : '−' }}{{ Money::format($e->amount) }}</td></tr>@endforeach
            </tbody></table></div>
        </section>
    @endif
</div>
