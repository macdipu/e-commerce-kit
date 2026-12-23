@php use App\Domain\Orders\Enums\OrderStatus; use App\Domain\Support\Money; @endphp
<div style="display:flex;flex-direction:column;gap:20px;max-width:720px" wire:poll.30s.visible>
    <div data-page-head><h1 class="h1">My deliveries</h1></div>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
        <div class="card" style="padding:16px"><p class="k">Cash with you</p><p style="font-size:22px;font-weight:600">{{ Money::format($held) }}</p></div>
        <div class="card" style="padding:16px"><p class="k">Delivered today</p><p style="font-size:22px;font-weight:600">{{ $doneToday }}</p></div>
    </div>
    @if ($error)<div class="banner-note bad" role="alert"><span>{{ $error }}</span></div>@endif
    @foreach (['On the way' => $onTheWay, 'To pick up' => $waiting] as $title => $orders)
        @if ($orders->isNotEmpty())
            <section style="display:flex;flex-direction:column;gap:12px" aria-label="{{ $title }}">
                <h2 class="v" style="font-size:17px">{{ $title }} ({{ $orders->count() }})</h2>
                @foreach ($orders as $order)
                    @php $due = $order->amountDue(); $place = implode(', ', array_filter([$order->shipping_address, $order->thana_name, $order->district_name])); @endphp
                    <article class="card" style="padding:16px;display:flex;flex-direction:column;gap:12px" wire:key="d-{{ $order->id }}" data-delivery="{{ $order->order_number }}">
                        <div style="display:flex;justify-content:space-between;gap:12px;align-items:flex-start">
                            <div style="min-width:0"><p class="v" style="font-size:16px">{{ $order->shipping_name }}</p><p class="k">{{ $order->order_number }} · {{ $order->stepLabel() }}</p></div>
                            {{-- They need the number to bring the order, so it shows here without the "full phone numbers" permission. --}}
                            <x-admin.contact-buttons :phone="$order->shipping_phone" :name="$order->shipping_name" :order="$order->order_number" size="lg" />
                        </div>
                        <p style="overflow-wrap:anywhere">{{ $place }} <a class="link" href="https://www.google.com/maps/search/?api=1&query={{ rawurlencode($place) }}" target="_blank" rel="noopener noreferrer">Map</a></p>
                        @if ($wanted = $order->wantedText())<p class="v">{{ $wanted }}</p>@endif
                        <p class="k">{{ $order->items->map(fn ($i) => $i->quantity.' × '.$i->name.($i->variant_title ? ' ('.$i->variant_title.')' : ''))->implode(', ') }}</p>
                        @if ($order->customer_note)<div class="banner-note" role="note"><span>{{ $order->customer_note }}</span></div>@endif
                        <p style="font-size:18px"><b>{{ $due > 0 ? 'Take '.Money::format($due) : 'Paid, take no money' }}</b></p>
                        @if ($order->status === OrderStatus::Shipped)
                            @if ($failing === $order->id)
                                <p class="v">Why not?</p>
                                @foreach (\App\Livewire\Admin\Riders\MyDeliveries::REASONS as $i => $reason)<button type="button" class="btn btn-ghost" wire:click="couldNotDeliver({{ $i }})" wire:loading.attr="disabled">{{ $reason }}</button>@endforeach
                                <button type="button" class="link" wire:click="startFailing">Go back</button>
                            @else
                                <button type="button" class="btn btn-primary" style="min-height:48px" wire:click="deliver({{ $order->id }}, {{ $due }})" wire:loading.attr="disabled" wire:confirm="{{ $due > 0 ? 'Did you take '.Money::format($due).'?' : 'Did the customer get it?' }}">{{ $due > 0 ? 'Delivered, took '.Money::format($due) : 'Delivered' }}</button>
                                <button type="button" class="btn btn-ghost" wire:click="startFailing({{ $order->id }})">Could not deliver</button>
                            @endif
                        @else
                            <button type="button" class="btn btn-primary" style="min-height:48px" wire:click="pickUp({{ $order->id }})" wire:loading.attr="disabled">Picked up</button>
                        @endif
                    </article>
                @endforeach
            </section>
        @endif
    @endforeach
    @if ($onTheWay->isEmpty() && $waiting->isEmpty())<div class="card" style="padding:24px"><p class="sub">Nothing to deliver now. New orders show here by themselves.</p></div>@endif
</div>
