@php
    use App\Domain\Support\Money;
    // Phones get tighter boxes.
    $card = 'rounded-3xl border border-line bg-white p-4 md:p-7';
    $title = 'shop-h3 mb-4 md:mb-5';
    $field = 'shop-input';
@endphp
<div class="pb-24 md:pb-8"
     x-data x-on:checkout-invalid.window="setTimeout(() => {
        const err = $el.querySelector('.hs-error, [role=alert]');
        if (!err) return;
        const prev = err.previousElementSibling;
        const pick = 'input:not([type=hidden]):not(.sr-only), select, textarea';
        const field = prev ? (prev.matches(pick) ? prev : prev.querySelector(pick)) : null;
        (field || err).scrollIntoView({ behavior: 'smooth', block: 'center' });
        field?.focus({ preventScroll: true });
     }, 60)">
    <div class="mx-auto max-w-[1180px] px-4 lg:px-8">
    {{-- Where the customer is: cart, details, done --}}
    <ol class="flex items-center gap-2.5 pt-6 text-[14px] text-muted md:pt-9 md:text-[15px]" aria-label="{{ __('Checkout') }}">
        <li><a href="{{ route('cart') }}" class="font-medium text-ink underline underline-offset-4">{{ __('Cart') }}</a></li>
        <li class="h-px w-6 bg-stone-300 md:w-12" aria-hidden="true"></li>
        <li class="rounded-full bg-brand px-3.5 py-1 font-semibold text-on-brand" aria-current="step">{{ __('Your details') }}</li>
        <li class="h-px w-6 bg-stone-300 md:w-12" aria-hidden="true"></li>
        <li>{{ __('Order placed') }}</li>
    </ol>
    <h1 class="pt-4 pb-5 font-sign font-extrabold tracking-[-0.025em] text-ink text-[44px] leading-none md:pb-8 md:text-[64px]">{{ __('Checkout') }}</h1>
    @php $accounts = app(\App\Domain\Customers\CustomerAccounts::class); @endphp
    @if (! auth('customer')->check() && $accounts->anyEnabled())
        {{-- Phones: centred, buttons below. Tablet and up: one row, buttons on the right. --}}
        <div class="mb-5 flex flex-wrap items-center justify-between gap-x-4 gap-y-2 rounded-2xl bg-wash px-4 py-3 md:px-7">
            <p class="text-[15px] text-ink">{{ __('Have any account? please login or register') }}</p>
            <div class="flex gap-5 text-[15px] font-semibold text-ink">
                <a href="{{ route('account', ['back' => '/checkout']) }}" class="py-1 underline underline-offset-4">{{ __('Login') }}</a>
                @if ($accounts->canCreatePasswordAccounts())
                    <a href="{{ route('account.register') }}" class="py-1 underline underline-offset-4">{{ __('Register') }}</a>
                @endif
            </div>
        </div>
    @endif

    @if ($lines->isEmpty())
        <div class="{{ $card }} py-16 text-center">
            <p class="text-muted">{{ __('Your cart is empty.') }}</p>
            <a href="{{ route('shop') }}" class="shop-btn mt-6">{{ __('Start shopping') }}</a>
        </div>
    @else
        <form wire:submit="placeOrder" class="grid items-start gap-4 md:gap-5 lg:grid-cols-[1.35fr_1fr] lg:gap-8" novalidate>
            <div class="space-y-4 md:space-y-5">
                {{-- Order review --}}
                <section class="{{ $card }}" aria-labelledby="h-review">
                    <h2 id="h-review" class="{{ $title }}">{{ __('Order review') }}</h2>
                    <ul class="space-y-3">
                        @foreach ($lines as $line)
                            <li class="flex items-center gap-3" wire:key="rv-{{ $line->itemId }}">
                                <span class="size-16 shrink-0 overflow-hidden rounded-xl bg-wash">@if ($line->photo())<img src="{{ $line->photo()->url('thumb') }}" alt="" width="56" height="56" class="size-full object-cover">@endif</span>
                                <div class="min-w-0 flex-1">
                                    <p class="line-clamp-2 text-[15px] font-medium text-ink">{{ $line->name() }}@if ($line->variantTitle()) <span class="text-muted">({{ $line->variantTitle() }})</span>@endif</p>
                                    <x-answers :list="$line->answers" class="text-[13px] text-muted" />
                                    <div class="mt-1 flex items-center gap-3 text-[14px]">
                                        <span class="inline-flex items-center rounded-full border border-stone-300">
                                            <button type="button" wire:click="changeQuantity({{ $line->itemId }}, -1)" class="grid size-9 place-items-center rounded-full text-[17px] text-ink hover:bg-wash" aria-label="{{ __('Decrease quantity') }}">-</button>
                                            <span class="w-6 text-center font-semibold">{{ $line->quantity }}</span>
                                            <button type="button" wire:click="changeQuantity({{ $line->itemId }}, 1)" class="grid size-9 place-items-center rounded-full text-[17px] text-ink hover:bg-wash" aria-label="{{ __('Increase quantity') }}">+</button>
                                        </span>
                                        <span class="font-semibold text-ink">{{ Money::format($line->total()) }}</span>
                                    </div>
                                    @if (! $line->purchasable || ! $line->hasEnoughStock())<p class="text-[12px] text-red-600">{{ __('Not available in this quantity') }}</p>@endif
                                </div>
                                <button type="button" wire:click="removeLine({{ $line->itemId }})" class="grid size-10 place-items-center self-start rounded-full text-muted hover:bg-wash hover:text-ink" aria-label="{{ __('Remove') }}"><x-icon name="x" class="size-4" /></button>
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
                                <label @class(['flex min-h-11 cursor-pointer items-center justify-center rounded-xl border px-3 py-2 text-center text-[14px] font-medium text-ink focus-within:ring-2 focus-within:ring-ink', 'border-ink ring-1 ring-ink' => $handover === $key, 'border-stone-300' => $handover !== $key])>
                                    <input type="radio" name="handover" wire:model.live="handover" value="{{ $key }}" class="sr-only">{{ $name }}
                                </label>
                            @endforeach
                        </div>
                    @endif
                    @if ($handover === 'online')
                        <p class="mb-4 rounded-xl bg-wash px-3 py-2.5 text-[15px] text-ink-2">{{ $free ? __('Free. You get it online right after you order.') : __('You get it online right after you pay. No address is needed.') }}</p>
                    @endif
                    @if ($handover === 'pickup')
                        <div class="mb-4 rounded-xl bg-wash px-3 py-2.5 text-[15px] text-ink-2">
                            <p class="font-medium text-ink">{{ __('Collect it here') }}</p>
                            @if ($where = \App\Domain\Handover\Handover::pickupAddress())<p>{{ $where }}</p>@endif
                            @if ($more = \App\Domain\Handover\Handover::pickupNote())<p>{{ $more }}</p>@endif
                            <p>{{ __('We tell you when it is ready.') }}</p>
                        </div>
                    @endif
                    @if ($times)
                        <div class="mb-4">
                            <label for="slot" class="mb-1.5 block text-[14px] text-muted">{{ $delivers ? __('When should we bring it?') : __('When do you want to collect it?') }}</label>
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
                            <label for="name" class="shop-label">{{ __('Full name') }} *</label>
                            <input id="name" type="text" wire:model.blur="name" autocomplete="name" class="{{ $field }}" @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
                            @error('name')<p id="name-error" class="hs-error">{{ $message }}</p>@enderror
                        </div>
                        <div class="col-span-2 lg:col-span-1">
                            <label for="phone" class="shop-label">{{ __('Mobile number') }} *</label>
                            <input id="phone" type="tel" inputmode="tel" wire:model.blur="phone" x-data="{ sent: '', full(v) { let d = v.replace(/[০-৯]/g, c => '০১২৩৪৫৬৭৮৯'.indexOf(c)).replace(/\D/g, ''); if (d.startsWith('880')) d = d.slice(2); else if (d.startsWith('88') && d.length === 13) d = d.slice(2); else if (d.length === 10 && d.startsWith('1')) d = '0' + d; return /^(01[3-9]\d{8}|[1-9]\d{9,14})$/.test(d) && ! /^(01[3-9]\d{7}|880\d*)$/.test(d) ? d : ''; } }" x-on:input.debounce.600ms="const d = full($el.value); if (d && d !== sent) { sent = d; $wire.set('phone', $el.value); }" autocomplete="tel" placeholder="01712345678" maxlength="24" class="shop-input" @error('phone') aria-invalid="true" aria-describedby="phone-error" @enderror>
                            @error('phone')<p id="phone-error" class="hs-error">{{ $message }}</p>@enderror
                        </div>
                        @if (settings('checkout.show_email', true))
                            <div class="col-span-2">
                                <label for="email" class="shop-label">{{ __('Email') }} <span class="font-normal text-muted">({{ __('optional') }})</span></label>
                                <input id="email" type="email" wire:model.blur="email" autocomplete="email" placeholder="example@gmail.com" class="{{ $field }}" @error('email') aria-invalid="true" @enderror>
                                @error('email')<p class="hs-error">{{ $message }}</p>@enderror
                            </div>
                        @endif
                        @if ($delivers)
                        <div class="col-span-2">
                            <label for="address" class="shop-label">{{ __('Full address') }} *</label>
                            <input id="address" type="text" wire:model.blur="address" autocomplete="street-address" placeholder="{{ __('ex: House no. / building / street / area') }}" class="{{ $field }}" @error('address') aria-invalid="true" @enderror>
                            @error('address')<p class="hs-error">{{ $message }}</p>@enderror
                        </div>
                        @if ($districts->isNotEmpty())
                        <div>
                            <label for="district" class="shop-label">{{ __('District') }}</label>
                            <select id="district" wire:model.live="districtId" class="{{ $field }}" @error('districtId') aria-invalid="true" @enderror>
                                <option value="">{{ __('Select district') }}</option>
                                @foreach ($districts as $d)<option value="{{ $d->id }}">{{ $d->label() }}</option>@endforeach
                            </select>
                            @error('districtId')<p class="hs-error">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="thana" class="shop-label">{{ __('Thana / Upazila') }}</label>
                            <select id="thana" wire:model.live="thanaId" class="{{ $field }}" @disabled(! $districtId) @error('thanaId') aria-invalid="true" @enderror>
                                <option value="">{{ __('Select thana') }}</option>
                                @foreach ($thanas as $t)<option value="{{ $t->id }}">{{ $t->label() }}</option>@endforeach
                            </select>
                            @error('thanaId')<p class="hs-error">{{ $message }}</p>@enderror
                        </div>
                        @endif
                        @endif
                    </div>
                </section>

                @if (settings('checkout.show_billing_address', true))
                    <section class="{{ $card }}" aria-labelledby="h-billing">
                        <label class="flex cursor-pointer items-center justify-between gap-4">
                            <h2 id="h-billing" class="shop-h3">{{ __('Billing Address') }}</h2>
                            <input type="checkbox" wire:model.live="differentBilling" class="size-5 rounded-full accent-[var(--color-ink)]" aria-label="{{ __('Use a different billing address') }}">
                        </label>
                        @if ($differentBilling)
                            <div class="mt-5 grid gap-4 sm:grid-cols-2">
                                <div>
                                    <label for="billingName" class="shop-label">{{ __('Billing name') }}</label>
                                    <input id="billingName" type="text" wire:model.blur="billingName" placeholder="{{ __('Billing name') }}" class="{{ $field }}">
                                    @error('billingName')<p class="hs-error">{{ $message }}</p>@enderror
                                </div>
                                <div>
                                    <label for="billingAddress" class="shop-label">{{ __('Billing address') }}</label>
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
                            <label @class(['relative flex min-h-14 items-center gap-2.5 rounded-xl border px-4 text-[15px] text-ink', 'cursor-pointer' => ! $codBlockedAction, 'cursor-not-allowed border-line bg-wash opacity-60' => $codBlockedAction, 'border-ink ring-1 ring-ink' => ! $codBlockedAction && $paymentMethod === 'cod', 'border-stone-300' => ! $codBlockedAction && $paymentMethod !== 'cod']) @if ($codBlockedAction) aria-disabled="true" @endif>
                                <input type="radio" wire:model.live="paymentMethod" value="cod" class="sr-only" @disabled($codBlockedAction)>
                                <x-icon name="banknotes" class="size-5 text-emerald-600" /> <span @class(['line-through' => $codBlockedAction])>{{ $delivers ? __('Cash on delivery') : (in_array($handover, ['table', 'visit'], true) ? __('Pay at the shop') : __('Pay when you collect')) }}</span>
                                @if (! $codBlockedAction && $paymentMethod === 'cod')<span class="absolute right-3 grid size-5 place-items-center rounded-full bg-ink text-white"><x-icon name="check" class="size-3.5 stroke-2" /></span>@endif
                            </label>
                        @endif
                        @if ($accountLeft !== null)
                            <label @class(['relative flex min-h-14 cursor-pointer items-center gap-2.5 rounded-xl border px-4 py-1.5 pr-9 text-[15px] text-ink', 'border-ink ring-1 ring-ink' => $paymentMethod === 'account', 'border-stone-300' => $paymentMethod !== 'account'])>
                                <input type="radio" wire:model.live="paymentMethod" value="account" class="sr-only">
                                <span>{{ __('Pay later, on your account') }}<span class="block text-[12px] text-muted">{{ __(':amount left', ['amount' => Money::format($accountLeft)]) }}</span></span>
                                @if ($paymentMethod === 'account')<span class="absolute right-3 grid size-5 place-items-center rounded-full bg-ink text-white"><x-icon name="check" class="size-3.5 stroke-2" /></span>@endif
                            </label>
                        @endif
                        @foreach ($gateways as $key => $gateway)
                            <label wire:key="pm-{{ $key }}" @class(['relative flex min-h-14 cursor-pointer items-center gap-2.5 rounded-xl border px-4 text-[15px] text-ink', 'border-ink ring-1 ring-ink' => $paymentMethod === $key, 'border-stone-300' => $paymentMethod !== $key])>
                                <input type="radio" wire:model.live="paymentMethod" value="{{ $key }}" class="sr-only">
                                <span class="grid size-6 place-items-center rounded bg-pink-600 text-[11px] font-bold text-white">{{ mb_substr($gateway->label(), 0, 1) }}</span> {{ $gateway->label() }}
                                @if ($paymentMethod === $key)<span class="absolute right-3 grid size-5 place-items-center rounded-full bg-ink text-white"><x-icon name="check" class="size-3.5 stroke-2" /></span>@endif
                            </label>
                        @endforeach
                    </div>
                    @error('paymentMethod')<p class="hs-error">{{ $message }}</p>@enderror
                    @if ($codBlockedAction && $codEnabled)
                        @php $payFirst = $this::payFirstAmount($codBlockedAction, $quote->total(), $quote->deliveryCharge); @endphp
                        <p class="mt-3 rounded-xl bg-amber-50 px-3 py-2.5 text-[14px] text-amber-900" role="alert" data-cod-blocked>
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
                <section x-data="{ open: true }" class="rounded-3xl border border-line bg-white">
                    <button type="button" x-on:click="open = !open" class="flex w-full items-center justify-between px-4 py-4 text-left text-[15px] font-semibold text-ink md:px-7 md:py-5">
                        {{ __('Have any coupon or gift voucher?') }}
                        <x-icon name="chevron-up" class="size-4 stroke-2 text-muted transition" x-bind:class="open ? '' : 'rotate-180'" />
                    </button>
                    <div x-show="open" class="px-4 pb-4 md:px-7 md:pb-7">
                        @if ($couponCode)
                            <div class="flex items-center justify-between rounded-xl bg-emerald-50 px-3 py-2.5 text-sm">
                                <span class="font-semibold text-emerald-800">{{ __('Coupon') }}: {{ $couponCode }}</span>
                                <button type="button" wire:click="removeCoupon" class="text-xs font-medium text-muted underline">{{ __('Remove') }}</button>
                            </div>
                        @else
                            <div class="flex h-12 items-center rounded-xl border border-stone-300 pr-1 focus-within:border-ink">
                                <label for="coupon" class="sr-only">{{ __('Coupon code') }}</label>
                                <input id="coupon" type="text" wire:model="couponInput" wire:keydown.enter.prevent="applyCoupon" placeholder="{{ __('Enter coupon') }}" class="h-full flex-1 bg-transparent px-3 text-[14px] uppercase focus:outline-none" autocomplete="off">
                                <button type="button" wire:click="applyCoupon" class="h-10 rounded-lg px-4 text-[14px] font-semibold text-ink hover:bg-wash">{{ __('Apply coupon') }}</button>
                            </div>
                        @endif
                        @if ($couponMessage)<p class="mt-1.5 text-sm text-red-600" role="alert">{{ $couponMessage }}</p>@endif
                    </div>
                </section>

                @if (\App\Domain\Checkout\GiftWrap::enabled())
                    @php $giftPrice = \App\Domain\Checkout\GiftWrap::price(); @endphp
                    <section class="{{ $card }}">
                        <label class="flex cursor-pointer items-center gap-2.5 text-[15px] text-ink md:text-[16px]">
                            <input id="gift" type="checkbox" wire:model.live="gift" class="size-[18px] shrink-0 accent-[var(--color-ink)]">
                            <span class="font-medium">{{ __('This is a gift, please wrap it') }} <span class="text-muted">({{ $giftPrice ? '+'.Money::format($giftPrice) : __('Free') }})</span></span>
                        </label>
                        @if ($gift)
                            <label for="giftMessage" class="mt-4 mb-1.5 block text-[14px] text-muted">{{ __('Message on the card (optional)') }}</label>
                            <textarea id="giftMessage" rows="3" wire:model.blur="giftMessage" maxlength="{{ \App\Domain\Checkout\GiftWrap::MAX_MESSAGE }}" class="shop-input"></textarea>
                            @error('giftMessage')<p class="hs-error">{{ $message }}</p>@enderror
                            <p class="mt-1.5 text-[12px] text-muted">{{ __('No prices are printed on the paper inside. Write the address of the person who gets the gift above.') }}</p>
                        @endif
                    </section>
                @endif

                {{-- Totals --}}
                <section class="shop-receipt" aria-label="{{ __('Order total') }}">
                    <dl class="space-y-3 text-[15px]">
                        <div class="flex justify-between"><dt class="text-muted">{{ __('Sub total') }}</dt><dd class="text-ink">{{ Money::format($quote->subtotal) }}</dd></div>
                        @foreach ($quote->discounts as $d)
                            @if ($d['amount'] > 0)<div class="flex justify-between text-emerald-700"><dt>{{ $d['label'] }}</dt><dd>-{{ Money::format($d['amount']) }}</dd></div>@endif
                        @endforeach
                        @if ($delivers)<div class="flex justify-between">
                            <dt class="text-muted">{{ __('Delivery cost') }} @if ($zone)<span class="text-muted">({{ $zone->label() }})</span>@endif</dt>
                            <dd class="text-ink">{{ $quote->deliveryCharge === null ? __('Select district') : ($quote->deliveryCharge === 0 ? __('Free') : Money::format($quote->deliveryCharge)) }}</dd>
                        </div>@endif
                        @if ($gift)<div class="flex justify-between"><dt class="text-muted">{{ __('Gift wrap') }}</dt><dd class="text-ink">{{ $quote->giftCharge ? Money::format($quote->giftCharge) : __('Free') }}</dd></div>@endif
                        <div class="is-total flex justify-between text-[28px] leading-tight text-ink"><dt>{{ __('Total') }}</dt><dd>{{ Money::format($quote->total()) }}</dd></div>
                    </dl>
                    @if ($preorderAdvance)
                        <p class="mt-4 rounded-xl bg-amber-50 px-3 py-2.5 text-[14px] text-amber-900" role="note">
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
                    <label for="note" class="{{ $title }} block">{{ __('Special notes') }} <span class="text-[12px] font-medium text-muted">({{ __('Optional') }})</span></label>
                    <textarea id="note" rows="2" wire:model.blur="note" maxlength="90" x-on:input="n = $event.target.value.length" class="shop-input"></textarea>
                    <p class="mt-1.5 text-[12px] text-muted"><span x-text="n"></span> / 90 {{ __('characters') }}</p>
                </section>
                @endif

                <x-age-check :age="$minAge" />
                <label class="flex cursor-pointer items-start gap-2.5 px-1 text-[15px] text-ink-2">
                    <input type="checkbox" wire:model="acceptTerms" class="mt-0.5 size-[18px] shrink-0 accent-[var(--color-ink)]">
                    <span>{{ __('I have read and agree to the') }} <a href="{{ route('pages.show', 'terms') }}" target="_blank" class="font-medium text-ink underline underline-offset-2">{{ __('Terms and Conditions') }}</a>, <a href="{{ route('pages.show', 'privacy-policy') }}" target="_blank" class="font-medium text-ink underline underline-offset-2">{{ __('Privacy Policy') }}</a> &amp; <a href="{{ route('pages.show', 'refund-policy') }}" target="_blank" class="font-medium text-ink underline underline-offset-2">{{ __('Refund and Return Policy') }}</a>.</span>
                </label>
                @error('acceptTerms')<p class="hs-error px-1">{{ __('Please accept the terms to place your order.') }}</p>@enderror

                @if ($error)
                    <p class="rounded-xl bg-red-50 px-3 py-2 text-sm font-medium text-red-700" role="alert">{{ $error }}</p>
                @endif
                @if ($blocked)
                    <p class="rounded-xl bg-red-50 px-3 py-2 text-sm text-red-700">{{ __('Some items are not available.') }} <a href="{{ route('cart') }}" class="underline">{{ __('Update your cart') }}</a></p>
                @endif

@if ($otpRequired)
                        @include('livewire.storefront.partials.otp')
                    @else
                    {{-- Phones: the button floats at the bottom of the screen; tablet and up: it sits here. --}}
                    <div data-kb-hide class="fixed inset-x-0 bottom-0 z-40 border-t border-line bg-white px-4 pt-3 pb-[calc(0.75rem+env(safe-area-inset-bottom))] md:static md:border-0 md:p-0">
                        <button type="submit" class="shop-btn h-14! w-full text-[17px]!" wire:loading.attr="disabled" wire:target="placeOrder" @disabled($blocked || ($codBlockedAction && $paymentMethod === 'cod'))>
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
                    @if ($terms = settings('checkout.terms_text'))<p class="mt-3 text-xs text-muted">{{ $terms }}</p>@endif
            </div>
        </form>
    @endif
</div>
</div>
