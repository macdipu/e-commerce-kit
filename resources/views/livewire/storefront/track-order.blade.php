@php
    use App\Domain\Orders\Enums\OrderStatus;
    use App\Domain\Support\Money;
    $steps = [OrderStatus::Pending, OrderStatus::Confirmed, $order?->isDelivery() === false ? OrderStatus::ReadyToShip : OrderStatus::Shipped, OrderStatus::Delivered];
@endphp
<div class="mt-6">
    @if ($stage === 'form')
        <p class="text-stone-600">{{ __('Enter your order number and the mobile number you ordered with.') }}</p>
        <form wire:submit="find" class="mt-5 grid gap-4 rounded-2xl border border-stone-200 p-4 sm:grid-cols-2 sm:p-6">
            <div>
                <label for="tr-order" class="hs-label">{{ __('Order number') }}</label>
                <input id="tr-order" type="text" wire:model="orderNumber" autocomplete="off" autocapitalize="characters" class="hs-input font-mono uppercase" placeholder="EK-XXXXXXXX">
                @error('orderNumber')<p class="hs-error">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="tr-phone" class="hs-label">{{ __('Mobile number') }}</label>
                <input id="tr-phone" type="tel" inputmode="tel" wire:model="phone" autocomplete="tel" class="hs-input" placeholder="01XXXXXXXXX">
                @error('phone')<p class="hs-error">{{ $message }}</p>@enderror
            </div>
            <div class="sm:col-span-2">
                <button type="submit" class="hs-btn-primary w-full py-3 sm:w-auto" wire:loading.attr="disabled">{{ __('Track order') }}</button>
            </div>
        </form>
    @elseif ($stage === 'otp')
        <form wire:submit="verify" class="mt-5 space-y-4 rounded-2xl border border-stone-200 p-4 sm:p-6">
            <p class="text-stone-700">{{ __('We sent a 6-digit code to your mobile. Enter it to see your order.') }}</p>
            @if ($demoCode)<p class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800">{{ __('Demo mode — no SMS is sent. Your code is') }} <strong>{{ $demoCode }}</strong></p>@endif
            <div>
                <label for="tr-code" class="hs-label">{{ __('Code') }}</label>
                <input id="tr-code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" wire:model="code" class="hs-input max-w-40 text-center font-mono text-lg tracking-widest">
                @error('code')<p class="hs-error">{{ $message }}</p>@enderror
            </div>
            <div class="flex gap-2">
                <button type="submit" class="hs-btn-primary">{{ __('Show my order') }}</button>
                <button type="button" wire:click="startOver" class="hs-btn-ghost">{{ __('Start over') }}</button>
            </div>
        </form>
    @elseif ($order)
        @php
            $status = $order->status;
            $current = match (true) {
                $status->needsConfirmation() => 0,
                ! $order->isDelivery() && $status === OrderStatus::ReadyToShip => 2,
                in_array($status, [OrderStatus::Confirmed, OrderStatus::Processing, OrderStatus::ReadyToShip], true) => 1,
                $status === OrderStatus::Shipped => 2,
                in_array($status, [OrderStatus::Delivered, OrderStatus::PartialDelivered], true) => 3,
                default => null,
            };
            $shipment = $order->shipments->first();
        @endphp
        <div class="space-y-5">
            <div class="rounded-2xl border border-stone-200 p-4 sm:p-6">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <p class="font-mono text-lg font-bold text-stone-900">{{ $order->order_number }}</p>
                    <p class="text-sm text-stone-500">{{ __('Placed :date', ['date' => $order->placed_at->translatedFormat('j M Y, g:i a')]) }}</p>
                </div>
                <p class="mt-2 text-lg font-semibold text-brand-700" role="status">{{ $order->customerStepLabel() }}</p>
                @if ($order->table_name !== null)<p class="mt-1 text-sm text-stone-600">{{ __('At table :name', ['name' => $order->table_name]) }}</p>
                @elseif ($order->handover === 'visit')<p class="mt-1 text-sm text-stone-600">{{ __('Come to') }}@if ($where = \App\Domain\Handover\Handover::pickupAddress()): {{ $where }}@endif</p>
                @elseif ($order->handover === 'pickup')<p class="mt-1 text-sm text-stone-600">{{ __('Collect from the shop') }}@if ($where = \App\Domain\Handover\Handover::pickupAddress()): {{ $where }}@endif</p>@endif
                @if ($wanted = $order->wantedText())<p class="mt-1 text-sm font-medium text-stone-900">{{ $wanted }}</p>@endif

                @if ($current !== null && $order->handover !== 'online')
                    <ol class="mt-5 grid grid-cols-4 gap-1 text-center text-xs sm:text-sm" aria-label="{{ __('Order progress') }}">
                        @foreach ($steps as $k => $step)
                            <li class="flex flex-col items-center gap-1.5">
                                <span @class(['grid size-8 place-items-center rounded-full text-sm font-bold', 'bg-brand-600 text-white' => $k <= $current, 'bg-stone-100 text-stone-400' => $k > $current]) @if ($k === $current) aria-current="step" @endif>{{ $k + 1 }}</span>
                                <span @class(['text-stone-900 font-medium' => $k <= $current, 'text-stone-400' => $k > $current])>{{ $order->customerStepLabel($step) }}</span>
                            </li>
                        @endforeach
                    </ol>
                @endif

                @if ($shipment)
                    <div class="mt-5 rounded-xl bg-stone-50 px-4 py-3 text-sm">
                        <p><span class="text-stone-500">{{ __('Courier') }}:</span> <span class="font-medium text-stone-900">{{ ucfirst($shipment->courier) }}</span></p>
                        @if ($shipment->tracking_code || $shipment->consignment_id)
                            <p><span class="text-stone-500">{{ __('Tracking number') }}:</span> <span class="font-mono font-medium text-stone-900">{{ $shipment->tracking_code ?: $shipment->consignment_id }}</span></p>
                        @endif
                    </div>
                @endif
            </div>

            <x-online-goods :order="$order" />

            <div class="rounded-2xl border border-stone-200 p-4 sm:p-6">
                <h2 class="font-semibold text-stone-900">{{ __('Items') }}</h2>
                <ul class="mt-3 divide-y divide-stone-100 text-sm">
                    @foreach ($order->items as $item)
                        <li class="flex justify-between gap-3 py-2">
                            <span class="text-stone-700">{{ $item->quantity }} × {{ $item->name }}@if ($item->variant_title) ({{ $item->variant_title }})@endif<x-answers :list="$item->answers" class="text-[13px] text-stone-500" />
                                @if ($until = \App\Domain\Warranty\Warranty::until($order, $item))<span class="block text-[13px] text-stone-500">{{ $until->isFuture() ? __('Warranty until :date', ['date' => $until->translatedFormat('j M Y')]) : __('Warranty ended on :date', ['date' => $until->translatedFormat('j M Y')]) }}</span>@endif
                                @if (($serials = $item->serials->whereNull('returned_at'))->isNotEmpty())<span class="block text-[13px] break-words text-stone-500">{{ __('Serial number') }}: {{ $serials->pluck('serial')->implode(', ') }}</span>@endif</span>
                            <span class="shrink-0 font-medium">{{ Money::format($item->unit_price * $item->quantity) }}</span>
                        </li>
                    @endforeach
                </ul>
                <dl class="mt-3 space-y-1 border-t border-stone-100 pt-3 text-sm">
                    @if ($order->isDelivery())<div class="flex justify-between"><dt class="text-stone-500">{{ __('Delivery charge') }}</dt><dd>{{ Money::format($order->delivery_charge) }}</dd></div>@endif
                    @if ($order->is_gift)<div class="flex justify-between"><dt class="text-stone-500">{{ __('Gift wrap') }}</dt><dd>{{ $order->gift_charge ? Money::format($order->gift_charge) : __('Free') }}</dd></div>@endif
                    @if ($order->discount_amount > 0)<div class="flex justify-between"><dt class="text-stone-500">{{ __('Discount') }}</dt><dd>−{{ Money::format($order->discount_amount) }}</dd></div>@endif
                    <div class="flex justify-between font-semibold"><dt>{{ __('Total') }}</dt><dd>{{ Money::format($order->total) }}</dd></div>
                    @if ($order->paid_amount > 0)<div class="flex justify-between text-brand-700"><dt>{{ __('Paid') }}</dt><dd>{{ Money::format($order->paid_amount) }}</dd></div>@endif
                    <div class="flex justify-between font-semibold"><dt>{{ $order->onAccount() ? __('To pay later, on your account') : \App\Domain\Handover\Handover::payLabel($order->handover) }}</dt><dd>{{ Money::format($order->amountDue() + $order->owed()) }}</dd></div>
                </dl>
                <button type="button" wire:click="orderAgain" wire:loading.attr="disabled" wire:target="orderAgain" class="hs-btn-secondary mt-4">{{ __('Order again') }}</button>
                @error('again')<p class="hs-error" role="alert">{{ $message }}</p>@enderror
            </div>

            <livewire:storefront.order-requests :order-id="$order->id" :key="'requests-'.$order->id" />

            @if ($order->history->isNotEmpty())
                <div class="rounded-2xl border border-stone-200 p-4 sm:p-6">
                    <h2 class="font-semibold text-stone-900">{{ __('History') }}</h2>
                    <ol class="mt-3 space-y-2 text-sm">
                        @foreach ($order->history as $h)
                            <li class="flex justify-between gap-3"><span class="text-stone-700">{{ $order->customerStepLabel($h->to_status) }}</span><time class="shrink-0 text-stone-500">{{ $h->created_at->translatedFormat('j M, g:i a') }}</time></li>
                        @endforeach
                    </ol>
                </div>
            @endif

            <div class="flex flex-wrap gap-3">
                @if ($phone = settings('business.phone'))<a href="tel:{{ $phone }}" class="hs-btn-secondary"><x-icon name="phone" class="size-4" /> {{ __('Call us') }}</a>@endif
                <button type="button" wire:click="startOver" class="hs-btn-ghost">{{ __('Track another order') }}</button>
            </div>
        </div>
    @endif
</div>
