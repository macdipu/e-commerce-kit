@php
    use App\Domain\Shipping\Enums\PayoutLineState;
    use App\Domain\Support\Money;
    $canOrders = auth()->user()->can(\App\Domain\Access\Permission::ManageOrders->value);
    $draft = $payout->isDraft();
    $clean = $difference === 0 && $loose === 0;
@endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end">
        <div style="display:flex;gap:12px;align-items:center;flex-wrap:wrap"><h1 class="h1">{{ $courierName }} payout{{ $payout->reference ? ' '.$payout->reference : '' }}</h1><span class="chip {{ $draft ? 'c-pending' : 'c-paid' }}">{{ $draft ? 'To confirm' : 'Confirmed' }}</span></div>
        <div style="display:flex;gap:12px;flex-wrap:wrap">
            <a href="{{ route('admin.courier-cash.index') }}" wire:navigate class="btn btn-ghost">Back</a>
            @if ($draft)
                <button type="button" wire:click="delete" wire:confirm="Delete this payout? Nothing was recorded on orders yet." class="btn btn-danger">Delete</button>
            @else
                <button type="button" wire:click="undo" wire:confirm="Undo this payout? Its cash is taken off all its orders." wire:loading.attr="disabled" wire:target="undo" class="btn btn-outline">Undo</button>
            @endif
        </div>
    </div>

    @error('payout')<div class="banner-note bad" role="alert"><span>{{ $message }}</span></div>@enderror

    <div style="display:flex;flex-wrap:wrap;gap:20px;align-items:flex-start">
        <section class="card" style="flex:1 1 340px" aria-label="Totals"><div class="card-h">Totals</div>
            <div style="padding:20px;display:flex;flex-direction:column;gap:12px">
                @foreach ([['Cash collected', Money::format($collected)], ['Courier charges', Money::format(-$fee)], ['Should arrive', Money::format($collected - $fee)], ['Arrived on '.$payout->paid_on->format('j M Y'), Money::format($payout->received_amount)]] as [$label, $value])
                    <div style="display:flex;justify-content:space-between;gap:12px"><span class="sub">{{ $label }}</span><span class="v">{{ $value }}</span></div>
                @endforeach
                <div class="sep"></div>
                <div data-difference style="display:flex;justify-content:space-between;gap:12px;font-size:18px;color:{{ $difference === 0 ? 'var(--good-ink)' : 'var(--bad)' }}"><b>{{ $difference === 0 ? 'Adds up' : ($difference < 0 ? 'Too little arrived' : 'Too much arrived') }}</b><b>{{ Money::format(abs($difference)) }}</b></div>
            </div>
        </section>
        <section class="card" style="flex:1 1 340px" aria-label="Record the cash"><div class="card-h">{{ $draft ? 'Record the cash' : 'Recorded' }}</div>
            <div style="padding:20px;display:flex;flex-direction:column;gap:12px">
                @if ($draft)
                    <p class="sub">The cash is added to each order that matches. Order statuses do not change.</p>
                    @if ($loose > 0)<p class="sub" style="color:var(--bad)">{{ $loose }} {{ $loose === 1 ? 'parcel is' : 'parcels are' }} not found or already paid. {{ $loose === 1 ? 'Its' : 'Their' }} cash will not be added to an order.</p>@endif
                    @if (! $clean)
                        <label class="field"><span>What explains the difference?</span><input id="p-note" class="input" type="text" wire:model="note" maxlength="255" placeholder="e.g. Courier took off an old charge">@error('note')<span class="err">{{ $message }}</span>@enderror</label>
                    @endif
                    <div><button type="button" wire:click="confirmPayout" wire:confirm="Record this cash on the orders?" wire:loading.attr="disabled" wire:target="confirmPayout" class="btn btn-primary">Confirm payout</button></div>
                @else
                    <p class="sub">Confirmed {{ $payout->confirmed_at?->format('j M Y, g:i a') }}{{ $payout->confirmer ? ' by '.$payout->confirmer->name : '' }}.</p>
                    @if ($payout->note)<p class="v">{{ $payout->note }}</p>@endif
                @endif
            </div>
        </section>
    </div>

    <section class="card" style="overflow:hidden">
        <div class="card-h" style="flex-wrap:wrap">Parcels<span class="sp"><x-admin.select-menu label="Show:" model="state" :value="$state" :options="['' => 'All ('.$counts->sum().')'] + collect($states)->mapWithKeys(fn ($s) => [$s->value => $s->label().' ('.$counts[$s->value].')'])->all()" /></span></div>
        <div class="scroll-x"><table class="tbl" style="min-width:820px">
            <thead><tr><th scope="col">Parcel</th><th scope="col">Order</th><th scope="col">Expected</th><th scope="col">Collected</th><th scope="col">Charge</th><th scope="col">Result</th><th scope="col"></th></tr></thead>
            <tbody>
                @forelse ($lines as $l)
                    <tr wire:key="line-{{ $l->id }}">
                        <td><span class="code">{{ $l->parcel_ref }}</span></td>
                        <td>@if (! $l->shipment?->order)—@elseif ($canOrders)<a href="{{ route('admin.orders.show', $l->shipment->order->order_number) }}" wire:navigate>#{{ $l->shipment->order->order_number }}</a>@else#{{ $l->shipment->order->order_number }}@endif</td>
                        <td>{{ $l->shipment ? Money::format($l->expected) : '—' }}</td><td class="v">{{ Money::format($l->collected) }}</td><td>{{ Money::format($l->fee) }}</td>
                        <td><span class="chip {{ $l->state->chip() }}">{{ $l->state->label() }}</span>@if ($l->state === PayoutLineState::Short) <span class="k">{{ Money::format($l->expected - $l->collected) }} short{{ $l->accepted_at ? ', accepted' : '' }}</span>@endif</td>
                        <td style="text-align:right">
                            @if ($draft)<button type="button" class="btn btn-ghost btn-sm" wire:click="removeLine({{ $l->id }})" wire:confirm="Take parcel {{ $l->parcel_ref }} off this payout?" aria-label="Remove parcel {{ $l->parcel_ref }}">Remove</button>
                            @elseif ($l->posted && $l->state === PayoutLineState::Short)<button type="button" class="btn btn-ghost btn-sm" wire:click="accept({{ $l->id }}, {{ $l->accepted_at ? 'false' : 'true' }})">{{ $l->accepted_at ? 'Still expect it' : 'Accept as final' }}</button>@endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7">No parcels.</td></tr>
                @endforelse
            </tbody>
        </table></div>
        @if ($lines->hasPages())<div style="padding:14px 20px;border-top:1px solid var(--line)"><x-admin.list-pager :paginator="$lines" noun="parcels" one="parcel" /></div>@endif
    </section>
</div>
