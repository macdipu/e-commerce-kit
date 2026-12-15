{{--
    Orders page, "Incomplete" tab: customers who typed a valid phone number at checkout but did not place the order.
    Same table as the orders list (layouts/table), with what a checkout does not have yet (order number, payment,
    address, delivery) left blank. They are NOT orders (never counted or reported as purchases). Staff call them:
      - they want it → ✓ opens the order form filled with what they typed; staff fill in what is missing, and it saves as a confirmed order
      - no answer → stays in the list, with the time of the call
      - they don't want it → ✕ "Not interested" (leaves the list; can be brought back)
    Rows come from LeadRows.
--}}
@php
    use App\Domain\Access\Permission as P;
    use App\Domain\Checkout\Models\CheckoutSession;
    use App\Domain\Support\Money;
    $canCreateOrder = auth()->user()->can(P::CreateOrders->value);
@endphp

<p class="sub" style="margin-top:-6px">
    Not orders yet. Call them: if they want it, press <b>✓</b> and fill in anything missing.
    @if ($leadStats)
        <span class="k" style="display:inline-block;margin-left:6px">
            {{ number_format($leadStats['abandoned_today']) }} left today ({{ Money::format($leadStats['abandoned_today_value']) }})
            · {{ number_format($leadStats['recovered_week']) }} won back this week ({{ Money::format($leadStats['recovered_week_value']) }})
            @if ($leadStats['recovery_rate'] !== null) · {{ $leadStats['recovery_rate'] }}% recovered in 30 days @endif
        </span>
    @endif
</p>

<div class="ol"><div class="card" style="overflow:hidden">
    <div class="scroll-x">
        <table class="tbl ol-t">
            <thead>
                <tr>
                    <th class="ol-w-cb"></th>
                    <th>Order</th>
                    <th>Customer</th>
                    <th>Items</th>
                    <th class="r">Amount</th>
                    <th>Payment</th>
                    <th>Success · Reports</th>
                    <th class="r">Status · Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($leadRows as $r)
                    @php $s = $r['lead']; $open = in_array($s->status, CheckoutSession::OPEN_STATUSES, true); @endphp
                    <tr wire:key="lead-{{ $r['id'] }}">
                        <td class="c-cb"></td>
                        <td class="c-ord">
                            <span class="ol-c">
                                <span class="sub xs" title="{{ $r['placed'] }}">{{ $r['time'] }}, {{ $r['day'] }}</span>
                                @include('livewire.admin.orders.row.source', ['src' => $r['source'], 'srcSize' => 18, 'srcLabel' => true])
                            </span>
                        </td>
                        <td class="c-cust">
                            <span class="ol-c">
                                @if ($r['name'] !== '')<b class="v">{{ $r['name'] }}</b>@endif
                                <span class="sub sm"><span class="ol-line">{{ $r['phone'] }}@if ($r['canContact'])<x-admin.contact-buttons :phone="$r['rawPhone']" :name="$r['name'] ?: null" size="xs" />@endif</span></span>
                                @if ($r['address'] !== '' || $r['area'] !== '')
                                    <span class="ol-addr ol-clamp" title="{{ trim($r['address'].', '.$r['area'], ', ') }}"><x-admin.lucide name="map-pin" class="i i-xs" /><span>{{ trim($r['address'].', '.$r['area'], ', ') }}</span></span>
                                @endif
                                @if ($r['zone'])
                                    <span class="ol-zone"><x-admin.lucide name="truck" class="i i-xs" />{{ $r['zone'] }} {{ $r['charge'] }}</span>
                                @endif
                            </span>
                        </td>
                        <td class="c-items">@if ($r['items'])@include('livewire.admin.orders.row.stack', ['stkSize' => 34, 'stkMax' => 4])@endif</td>
                        <td class="c-amt r"><span class="ol-c"><span class="v">{{ $r['total'] }}</span>@if ($r['charge'] !== null)<span class="sub xs">Delivery {{ $r['charge'] }}</span>@endif</span></td>
                        <td class="c-pay"></td>
                        <td class="c-tr">@include('livewire.admin.orders.row.trust', ['ringSize' => 38, 'trustMode' => 'stack'])</td>
                        <td class="c-act r">
                            <span class="ol-c ol-end" style="gap:6px">
                                <span class="{{ $r['status']['class'] }}">{{ $r['status']['label'] }}</span>
                                <span class="sub xs ol-clamp" title="{{ $r['status']['line'] }}">{{ $r['status']['line'] }}</span>
                                @if ($open && $r['missing'])
                                    <span class="xs ol-clamp" style="color:var(--warn-ink);font-weight:500" title="Ask the customer for these before confirming">Ask for: {{ implode(', ', $r['missing']) }}</span>
                                @endif
                                <span class="ol-acts-i">
                                    @if ($s->status === 'converted')
                                        @if ($s->order)
                                            <a href="{{ route('admin.orders.show', $s->order) }}" wire:navigate class="icon-btn icon-btn-sm ol-ai ol-ai-ghost" title="Open order #{{ $s->order->order_number }}" aria-label="Open order #{{ $s->order->order_number }}"><x-admin.lucide name="external" class="i i-sm" /></a>
                                        @endif
                                    @elseif ($s->status === CheckoutSession::DECLINED)
                                        <button type="button" wire:click="leadReopen({{ $s->id }})" class="icon-btn icon-btn-sm ol-ai ol-ai-ghost" title="Bring back to the follow-up list" aria-label="Bring back"><x-admin.lucide name="undo" class="i i-sm" /></button>
                                    @else
                                        @if ($canCreateOrder)
                                            <a href="{{ route('admin.orders.create', ['checkout' => $s->uuid, 'confirm' => 1]) }}" wire:navigate class="icon-btn icon-btn-sm ol-ai ol-ai-primary" title="Confirm order: the customer wants it. Opens the order form with what they typed; fill in what is missing, then save" aria-label="Confirm order"><x-admin.lucide name="check" class="i i-sm" /></a>
                                        @endif
                                        <button type="button" wire:click="openSms('checkout', {{ $s->id }})" class="icon-btn icon-btn-sm ol-ai ol-ai-ghost" title="Send SMS" aria-label="Send SMS"><x-admin.lucide name="mail" class="i i-sm" /></button>
                                        <button type="button" wire:click="leadNoAnswer({{ $s->id }})" wire:loading.attr="disabled" wire:target="leadNoAnswer({{ $s->id }})" class="icon-btn icon-btn-sm ol-ai ol-ai-ghost" title="No answer: keep it in the list and note the call" aria-label="No answer"><x-admin.lucide name="clock" class="i i-sm" /></button>
                                        <button type="button" wire:click="leadDeclined({{ $s->id }})" wire:confirm="Mark as not interested? It leaves the follow-up list." class="icon-btn icon-btn-sm ol-ai ol-ai-danger" title="Not interested" aria-label="Not interested"><x-admin.lucide name="x" class="i i-sm" /></button>
                                    @endif
                                </span>
                            </span>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8"><div class="empty"><x-icon name="cart" class="i-lg" /><p>No incomplete checkouts here. Try another step, status or date.</p></div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div></div>

<x-admin.list-pager :paginator="$leads" noun="checkouts" one="checkout" />
