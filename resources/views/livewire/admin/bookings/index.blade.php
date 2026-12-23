@php use App\Domain\Support\Clock; use App\Domain\Support\Phone; @endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Bookings</h1><p class="sub">Who comes when. Set the times of a service on its product: “How it is sold”.</p></div>
    @if ($untimed->isNotEmpty())
        <section class="card"><div class="card-h">Still without a time</div>
            <div style="padding:8px 20px 16px">@foreach ($untimed as $i)<p style="display:flex;justify-content:space-between;gap:12px;padding:8px 0" wire:key="u-{{ $i->id }}"><span><span class="v">{{ $i->name }}</span> · {{ $i->order->shipping_name }} · <a class="link" href="{{ route('admin.orders.show', $i->order) }}" wire:navigate>{{ $i->order->order_number }}</a></span><button type="button" class="link" wire:click="startMove({{ $i->id }})">Set time</button></p>@endforeach</div>
        </section>
    @endif
    <label class="field" style="max-width:200px"><span>From</span><input id="bk-from" class="input" type="date" wire:model.live="from"></label>
    <section class="card">
        @if ($items->isEmpty())
            <div class="empty"><p>No bookings from this day on.</p></div>
        @else
            <div class="scroll-x"><table class="tbl" style="min-width:700px">
                <thead><tr><th scope="col">Time</th><th scope="col">Service</th><th scope="col">Places</th><th scope="col">Customer</th><th scope="col">Order</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>@foreach ($items as $i)<tr wire:key="i-{{ $i->id }}"><td><span class="v">{{ $i->booked_from->format('D j M') }}</span><span class="help" style="display:block">{{ Clock::range($i->booked_from, $i->booked_until) }}</span></td><td class="v">{{ $i->name }}@if ($i->variant_title)<span class="help" style="display:block">{{ $i->variant_title }}</span>@endif</td><td>{{ $i->quantity }}</td><td>{{ $i->order->shipping_name }}<span class="help" style="display:block">{{ $canSeePhone ? $i->order->shipping_phone : Phone::mask($i->order->shipping_phone) }}</span></td><td><a class="link" href="{{ route('admin.orders.show', $i->order) }}" wire:navigate>{{ $i->order->order_number }}</a><span class="help" style="display:block">{{ $i->order->stepLabel() }}</span></td><td style="text-align:right"><button type="button" class="link" wire:click="startMove({{ $i->id }})">Change time</button></td></tr>@endforeach</tbody>
            </table></div>
            @if ($items->hasPages())<div style="padding:14px 20px;border-top:1px solid var(--line)"><x-admin.list-pager :paginator="$items" noun="bookings" one="booking" /></div>@endif
        @endif
    </section>
    @if ($move)
        <div class="modal-bg" role="dialog" aria-modal="true" aria-labelledby="mv-title" wire:keydown.escape="cancel">
            <form wire:submit="move" class="card modal" style="width:100%;max-width:440px">
                <div class="card-h" style="font-size:18px"><span id="mv-title">{{ $move->name }}</span><button type="button" class="icon-btn sp" aria-label="Close" wire:click="cancel"><x-admin.lucide name="x" class="i" width="18" height="18" /></button></div>
                <div style="padding:20px"><label class="field"><span>New time</span><x-booking-select :choices="$choices" model="timeKey" id="bk-time" class="input" />@error('timeKey')<span class="err" role="alert">{{ $message }}</span>@enderror</label></div>
                <div style="display:flex;gap:12px;justify-content:flex-end;padding:16px 20px;border-top:1px solid var(--line)"><button type="button" class="btn btn-ghost" wire:click="cancel">Cancel</button><button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="move">Save time</button></div>
            </form>
        </div>
    @endif
</div>
