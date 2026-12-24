@php
    use App\Domain\Support\Money;
    // Phones get tighter boxes and smaller titles.
    $card = 'rounded-2xl bg-white p-3 shadow-[0_1px_1px_rgba(0,0,0,.1)] md:p-4 lg:p-6';
    $title = 'mb-4 border-l-[3px] border-accent pl-2.5 text-[14px] leading-tight font-semibold text-[#232930] md:mb-5 md:text-[16px]';
    $field = 'h-12 w-full rounded-md border border-stone-300 bg-white px-3.5 text-[15px] text-[#232930] placeholder:text-[#888] focus:border-accent focus:outline-none';
@endphp
<div class="bg-[#f4f4f4] pb-24 md:pb-14"
     x-data x-on:checkout-invalid.window="setTimeout(() => {
        const err = $el.querySelector('.hs-error, [role=alert]');
        if (!err) return;
        const prev = err.previousElementSibling;
        const pick = 'input:not([type=hidden]):not(.sr-only), select, textarea';
        const field = prev ? (prev.matches(pick) ? prev : prev.querySelector(pick)) : null;
        (field || err).scrollIntoView({ behavior: 'smooth', block: 'center' });
        field?.focus({ preventScroll: true });
     }, 60)">
    <div class="border-t border-stone-100 bg-white py-2.5 text-center md:py-6">
        <h1 class="text-[20px] leading-6 font-bold text-[#232930] md:mb-2 md:text-[24px] md:leading-7">{{ __('Checkout') }}</h1>
        <p class="hidden text-[14px] md:block"><a href="{{ route('home') }}" class="font-semibold text-[#444] hover:text-accent">{{ __('Home') }}</a> <span class="text-[#888]">›</span> <span class="text-accent">{{ __('Checkout') }}</span></p>
    </div>
<div class="mx-auto max-w-[1512px] px-2 pt-3 md:px-4 md:pt-6">
    @php $accounts = app(\App\Domain\Customers\CustomerAccounts::class); @endphp
    @if (! auth('customer')->check() && $accounts->anyEnabled())
        {{-- Phones: centred, buttons below. Tablet and up: one row, buttons on the right. --}}
        <div class="mb-4 rounded-md border border-stone-500 px-3 py-2 text-center md:mb-5 md:flex md:items-center md:justify-between md:px-4 md:text-left">
            <p class="text-[14px] text-[#232930] md:text-[16px]">{{ __('Have any account? please login or register') }}</p>
            <div class="mt-2 flex justify-center gap-2 md:mt-0">
                <a href="{{ route('account', ['back' => '/checkout']) }}" class="inline-flex h-[31px] items-center rounded-[4px] border border-accent bg-white px-4 text-[14px] text-[#232930] hover:bg-accent hover:text-white">{{ __('Login') }}</a>
                @if ($accounts->canCreatePasswordAccounts())
                    <a href="{{ route('account.register') }}" class="inline-flex h-[31px] items-center rounded-[4px] border border-accent bg-accent px-4 text-[14px] text-white hover:bg-accent-700">{{ __('Register') }}</a>
                @endif
            </div>
        </div>
    @endif

    @if ($lines->isEmpty())
        <div class="{{ $card }} py-16 text-center">
            <p class="text-[#646464]">{{ __('Your cart is empty.') }}</p>
            <a href="{{ route('shop') }}" class="mt-6 inline-flex h-11 items-center rounded-md bg-accent px-6 font-semibold text-white">{{ __('Start shopping') }}</a>
        </div>
    @else
        <form wire:submit="placeOrder" class="grid items-start gap-4 md:gap-5 lg:grid-cols-[1.4fr_1fr]" novalidate>
            <div class="space-y-4 md:space-y-5">
                {{-- Order review --}}
                <section class="{{ $card }}" aria-labelledby="h-review">
                    <h2 id="h-review" class="{{ $title }}">{{ __('Order review') }}</h2>
                    <ul class="space-y-3">
                        @foreach ($lines as $line)
                            <li class="flex items-center gap-3" wire:key="rv-{{ $line->itemId }}">
                                <span class="size-14 shrink-0 overflow-hidden rounded-md border border-stone-200">@if ($line->photo())<img src="{{ $line->photo()->url('thumb') }}" alt="" width="56" height="56" class="size-full object-cover">@endif</span>
                                <div class="min-w-0 flex-1">
                                    <p class="line-clamp-1 text-[14px] text-[#232930]">{{ $line->name() }}@if ($line->variantTitle()) <span class="text-[#888]">({{ $line->variantTitle() }})</span>@endif</p>
                                    <x-answers :list="$line->answers" class="text-[13px] text-[#646464]" />
                                    <div class="mt-1 flex items-center gap-3 text-[14px]">
                                        <span class="text-[#646464]">{{ __('Qty') }}:</span>
                                        <span class="inline-flex items-center overflow-hidden rounded-full bg-stone-100">
                                            <button type="button" wire:click="changeQuantity({{ $line->itemId }}, -1)" class="grid size-7 place-items-center text-accent" aria-label="{{ __('Decrease quantity') }}">-</button>
                                            <span class="w-7 bg-white text-center font-semibold">{{ $line->quantity }}</span>
                                            <button type="button" wire:click="changeQuantity({{ $line->itemId }}, 1)" class="grid size-7 place-items-center text-accent" aria-label="{{ __('Increase quantity') }}">+</button>
                                        </span>
                                        <span class="font-semibold text-[#232930]">{{ Money::format($line->total()) }}</span>
                                    </div>
                                    @if (! $line->purchasable || ! $line->hasEnoughStock())<p class="text-[12px] text-red-600">{{ __('Not available in this quantity') }}</p>@endif
                                </div>
                                <button type="button" wire:click="removeLine({{ $line->itemId }})" class="grid size-7 place-items-center rounded-[4px] bg-red-500 text-white hover:bg-red-600" aria-label="{{ __('Remove') }}"><x-icon name="x" class="size-4" /></button>
                            </li>
                        @endforeach
                    </ul>
                </section>

                {{-- Shipping address --}}
                <section class="{{ $card }}" aria-labelledby="h-delivery">
                    <h2 id="h-delivery" class="{{ $title }}">{{ $delivers ? __('Shipping Address') : __('Your details') }}</h2>
                    @if (count($ways) > 1)
                        <div class="mb-4 grid grid-cols-[repeat(auto-fit,minmax(130px,1fr))] gap-3" role="radiogroup" aria-label="{{ __('How do you want to get it?') }}">
                            @foreach ($ways as $key => $name)
                                <label @class(['flex min-h-11 cursor-pointer items-center justify-center rounded-md border px-3 py-2 text-center text-[14px] font-medium text-[#232930] focus-within:ring-2 focus-within:ring-accent', 'border-accent bg-[#eef2ff]' => $handover === $key, 'border-stone-300' => $handover !== $key])>
                                    <input type="radio" name="handover" wire:model.live="handover" value="{{ $key }}" class="sr-only">{{ $name }}
                                </label>
                            @endforeach
                        </div>
                    @endif
                    @if ($handover === 'online')
                        <p class="mb-4 rounded-md bg-stone-50 px-3 py-2.5 text-[14px] text-[#444]">{{ $free ? __('Free. You get it online right after you order.') : __('You get it online right after you pay. No address is needed.') }}</p>
                    @endif
                    @if ($handover === 'pickup')
                        <div class="mb-4 rounded-md bg-stone-50 px-3 py-2.5 text-[14px] text-[#444]">
                            <p class="font-medium text-[#232930]">{{ __('Collect it here') }}</p>
                            @if ($where = \App\Domain\Handover\Handover::pickupAddress())<p>{{ $where }}</p>@endif
                            @if ($more = \App\Domain\Handover\Handover::pickupNote())<p>{{ $more }}</p>@endif
                            <p>{{ __('We tell you when it is ready.') }}</p>
                        </div>
                    @endif
                    @if ($times)
                        <div class="mb-4">
                            <label for="slot" class="mb-1.5 block text-[14px] text-[#646464]">{{ $delivers ? __('When should we bring it?') : __('When do you want to collect it?') }}</label>
                            <select id="slot" wire:model.blur="timeKey" class="{{ $field }}" @error('timeKey') aria-invalid="true" @enderror>
                                <option value="">{{ \App\Domain\Handover\TimeSlots::asapAllowed() ? __('As soon as possible') : __('Choose a time') }}</option>
                                @foreach ($times as $day => $options)
                                    <optgroup label="{{ $day }}">@foreach ($options as $key => $time)<option value="{{ $key }}" @disabled($time['full'])>{{ $time['label'] }}@if ($time['full']) ({{ __('Full') }})@endif</option>@endforeach</optgroup>
                                @endforeach
                            </select>
                            @error('timeKey')<p class="hs-error">{{ $message }}</p>@enderror
                        </div>
                    @endif
                    <div class="grid grid-cols-2 gap-x-3 gap-y-3 md:gap-4">
                        <div class="col-span-2 lg:col-span-1">
                            <label for="name" class="sr-only">{{ __('Full name') }}</label>
                            <input id="name" type="text" wire:model.blur="name" autocomplete="name" placeholder="{{ __('Your full name') }} *" class="{{ $field }}" @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
                            @error('name')<p id="name-error" class="hs-error">{{ $message }}</p>@enderror
                        </div>
                        <div class="col-span-2 lg:col-span-1">
                            <label for="phone" class="sr-only">{{ __('Mobile number') }}</label>
                            <div class="flex h-12 items-center gap-2 rounded-md border border-stone-300 bg-white px-1.5 focus-within:border-accent">
                                <span class="rounded-[4px] bg-stone-100 px-2 py-1.5 text-[14px] font-semibold text-[#444]">88</span>
                                <input id="phone" type="tel" inputmode="tel" wire:model.blur="phone" x-data="{ sent: '', full(v) { let d = v.replace(/[০-৯]/g, c => '০১২৩৪৫৬৭৮৯'.indexOf(c)).replace(/\D/g, ''); if (d.startsWith('880')) d = d.slice(2); else if (d.startsWith('88') && d.length === 13) d = d.slice(2); else if (d.length === 10 && d.startsWith('1')) d = '0' + d; return /^(01[3-9]\d{8}|[1-9]\d{6,14}|0\d{7,15})$/.test(d) ? d : ''; } }" x-on:input="const d = full($el.value); if (d && d !== sent) { sent = d; $wire.set('phone', $el.value); }" autocomplete="tel" placeholder="+1 555 123 4567" maxlength="24" class="h-full w-full bg-transparent text-[15px] tracking-wide text-[#232930] placeholder:text-[#888] focus:outline-none" @error('phone') aria-invalid="true" aria-describedby="phone-error" @enderror>
                            </div>
                            @error('phone')<p id="phone-error" class="hs-error">{{ $message }}</p>@enderror
                        </div>
                        @if (settings('checkout.show_email', true))
                            <div class="col-span-2">
                                <label for="email" class="sr-only">{{ __('Email') }}</label>
                                <input id="email" type="email" wire:model.blur="email" autocomplete="email" placeholder="example@gmail.com ({{ __('optional') }})" class="{{ $field }}" @error('email') aria-invalid="true" @enderror>
                                @error('email')<p class="hs-error">{{ $message }}</p>@enderror
                            </div>
                        @endif
                        @if ($delivers)
                        <div class="col-span-2">
                            <label for="address" class="sr-only">{{ __('Full address') }}</label>
                            <input id="address" type="text" wire:model.blur="address" autocomplete="street-address" placeholder="{{ __('ex: House no. / building / street / area') }}" class="{{ $field }}" @error('address') aria-invalid="true" @enderror>
                            @error('address')<p class="hs-error">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="district" class="sr-only">{{ __('District') }}</label>
                            <select id="district" wire:model.live="districtId" class="{{ $field }}" @error('districtId') aria-invalid="true" @enderror>
                                <option value="">{{ __('Select district') }}</option>
                                @foreach ($districts as $d)<option value="{{ $d->id }}">{{ $d->label() }}</option>@endforeach
                            </select>
                            @error('districtId')<p class="hs-error">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="thana" class="sr-only">{{ __('Thana / Upazila') }}</label>
                            <select id="thana" wire:model.live="thanaId" class="{{ $field }}" @disabled(! $districtId) @error('thanaId') aria-invalid="true" @enderror>
                                <option value="">{{ __('Select thana') }}</option>
                                @foreach ($thanas as $t)<option value="{{ $t->id }}">{{ $t->label() }}</option>@endforeach
                            </select>
                            @error('thanaId')<p class="hs-error">{{ $message }}</p>@enderror
                        </div>
                        @endif
                    </div>
                </section>

                @if (settings('checkout.show_billing_address', true))
                    <section class="{{ $card }}" aria-labelledby="h-billing">
                        <label class="flex cursor-pointer items-center justify-between">
                            <h2 id="h-billing" class="border-l-[3px] border-accent pl-2.5 text-[14px] font-semibold text-[#232930] md:text-[16px]">{{ __('Billing Address') }}</h2>
                            <input type="checkbox" wire:model.live="differentBilling" class="size-5 rounded-full accent-[var(--accent)]" aria-label="{{ __('Use a different billing address') }}">
                        </label>
                        @if ($differentBilling)
                            <div class="mt-5 grid gap-4 sm:grid-cols-2">
                                <div>
                                    <label for="billingName" class="sr-only">{{ __('Billing name') }}</label>
                                    <input id="billingName" type="text" wire:model.blur="billingName" placeholder="{{ __('Billing name') }}" class="{{ $field }}">
                                    @error('billingName')<p class="hs-error">{{ $message }}</p>@enderror
                                </div>
                                <div>
                                    <label for="billingAddress" class="sr-only">{{ __('Billing address') }}</label>
                                    <input id="billingAddress" type="text" wire:model.blur="billingAddress" placeholder="{{ __('Billing address') }}" class="{{ $field }}">
                                    @error('billingAddress')<p class="hs-error">{{ $message }}</p>@enderror
                                </div>
                            </div>
                        @endif
                    </section>
                @endif
            </div>

            <div class="space-y-4 md:space-y-5">
                {{-- Payment method --}}
                @if (! $free)
                <section class="{{ $card }}" aria-labelledby="h-payment">
                    <h2 id="h-payment" class="{{ $title }}">{{ __('Payment method') }}</h2>
                    <div class="grid gap-3 sm:grid-cols-2" role="radiogroup" aria-label="{{ __('Payment method') }}">
                        @if ($codEnabled)
                            <label @class(['relative flex h-11 items-center gap-2.5 rounded-md border px-3 text-[14px] text-[#232930]', 'cursor-pointer' => ! $codBlockedAction, 'cursor-not-allowed border-stone-200 bg-stone-50 opacity-60' => $codBlockedAction, 'border-accent bg-[#eef2ff]' => ! $codBlockedAction && $paymentMethod === 'cod', 'border-stone-300' => ! $codBlockedAction && $paymentMethod !== 'cod']) @if ($codBlockedAction) aria-disabled="true" @endif>
                                <input type="radio" wire:model.live="paymentMethod" value="cod" class="sr-only" @disabled($codBlockedAction)>
                                <x-icon name="banknotes" class="size-5 text-emerald-600" /> <span @class(['line-through' => $codBlockedAction])>{{ $delivers ? __('Cash on delivery') : (in_array($handover, ['table', 'visit'], true) ? __('Pay at the shop') : __('Pay when you collect')) }}</span>
                                @if (! $codBlockedAction && $paymentMethod === 'cod')<span class="absolute right-2.5 grid size-5 place-items-center rounded-full bg-accent text-white"><x-icon name="check" class="size-3.5 stroke-2" /></span>@endif
                            </label>
                        @endif
                        @if ($accountLeft !== null)
                            <label @class(['relative flex min-h-11 cursor-pointer items-center gap-2.5 rounded-md border px-3 py-1.5 pr-9 text-[14px] text-[#232930]', 'border-accent bg-[#eef2ff]' => $paymentMethod === 'account', 'border-stone-300' => $paymentMethod !== 'account'])>
                                <input type="radio" wire:model.live="paymentMethod" value="account" class="sr-only">
                                <span>{{ __('Pay later, on your account') }}<span class="block text-[12px] text-[#646464]">{{ __(':amount left', ['amount' => Money::format($accountLeft)]) }}</span></span>
                                @if ($paymentMethod === 'account')<span class="absolute right-2.5 grid size-5 place-items-center rounded-full bg-accent text-white"><x-icon name="check" class="size-3.5 stroke-2" /></span>@endif
                            </label>
                        @endif
                        @foreach ($gateways as $key => $gateway)
                            <label wire:key="pm-{{ $key }}" @class(['relative flex h-11 cursor-pointer items-center gap-2.5 rounded-md border px-3 text-[14px] text-[#232930]', 'border-accent bg-[#eef2ff]' => $paymentMethod === $key, 'border-stone-300' => $paymentMethod !== $key])>
                                <input type="radio" wire:model.live="paymentMethod" value="{{ $key }}" class="sr-only">
                                <span class="grid size-6 place-items-center rounded bg-pink-600 text-[11px] font-bold text-white">{{ mb_substr($gateway->label(), 0, 1) }}</span> {{ $gateway->label() }}
                                @if ($paymentMethod === $key)<span class="absolute right-2.5 grid size-5 place-items-center rounded-full bg-accent text-white"><x-icon name="check" class="size-3.5 stroke-2" /></span>@endif
                            </label>
                        @endforeach
                    </div>
                    @error('paymentMethod')<p class="hs-error">{{ $message }}</p>@enderror
                    @if ($codBlockedAction && $codEnabled)
                        @php $payFirst = $this::payFirstAmount($codBlockedAction, $quote->total(), $quote->deliveryCharge); @endphp
                        <p class="mt-3 rounded-md bg-amber-50 px-3 py-2.5 text-[14px] text-amber-900" role="alert" data-cod-blocked>
                            <strong>{{ __('Cash on delivery is not available for this number.') }}</strong>
                            @if ($gateways === [])
                                {{ __('Please call us to order.') }}
                            @elseif ($codBlockedAction === 'full_payment')
                                {{ __('Please pay :amount online to place your order.', ['amount' => Money::format($payFirst)]) }}
                            @else
                                {{ __('Please pay :amount online now to place your order; the rest is paid on delivery.', ['amount' => Money::format($payFirst)]) }}
                            @endif
                        </p>
                    @endif
                </section>

                @endif

                {{-- Coupon --}}
                <section x-data="{ open: true }" class="rounded-2xl bg-white shadow-[0_1px_1px_rgba(0,0,0,.1)]">
                    <button type="button" x-on:click="open = !open" class="flex w-full items-center justify-between border-b border-stone-100 px-3 py-3 text-left text-[14px] font-medium md:px-4 md:py-4 md:text-[16px] text-[#232930]">
                        {{ __('Have any coupon or gift voucher?') }}
                        <x-icon name="chevron-up" class="size-4 text-accent transition" x-bind:class="open ? '' : 'rotate-180'" />
                    </button>
                    <div x-show="open" class="p-4">
                        @if ($couponCode)
                            <div class="flex items-center justify-between rounded-md bg-emerald-50 px-3 py-2.5 text-sm">
                                <span class="font-semibold text-emerald-800">{{ __('Coupon') }}: {{ $couponCode }}</span>
                                <button type="button" wire:click="removeCoupon" class="text-xs font-medium text-[#646464] underline">{{ __('Remove') }}</button>
                            </div>
                        @else
                            <div class="flex h-12 items-center rounded-md border border-stone-200 pr-1.5">
                                <label for="coupon" class="sr-only">{{ __('Coupon code') }}</label>
                                <input id="coupon" type="text" wire:model="couponInput" wire:keydown.enter.prevent="applyCoupon" placeholder="{{ __('Enter coupon') }}" class="h-full flex-1 bg-transparent px-3 text-[14px] uppercase focus:outline-none" autocomplete="off">
                                <button type="button" wire:click="applyCoupon" class="h-9 rounded-[4px] bg-accent px-3 text-[14px] font-medium text-white hover:bg-accent-700">{{ __('Apply coupon') }}</button>
                            </div>
                        @endif
                        @if ($couponMessage)<p class="mt-1.5 text-sm text-red-600" role="alert">{{ $couponMessage }}</p>@endif
                    </div>
                </section>

                @if (\App\Domain\Checkout\GiftWrap::enabled())
                    @php $giftPrice = \App\Domain\Checkout\GiftWrap::price(); @endphp
                    <section class="{{ $card }}">
                        <label class="flex cursor-pointer items-center gap-2.5 text-[14px] text-[#232930] md:text-[16px]">
                            <input id="gift" type="checkbox" wire:model.live="gift" class="size-[18px] shrink-0 accent-[var(--accent)]">
                            <span class="font-medium">{{ __('This is a gift, please wrap it') }} <span class="text-[#646464]">({{ $giftPrice ? '+'.Money::format($giftPrice) : __('Free') }})</span></span>
                        </label>
                        @if ($gift)
                            <label for="giftMessage" class="mt-4 mb-1.5 block text-[14px] text-[#646464]">{{ __('Message on the card (optional)') }}</label>
                            <textarea id="giftMessage" rows="3" wire:model.blur="giftMessage" maxlength="{{ \App\Domain\Checkout\GiftWrap::MAX_MESSAGE }}" class="w-full rounded-md border border-stone-300 px-3 py-2 text-[14px] focus:border-accent focus:outline-none"></textarea>
                            @error('giftMessage')<p class="hs-error">{{ $message }}</p>@enderror
                            <p class="mt-1.5 text-[12px] text-[#646464]">{{ __('No prices are printed on the paper inside. Write the address of the person who gets the gift above.') }}</p>
                        @endif
                    </section>
                @endif

                {{-- Totals --}}
                <section class="{{ $card }}" aria-label="{{ __('Order total') }}">
                    <dl class="space-y-3 text-[15px]">
                        <div class="flex justify-between"><dt class="text-[#646464]">{{ __('Sub total') }}</dt><dd class="text-[#232930]">{{ Money::format($quote->subtotal) }}</dd></div>
                        @foreach ($quote->discounts as $d)
                            @if ($d['amount'] > 0)<div class="flex justify-between text-emerald-700"><dt>{{ $d['label'] }}</dt><dd>-{{ Money::format($d['amount']) }}</dd></div>@endif
                        @endforeach
                        @if ($delivers)<div class="flex justify-between">
                            <dt class="text-[#646464]">{{ __('Delivery cost') }} @if ($zone)<span class="text-[#999]">({{ $zone->label() }})</span>@endif</dt>
                            <dd class="text-[#232930]">{{ $quote->deliveryCharge === null ? __('Select district') : ($quote->deliveryCharge === 0 ? __('Free') : Money::format($quote->deliveryCharge)) }}</dd>
                        </div>@endif
                        @if ($gift)<div class="flex justify-between"><dt class="text-[#646464]">{{ __('Gift wrap') }}</dt><dd class="text-[#232930]">{{ $quote->giftCharge ? Money::format($quote->giftCharge) : __('Free') }}</dd></div>@endif
                        <div class="flex justify-between border-t border-stone-100 pt-4 text-[17px] font-semibold text-[#232930]"><dt>{{ __('Total') }}</dt><dd>{{ Money::format($quote->total()) }}</dd></div>
                    </dl>
                    @if ($preorderAdvance)
                        <p class="mt-4 rounded-md bg-amber-50 px-3 py-2.5 text-[14px] text-amber-900" role="note">
                            <strong>{{ __('Pre-order') }}:</strong>
                            {{ $preorderAdvance >= 100 || $paymentMethod !== 'cod'
                                ? __('you pay the full amount now to confirm your pre-order.')
                                : __('you pay :percent% (:amount) now to confirm your pre-order; the rest is paid on delivery.', ['percent' => $preorderAdvance, 'amount' => Money::format((int) (ceil($quote->total() * $preorderAdvance / 100 / 100) * 100))]) }}
                        </p>
                    @endif
                </section>

                {{-- Notes (can be switched off: Settings → Delivery & checkout) --}}
                @if ($questions->isNotEmpty())
                    <section class="{{ $card }}" aria-labelledby="h-questions">
                        <h2 id="h-questions" class="{{ $title }}">{{ __('A few questions') }}</h2>
                        <div class="grid gap-3"><x-question-fields :questions="$questions" model="orderAnswers" id="oq" :field="$field" /></div>
                    </section>
                @endif

                @if (settings('checkout.show_note', true))
                <section class="{{ $card }}" x-data="{ n: @js(mb_strlen($note)) }">
                    <label for="note" class="{{ $title }} block">{{ __('Special notes') }} <span class="text-[12px] font-medium text-[#646464]">({{ __('Optional') }})</span></label>
                    <textarea id="note" rows="2" wire:model.blur="note" maxlength="90" x-on:input="n = $event.target.value.length" class="w-full rounded-md border border-stone-300 px-3 py-2 text-[14px] focus:border-accent focus:outline-none"></textarea>
                    <p class="mt-1.5 text-[12px] text-[#646464]"><span x-text="n"></span> / 90 {{ __('characters') }}</p>
                </section>
                @endif

                <x-age-check :age="$minAge" />
                <label class="flex cursor-pointer items-start gap-2.5 px-1 text-[14px] text-[#444]">
                    <input type="checkbox" wire:model="acceptTerms" class="mt-0.5 size-[18px] shrink-0 accent-[var(--accent)]">
                    <span>{{ __('I have read and agree to the') }} <a href="{{ route('pages.show', 'terms') }}" target="_blank" class="font-medium text-accent">{{ __('Terms and Conditions') }}</a>, <a href="{{ route('pages.show', 'privacy-policy') }}" target="_blank" class="font-medium text-accent">{{ __('Privacy Policy') }}</a> &amp; <a href="{{ route('pages.show', 'refund-policy') }}" target="_blank" class="font-medium text-accent">{{ __('Refund and Return Policy') }}</a>.</span>
                </label>
                @error('acceptTerms')<p class="hs-error px-1">{{ __('Please accept the terms to place your order.') }}</p>@enderror

                @if ($error)
                    <p class="rounded-md bg-red-50 px-3 py-2 text-sm font-medium text-red-700" role="alert">{{ $error }}</p>
                @endif
                @if ($blocked)
                    <p class="rounded-md bg-red-50 px-3 py-2 text-sm text-red-700">{{ __('Some items are not available.') }} <a href="{{ route('cart') }}" class="underline">{{ __('Update your cart') }}</a></p>
                @endif

@if ($otpRequired)
                        @include('livewire.storefront.partials.otp')
                    @else
                    {{-- Phones: the button floats at the bottom of the screen; tablet and up: it sits here. --}}
                    <div data-kb-hide class="fixed inset-x-0 bottom-0 z-40 px-5 pb-[calc(1rem+env(safe-area-inset-bottom))] md:static md:p-0">
                        <button type="submit" class="flex h-12 w-full items-center justify-center rounded-md bg-accent text-[14px] font-semibold text-white uppercase shadow-[0_-2px_12px_rgba(0,0,0,.12)] hover:bg-accent-700 disabled:opacity-50 md:shadow-none" wire:loading.attr="disabled" wire:target="placeOrder" @disabled($blocked || ($codBlockedAction && $paymentMethod === 'cod'))>
                            <span wire:loading.remove wire:target="placeOrder">
                                @if ($codBlockedAction && $paymentMethod !== 'cod' && isset($gateways[$paymentMethod]))
                                    {{ __('Pay :amount with :method', ['amount' => Money::format($this::payFirstAmount($codBlockedAction, $quote->total(), $quote->deliveryCharge)), 'method' => $gateways[$paymentMethod]->label()]) }}
                                @else
                                    {{ __('Place order') }} · {{ Money::format($quote->total()) }}
                                @endif
                            </span>
                            <span wire:loading wire:target="placeOrder">{{ __('Placing your order…') }}</span>
                        </button>
                    </div>
                    @endif
                    @if ($terms = settings('checkout.terms_text'))<p class="mt-3 text-xs text-[#888]">{{ $terms }}</p>@endif
            </div>
        </form>
    @endif
</div>
</div>
