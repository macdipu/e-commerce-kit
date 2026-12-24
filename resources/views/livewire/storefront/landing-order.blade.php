@php use App\Domain\Support\Money; @endphp
{{-- One root element for the whole form: Livewire only keeps what is inside the first element in step with the server. --}}
<div data-landing-order>
@if ($preorderMode === 'waitlist')
    {{-- Coming soon: join the waitlist instead of ordering. --}}
    <div class="space-y-5">
        <ul class="space-y-3">
            @foreach ($offers as $offer)
                <li wire:key="wl-{{ $offer->id }}" class="flex items-center gap-3 rounded-2xl border-2 border-stone-200 bg-white p-3">
                    @if (($offer->variant?->image ?? $offer->product->primaryImage))<img src="{{ ($offer->variant?->image ?? $offer->product->primaryImage)->url('thumb') }}" alt="" width="64" height="64" class="size-16 rounded-xl object-cover">@endif
                    <div class="min-w-0 flex-1">
                        <p class="text-xs font-bold text-amber-700">{{ __('Coming soon') }}</p>
                        <p class="font-semibold leading-snug">{{ $offer->product->name }}@if ($offer->variant) — {{ $offer->variant->title }}@endif</p>
                        <p class="text-sm font-bold text-brand-700">{{ Money::format($offer->offer_price ?? $offer->variant->price ?? $offer->product->price) }}</p>
                    </div>
                </li>
            @endforeach
        </ul>
        <div class="rounded-2xl border border-stone-200 bg-white p-5">
            @if ($joined)
                <p class="rounded-lg bg-emerald-50 px-4 py-3 font-medium text-emerald-800" role="status">{{ __('You are on the waitlist. We will send you an SMS when the pre-order opens.') }}</p>
            @else
                <p class="text-lg font-bold">{{ __('Join the pre-order waitlist') }}</p>
                <p class="text-sm text-stone-600">{{ __('We will send one SMS to this number when you can order.') }}</p>
                <form wire:submit="joinWaitlist" class="mt-4 grid gap-3">
                    <div>
                        <label for="wl-name" class="hs-label">{{ __('Your name') }}</label>
                        <input id="wl-name" type="text" wire:model="name" autocomplete="name" class="hs-input py-3">
                    </div>
                    <div>
                        <label for="wl-phone" class="hs-label">{{ __('Mobile number') }} *</label>
                        <input id="wl-phone" type="tel" inputmode="tel" wire:model="phone" autocomplete="tel" placeholder="01XXXXXXXXX" class="hs-input py-3 text-lg">
                        @error('phone')<p class="hs-error">{{ $message }}</p>@enderror
                    </div>
                    @if ($error)<p class="rounded-lg bg-red-50 px-3 py-2 text-sm font-medium text-red-700" role="alert">{{ $error }}</p>@endif
                    <button type="submit" class="hs-btn-primary w-full py-4 text-lg" wire:loading.attr="disabled" wire:target="joinWaitlist">{{ __('Join waitlist') }}</button>
                </form>
            @endif
        </div>
    </div>
@else
<form wire:submit="placeOrder" class="space-y-5" novalidate>
    <ul class="space-y-3">
        @foreach ($offers as $offer)
            @php
                $regular = $offer->variant->price ?? $offer->product->price;
                $price = $offer->offer_price ?? $regular;
                $qty = (int) ($quantities[$offer->id] ?? 0);
            @endphp
            <li wire:key="offer-{{ $offer->id }}" @class(['flex flex-wrap items-center gap-3 rounded-2xl border-2 bg-white p-3 transition', 'border-brand' => $qty > 0, 'border-stone-200' => $qty === 0])>
                @if (($offer->variant?->image ?? $offer->product->primaryImage))<img src="{{ ($offer->variant?->image ?? $offer->product->primaryImage)->url('thumb') }}" alt="" width="64" height="64" class="size-16 rounded-xl object-cover">@endif
                <div class="min-w-0 flex-1">
                    @if ($offer->label)<p class="text-xs font-bold text-accent-700">{{ $offer->label }}</p>@endif
                    <p class="font-semibold leading-snug">{{ $offer->product->name }}@if ($offer->variant) — {{ $offer->variant->title }}@endif</p>
                    <p class="text-sm"><span class="font-bold text-brand-700">{{ Money::format($price) }}</span>@if ($price < $regular) <span class="text-stone-400 line-through">{{ Money::format($regular) }}</span>@endif</p>
                </div>
                <div class="flex items-center rounded-xl border border-stone-300 bg-white">
                    <button type="button" wire:click="decrement({{ $offer->id }})" class="grid size-10 place-items-center disabled:opacity-40" @disabled($qty === 0) aria-label="{{ __('Decrease quantity') }}"><x-icon name="minus" class="size-4" /></button>
                    <span class="w-7 text-center font-bold" aria-live="polite">{{ $qty }}</span>
                    <button type="button" wire:click="increment({{ $offer->id }})" class="grid size-10 place-items-center" aria-label="{{ __('Increase quantity') }}"><x-icon name="plus" class="size-4" /></button>
                </div>
                @if ($qty > 0 && $offer->product->isBooking())
                    <div class="w-full border-t border-stone-200 pt-3"><label for="lb-{{ $offer->id }}" class="hs-label">{{ __('Time') }} *</label><x-booking-select :choices="\App\Domain\Bookings\Bookings::choices($offer->product)" :model="'itemAnswers.'.$offer->id.'.booking'" :id="'lb-'.$offer->id" class="hs-input py-3" /></div>
                @endif
                @if ($qty > 0 && ($asks = $questions->forProduct($offer->product))->isNotEmpty())
                    <div class="grid w-full gap-3 border-t border-stone-200 pt-3"><x-question-fields :questions="$asks" :model="'itemAnswers.'.$offer->id" :id="'lq-'.$offer->id" /></div>
                @endif
            </li>
        @endforeach
    </ul>

    <div class="grid gap-4 rounded-2xl border border-stone-200 bg-white p-5 sm:grid-cols-2">
        <div class="sm:col-span-2">
            <label for="lo-name" class="hs-label">{{ __('Full name') }} *</label>
            <input id="lo-name" type="text" wire:model.blur="name" autocomplete="name" class="hs-input py-3" @error('name') aria-invalid="true" @enderror>
            @error('name')<p class="hs-error">{{ $message }}</p>@enderror
        </div>
        <div class="sm:col-span-2">
            <label for="lo-phone" class="hs-label">{{ __('Mobile number') }} *</label>
            <input id="lo-phone" type="tel" inputmode="tel" wire:model.blur="phone" x-data="{ sent: '', full(v) { let d = v.replace(/[০-৯]/g, c => '০১২৩৪৫৬৭৮৯'.indexOf(c)).replace(/\D/g, ''); if (d.startsWith('880')) d = d.slice(2); else if (d.startsWith('88') && d.length === 13) d = d.slice(2); else if (d.length === 10 && d.startsWith('1')) d = '0' + d; return /^(01[3-9]\d{8}|[1-9]\d{9,14})$/.test(d) && ! /^(01[3-9]\d{7}|880\d*)$/.test(d) ? d : ''; } }" x-on:input.debounce.600ms="const d = full($el.value); if (d && d !== sent) { sent = d; $wire.set('phone', $el.value); }" autocomplete="tel" placeholder="01712345678" maxlength="24" class="hs-input py-3 text-lg" @error('phone') aria-invalid="true" @enderror>
            @error('phone')<p class="hs-error">{{ $message }}</p>@enderror
        </div>
        @if (! $fixed)
        @if ($districts->isNotEmpty())
        <div>
            <label for="lo-district" class="hs-label">{{ __('District') }} @if (settings('checkout.require_district', true))*@endif</label>
            <select id="lo-district" wire:model.live="districtId" class="hs-input py-3" @error('districtId') aria-invalid="true" @enderror>
                <option value="">{{ __('Select district') }}</option>
                @foreach ($districts as $d)<option value="{{ $d->id }}">{{ $d->label() }}</option>@endforeach
            </select>
            @error('districtId')<p class="hs-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="lo-thana" class="hs-label">{{ __('Thana / Upazila') }}</label>
            <select id="lo-thana" wire:model.live="thanaId" class="hs-input py-3" @disabled(! $districtId)>
                <option value="">{{ $districtId ? __('Select thana') : __('Select district first') }}</option>
                @foreach ($thanas as $t)<option value="{{ $t->id }}">{{ $t->label() }}</option>@endforeach
            </select>
            @error('thanaId')<p class="hs-error">{{ $message }}</p>@enderror
        </div>
        @endif
        <div class="sm:col-span-2">
            <label for="lo-address" class="hs-label">{{ __('Full address') }} *</label>
            <textarea id="lo-address" rows="2" wire:model.blur="address" placeholder="{{ __('House, road, area, landmark') }}" class="hs-input py-3" @error('address') aria-invalid="true" @enderror></textarea>
            @error('address')<p class="hs-error">{{ $message }}</p>@enderror
        </div>
        @elseif ($fixed === 'online')
            <p class="text-sm text-stone-600 sm:col-span-2">{{ __('You get it online right after you pay. No address is needed.') }}</p>
        @endif
        @if (($asks = $questions->forOrder())->isNotEmpty())
            <div class="grid gap-4 sm:col-span-2"><x-question-fields :questions="$asks" model="orderAnswers" id="loq" /></div>
        @endif
        @if (! $fixed && \App\Domain\Checkout\GiftWrap::enabled())
            @php $giftPrice = \App\Domain\Checkout\GiftWrap::price(); @endphp
            <div class="sm:col-span-2">
                <label class="flex cursor-pointer items-center gap-2.5"><input id="lo-gift" type="checkbox" wire:model.live="gift" class="size-[18px] shrink-0"><span>{{ __('This is a gift, please wrap it') }} ({{ $giftPrice ? '+'.Money::format($giftPrice) : __('Free') }})</span></label>
                @if ($gift)
                    <label for="lo-gift-message" class="hs-label mt-3">{{ __('Message on the card (optional)') }}</label>
                    <textarea id="lo-gift-message" rows="2" wire:model.blur="giftMessage" maxlength="{{ \App\Domain\Checkout\GiftWrap::MAX_MESSAGE }}" class="hs-input py-3"></textarea>
                    @error('giftMessage')<p class="hs-error">{{ $message }}</p>@enderror
                @endif
            </div>
        @endif
        @if (settings('checkout.show_note', true))
        <div class="sm:col-span-2">
            <label for="lo-note" class="hs-label">{{ __('Special notes') }} <span class="font-normal text-stone-500">({{ __('Optional') }})</span></label>
            <textarea id="lo-note" rows="2" maxlength="500" wire:model.blur="note" class="hs-input py-3" @error('note') aria-invalid="true" @enderror></textarea>
            @error('note')<p class="hs-error">{{ $message }}</p>@enderror
        </div>
        @endif
    </div>

    <div class="rounded-2xl border border-stone-200 bg-white p-5">
        <dl class="space-y-2 text-sm">
            <div class="flex justify-between"><dt class="text-stone-600">{{ __('Subtotal') }}</dt><dd>{{ Money::format($quote->subtotal) }}</dd></div>
            @foreach ($quote->discounts as $d)
                @if ($d['amount'] > 0)<div class="flex justify-between font-medium text-brand-700"><dt>{{ $d['label'] }}</dt><dd>-{{ Money::format($d['amount']) }}</dd></div>@endif
            @endforeach
            <div class="flex justify-between">
                <dt class="text-stone-600">{{ __('Delivery') }} @if ($zone)<span class="text-stone-400">({{ $zone->label() }})</span>@endif</dt>
                <dd>{{ $fixed || $quote->freeDelivery ? __('Free') : ($quote->deliveryCharge === null ? __('Select district') : ($quote->deliveryCharge === 0 ? __('Free') : Money::format($quote->deliveryCharge))) }}</dd>
            </div>
            @if ($quote->giftCharge)<div class="flex justify-between"><dt class="text-stone-600">{{ __('Gift wrap') }}</dt><dd>{{ Money::format($quote->giftCharge) }}</dd></div>@endif
            <div class="flex justify-between border-t border-stone-200 pt-2 text-lg font-bold"><dt>{{ __('Total') }}</dt><dd class="text-brand-700">{{ Money::format($quote->total()) }}</dd></div>
        </dl>
        @if ($advance)
            <p class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900"><strong>{{ __('Pre-order') }}:</strong>
                {{ $advance >= 100 ? __('you pay the full amount now to confirm your pre-order.') : __('you pay :percent% (:amount) now to confirm; the rest is paid on delivery.', ['percent' => $advance, 'amount' => Money::format((int) (ceil($quote->total() * $advance / 100 / 100) * 100))]) }}</p>
        @elseif ($codBlockedAction)
            @php $payFirst = $this::payFirstAmount($codBlockedAction, $quote->total(), $quote->deliveryCharge); @endphp
            <p class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900" role="alert" data-cod-blocked>
                <strong>{{ __('Cash on delivery is not available for this number.') }}</strong>
                {{ $codBlockedAction === 'full_payment'
                    ? __('Please pay :amount online to place your order.', ['amount' => Money::format($payFirst)])
                    : __('Please pay :amount online now to place your order; the rest is paid on delivery.', ['amount' => Money::format($payFirst)]) }}
            </p>
        @else
            <p class="mt-3 flex items-center gap-2 text-sm text-stone-600"><x-icon name="banknotes" class="size-4 text-brand" /> {{ __('Cash on delivery — pay when you receive.') }}</p>
        @endif

        @if ($error)<p class="mt-4 rounded-lg bg-red-50 px-3 py-2 text-sm font-medium text-red-700" role="alert">{{ $error }}</p>@endif

        @if ($otpRequired)
            @include('livewire.storefront.partials.otp')
        @else
        <x-age-check :age="$minAge" class="mt-4" />
        <button type="submit" class="hs-btn-primary mt-5 w-full py-4 text-lg" wire:loading.attr="disabled" wire:target="placeOrder">
            <span wire:loading.remove wire:target="placeOrder">
                @if ($codBlockedAction && ! $advance && $payWith)
                    {{ __('Pay :amount with :method', ['amount' => Money::format($this::payFirstAmount($codBlockedAction, $quote->total(), $quote->deliveryCharge)), 'method' => $payWith]) }}
                @else
                    {{ $buttonText ?: ($advance ? __('Pre-order now') : __('Order now')) }} · {{ Money::format($quote->total()) }}
                @endif
            </span>
            <span wire:loading wire:target="placeOrder">{{ __('Placing your order…') }}</span>
        </button>
        @endif
        @unless ($preorderMode === 'preorder')
            <button type="button" wire:click="addToCart" class="mt-2 w-full text-center text-sm font-medium text-stone-600 underline">{{ __('Add to cart and keep shopping') }}</button>
        @endunless
    </div>
</form>
@endif
</div>
