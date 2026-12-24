@php use App\Domain\Support\Money; @endphp
<x-layouts.store :title="__('Thank you for your order')" noindex>
    {{-- No Purchase for orders from a landing page whose tracking is off (tracking_context.tracking_off). --}}
    @if (\App\Domain\Tracking\PurchaseRules::qualifies($order) && empty($order->tracking_context['tracking_off']))
        <x-tracking.event name="Purchase" :data="\App\Domain\Tracking\Tracking::orderData($order)" :event-id="\App\Domain\Tracking\Tracking::purchaseEventId($order)" />
    @elseif (empty($order->tracking_context['tracking_off']) && ! $order->status->isVoid())
        {{-- Waiting for staff to confirm, or for a payment: not a Purchase yet. A separate event says an order came in. --}}
        <x-tracking.event name="OrderPlaced" :data="\App\Domain\Tracking\Tracking::orderData($order)" :event-id="'placed.'.$order->order_number" />
    @endif
    <div class="mx-auto max-w-2xl px-4 py-10 sm:py-14">
        <div class="text-center">
            <span class="mx-auto grid size-16 place-items-center rounded-full bg-brand-50 text-accent-ink"><x-icon name="check" class="size-8" /></span>
            <h1 class="mt-5 font-sign text-[38px] leading-none font-extrabold tracking-[-0.02em] text-ink sm:text-[56px]">{{ __('Thank you! Your order has been placed.') }}</h1>
            @if ($order->status->needsConfirmation())<p class="mt-2 text-ink-2">{{ __('We will call you soon to confirm your order.') }}</p>@endif
            <p class="mt-4 inline-block rounded-xl bg-stone-100 px-4 py-2 font-mono text-lg font-bold tracking-wider text-ink">{{ $order->order_number }}</p>
            <p class="mt-1 text-xs text-muted">{{ __('Keep this order number to track your order.') }}</p>
        </div>

        <div class="mt-8 rounded-2xl border border-line">
            <ul class="divide-y divide-line px-5 text-sm">
                @foreach ($order->items as $item)
                    <li class="flex justify-between gap-4 py-3">
                        <span class="text-ink">{{ $item->name }}@if ($item->variant_title) <span class="text-muted">({{ $item->variant_title }})</span>@endif × {{ $item->quantity }}<x-answers :list="$item->answers" class="text-[13px] text-muted" /></span>
                        <span class="font-medium">{{ Money::format($item->line_total) }}</span>
                    </li>
                @endforeach
            </ul>
            <dl class="space-y-2 border-t border-line bg-wash px-5 py-4 text-sm">
                <div class="flex justify-between"><dt class="text-ink-2">{{ __('Subtotal') }}</dt><dd>{{ Money::format($order->subtotal) }}</dd></div>
                @if ($order->discount_amount)<div class="flex justify-between"><dt class="text-ink-2">{{ __('Discount') }}</dt><dd>-{{ Money::format($order->discount_amount) }}</dd></div>@endif
                @if ($order->isDelivery())<div class="flex justify-between"><dt class="text-ink-2">{{ __('Delivery') }}</dt><dd>{{ $order->delivery_charge ? Money::format($order->delivery_charge) : __('Free') }}</dd></div>@endif
                @if ($order->is_gift)<div class="flex justify-between"><dt class="text-ink-2">{{ __('Gift wrap') }}</dt><dd>{{ $order->gift_charge ? Money::format($order->gift_charge) : __('Free') }}</dd></div>@endif
                <div class="flex justify-between text-base font-bold"><dt>{{ $order->onAccount() ? __('To pay later, on your account') : ($order->isDelivery() ? __('Total to pay on delivery') : \App\Domain\Handover\Handover::payLabel($order->handover)) }}</dt><dd class="text-accent-ink">{{ Money::format($order->amountDue() + $order->owed()) }}</dd></div>
            </dl>
        </div>

        <x-online-goods :order="$order" class="mt-6" />

        @if ($order->handover !== 'online')
        <div class="mt-6 rounded-2xl border border-line p-5 text-sm">
            <p class="font-semibold text-ink">{{ $order->isDelivery() ? __('Delivery to') : ($order->table_name !== null ? __('At table :name', ['name' => $order->table_name]) : ($order->handover === 'visit' ? __('Come to') : __('Collect from the shop'))) }}</p>
            <p class="mt-1 text-ink-2">{{ $order->shipping_name }} · {{ $order->shipping_phone }}</p>
            @if ($order->isDelivery())
            <p class="text-ink-2">{{ $order->shipping_address }}@if ($order->thana_name), {{ $order->thana_name }}@endif @if ($order->district_name), {{ $order->district_name }}@endif</p>
            @elseif ($order->table_name === null)
                <p class="text-ink-2">{{ \App\Domain\Handover\Handover::pickupAddress() }}</p>
                <p class="text-muted">{{ \App\Domain\Handover\Handover::pickupNote() }}</p>
                @if ($order->handover === 'pickup')<p class="mt-2 text-muted">{{ __('We tell you when it is ready.') }}</p>@endif
            @endif
            @if ($wanted = $order->wantedText())<p class="mt-2 font-medium text-ink">{{ $wanted }}</p>@endif
            @if ($order->zone?->estimated_days)<p class="mt-2 text-muted">{{ __('Estimated delivery: :days days', ['days' => $order->zone->estimated_days]) }}</p>@endif
        </div>
        @endif

        <div class="mt-8 flex flex-col gap-3 sm:flex-row sm:justify-center">
            <a href="{{ route('shop') }}" class="hs-btn-primary">{{ __('Continue shopping') }}</a>
            <a href="{{ route('orders.track', ['order' => $order->order_number, 'key' => $order->tracking_key]) }}" class="hs-btn-secondary">{{ __('Track this order') }}</a>
            @if ($phone = settings('business.phone'))
                <a href="tel:{{ $phone }}" class="hs-btn-secondary"><x-icon name="phone" class="size-4" /> {{ __('Questions? Call :phone', ['phone' => $phone]) }}</a>
            @endif
        </div>
    </div>
</x-layouts.store>
