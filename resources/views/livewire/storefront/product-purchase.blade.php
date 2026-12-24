@php
    use App\Domain\Support\Money;
    $discount = Money::discountPercent($price, $compareAt);
    // A full time is not a sold-out service: another one can be chosen.
    $soldOut = $available !== null && $available <= 0 && ! $product->isBooking();
    $waitlist = $product->isWaitlist();
    $preorder = $product->isPreorder();
    // Buttons the owner chose to show (Settings → Storefront → Product page; a product's own design can hide the call/WhatsApp ones).
    $buttons = \App\Domain\Content\ProductPageOptions::buttons();
    $phone = \App\Domain\Catalog\ProductPageDesign::shows($product, 'order_call') ? settings('business.phone') : null;
    $wa = \App\Domain\Catalog\ProductPageDesign::shows($product, 'order_whatsapp') && ($w = \App\Domain\Support\Phone::normalize(settings('business.whatsapp'))) ? \App\Domain\Support\Phone::toE164Digits($w) : null;
    // Pre-filled WhatsApp message, one detail per line (shop name, product, price, SKU, link).
    $sku = $variant->sku ?? $product->sku;
    $waText = $wa ? implode("\n", array_filter([
        __("Hello! :shop, I'm interested in:",['shop' => settings('business.site_name', config('app.name'))]),
        __('Product').': '.$product->name.($variant ? ' ('.$variant->title.')' : ''),
        __('Price').': '.rtrim(rtrim(number_format($price / 100, 2, '.', ''), '0'), '.'),
        $sku ? 'SKU: '.$sku : null,
        __('Product URL').': '.$product->url(),
    ])) : null;
@endphp
<div id="purchase">
    <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
        <span class="font-sign text-[40px] leading-tight font-extrabold tracking-[-0.02em] text-ink lg:text-[48px]">{{ Money::format($price) }}</span>
        @if ($compareAt > $price)
            <span class="text-[18px] text-muted line-through">{{ Money::format($compareAt) }}</span>
            <span class="rounded-full bg-ink px-2.5 text-[13px] leading-6 font-semibold text-white">{{ __('Save :percent%', ['percent' => $discount]) }}</span>
        @endif
    </div>
    @foreach ($breaks as $from => $each)
        <p class="mt-2 text-[14px] text-ink-2">{{ __('Buy :count or more: :price each', ['count' => $from, 'price' => Money::format($each)]) }}</p>
    @endforeach

    @if ($preorder || $waitlist)
        <div class="mt-4 rounded-xl border border-amber-200 bg-amber-50 px-3 py-2.5 text-[14px] text-amber-900">
            <p class="font-semibold">{{ $waitlist ? __('Coming soon') : __('Pre-order') }}
                @if ($preorder)<span class="font-normal">· {{ $product->advancePercent() >= 100 ? __('pay in full to pre-order') : __('pay :percent% advance to pre-order', ['percent' => $product->advancePercent()]) }}</span>@endif
            </p>
            @if ($product->preorder_note)<p class="mt-0.5">{{ $product->preorder_note }}</p>@endif
        </div>
    @endif

    @foreach ($product->options as $option)
        <fieldset wire:key="option-{{ $option->id }}" class="mt-5">
            <legend class="mb-2.5 text-[15px] text-ink-2">{{ $option->name }}: <span class="font-semibold text-ink">{{ $selected[$option->id] ?? '' }}</span></legend>
            <div class="flex flex-wrap gap-2">
                @foreach ($option->values as $value)
                    @php
                        $isSelected = ($selected[$option->id] ?? null) === $value->value;
                        $swatch = \App\Domain\Catalog\ColourNames::swatch($option->name, $value->value, $value->colour);
                    @endphp
                    <button type="button" wire:click="select({{ $option->id }}, @js($value->value))"
                            @class([
                                'inline-flex h-12 min-w-16 items-center justify-center gap-2 rounded-xl border text-[15px] font-medium transition',
                                'px-5' => ! $swatch, 'pr-4 pl-2.5' => $swatch,
                                'border-brand bg-brand text-on-brand' => $isSelected,
                                'border-stone-300 bg-white text-ink-2 hover:border-ink' => ! $isSelected,
                            ])
                            aria-pressed="{{ $isSelected ? 'true' : 'false' }}">@if ($swatch)<span class="size-5 shrink-0 rounded-full border border-black/15" style="background:{{ $swatch }}" aria-hidden="true"></span>@endif{{ $value->value }}</button>
                @endforeach
            </div>
        </fieldset>
    @endforeach

    @if ($sizeChart)
        <button type="button" x-on:click="$dispatch('open-size-chart')" class="mt-4 inline-flex items-center gap-1.5 text-[15px] font-medium text-ink underline underline-offset-4">
            <svg viewBox="0 0 24 24" class="size-[18px]" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="7" width="20" height="10" rx="2"/><path d="M6 7v4M10 7v3M14 7v4M18 7v3"/></svg>{{ __('Size chart') }}
        </button>
    @endif

    @if ($age = $product->minAge())
        <p class="mt-4 text-[14px] font-medium text-ink">{{ __('Only for people of :age years and older.', ['age' => $age]) }}</p>
    @endif
    @if ($product->isOnline())
        <p class="mt-4 text-[14px] text-ink-2">{{ __('You get it online right after you pay. No address is needed.') }}</p>
    @endif
    @if ($product->isBooking() && ! $waitlist)
        <div class="mt-5 max-w-md"><label for="pq-time" class="hs-label">{{ __('Time') }} *</label><x-booking-select :choices="$times" model="answers.booking" id="pq-time" class="hs-input py-3" /></div>
    @endif
    @if (! $waitlist && $questions->isNotEmpty())
        <div class="mt-5 grid max-w-md gap-3"><x-question-fields :questions="$questions" model="answers" id="pq" /></div>
    @endif

    @if (! $waitlist)
    <div class="mt-6 flex flex-wrap items-center gap-x-5 gap-y-2">
        <span class="text-[15px] text-ink-2">{{ __('Quantity') }}:</span>
        <div class="flex h-12 w-[140px] items-center justify-between rounded-full border border-stone-300 bg-white px-1">
            <button type="button" wire:click="decrement" class="grid size-10 place-items-center rounded-full text-ink hover:bg-wash disabled:opacity-40" aria-label="{{ __('Decrease quantity') }}" @disabled($quantity <= 1)><x-icon name="minus" class="size-4 stroke-2" /></button>
            <span class="text-[17px] font-semibold text-ink" aria-live="polite">{{ $quantity }}</span>
            <button type="button" wire:click="increment" class="grid size-10 place-items-center rounded-full text-ink hover:bg-wash" aria-label="{{ __('Increase quantity') }}"><x-icon name="plus" class="size-4 stroke-2" /></button>
        </div>
        @if ($soldOut)
            <span class="text-[14px] font-semibold text-red-600">{{ __('Out of stock') }}</span>
        @elseif (! $product->isBooking() && $available !== null && $available <= ($variant?->low_stock_threshold ?? $product->low_stock_threshold))
            <span class="text-[14px] font-medium text-red-700">{{ __('Hurry! Only :count left.', ['count' => $available]) }}</span>
        @endif
    </div>

    @endif

    @if ($message)
        <p class="mt-4 rounded-lg bg-accent-50 px-3 py-2 text-sm font-medium text-accent-ink" role="alert">{{ $message }}</p>
    @endif

    @if ($waitlist || $soldOut)
        {{-- Coming soon: join the waitlist. Out of stock: SMS when it is back. --}}
        <div class="mt-6 rounded-2xl bg-wash p-5">
            @if ($alertDone)
                <p class="text-[14px] font-medium text-emerald-700" role="status">{{ $waitlist ? __('You are on the waitlist. We will send you an SMS when you can order.') : __('Done! We will send you an SMS when it is back in stock.') }}</p>
            @else
                <p class="text-[15px] font-semibold text-ink">{{ $waitlist ? __('Join the pre-order waitlist') : __('Tell me when it is back') }}</p>
                <p class="text-[13px] text-muted">{{ __('We will send one SMS to this number.') }}</p>
                <form wire:submit="joinAlert" class="mt-3 grid gap-2 sm:grid-cols-[1fr_1fr_auto]">
                    <label for="al-name" class="sr-only">{{ __('Your name') }}</label>
                    <input id="al-name" type="text" wire:model="alertName" maxlength="120" placeholder="{{ __('Your name') }}" autocomplete="name" class="shop-input">
                    <label for="al-phone" class="sr-only">{{ __('Mobile number') }}</label>
                    <input id="al-phone" type="tel" inputmode="tel" wire:model="alertPhone" placeholder="01XXXXXXXXX" autocomplete="tel" class="shop-input">
                    <button type="submit" class="shop-btn" wire:loading.attr="disabled" wire:target="joinAlert">{{ $waitlist ? __('Join waitlist') : __('Notify me') }}</button>
                </form>
                @error('alertPhone')<p class="hs-error">{{ $message }}</p>@enderror
            @endif
        </div>
    @else
    <div @class(['mt-6 grid gap-3', 'sm:grid-cols-2' => $buttons === 'both'])>
        @if ($buttons === 'buy')
            {{-- Buy now only --}}
        @elseif ($inCart)
            <button type="button" wire:click="removeFromCart" wire:loading.attr="disabled" class="shop-btn-line h-[52px]!">
                <x-icon name="bag" class="size-5" /> {{ __('Remove from cart') }}
            </button>
        @else
            <button type="button" wire:click="addToCart" wire:loading.attr="disabled" class="shop-btn h-[52px]!" @disabled($soldOut)>
                <x-icon name="bag" class="size-5" /> {{ __('Add to cart') }}
            </button>
        @endif
        @if ($buttons !== 'cart')
        <button type="button" wire:click="buyNow" wire:loading.attr="disabled" class="shop-btn-brand h-[52px]!" @disabled($soldOut)>
            {{ $preorder ? __('Pre-order now') : __('Buy now') }}
        </button>
        @endif
    </div>
    @endif
    @if ($wa || $phone)
    <div @class(['mt-3 grid gap-3', 'grid-cols-2' => $wa && $phone])>
        @if ($wa)
            <a href="https://wa.me/{{ $wa }}?text={{ rawurlencode($waText) }}" target="_blank" rel="noopener"
               class="shop-btn-line h-12! px-3! text-[14px]!">
                <svg viewBox="0 0 24 24" class="size-5 shrink-0 text-[#1c9d53]" fill="currentColor" aria-hidden="true"><path d="M12.04 2C6.58 2 2.13 6.45 2.13 11.91c0 1.75.46 3.45 1.32 4.95L2.05 22l5.25-1.38a9.9 9.9 0 0 0 4.74 1.2c5.46 0 9.91-4.45 9.91-9.91S17.5 2 12.04 2m0 18.15c-1.48 0-2.93-.4-4.2-1.15l-.3-.18-3.12.82.83-3.04-.2-.31a8.2 8.2 0 0 1-1.26-4.38c0-4.54 3.7-8.24 8.25-8.24s8.24 3.7 8.24 8.24-3.7 8.24-8.24 8.24m4.52-6.16c-.25-.12-1.47-.72-1.69-.81-.23-.08-.39-.12-.56.12-.17.25-.64.81-.78.97-.14.17-.29.19-.54.06-.25-.12-1.05-.39-1.99-1.23-.74-.66-1.23-1.47-1.38-1.72-.14-.25-.01-.38.11-.51.11-.11.25-.29.37-.43s.17-.25.25-.41c.08-.17.04-.31-.02-.43s-.56-1.34-.76-1.84c-.2-.48-.41-.42-.56-.43h-.48c-.17 0-.43.06-.66.31s-.86.85-.86 2.07.89 2.4 1.01 2.56c.12.17 1.75 2.67 4.23 3.74.59.26 1.05.41 1.41.52.59.19 1.13.16 1.56.1.48-.07 1.47-.6 1.67-1.18.21-.58.21-1.07.14-1.18-.06-.11-.22-.17-.47-.29"/></svg>
                {{ __('Order On WhatsApp') }}
            </a>
        @endif
        @if ($phone)
            <a href="tel:{{ $phone }}" class="shop-btn-line h-12! px-3! text-[14px]!">
                <x-icon name="phone" class="size-5" /> {{ __('Call For Order') }}
            </a>
        @endif
    </div>
    @endif

    <div class="mt-4 flex flex-wrap items-center gap-3">
        @if ($product->unit_label)
            <span class="rounded-lg border border-stone-300 px-3 py-2 text-[14px] text-ink-2">{{ __('Pack') }}: <strong class="font-semibold">{{ $product->unit_label }}</strong></span>
        @endif
        <x-wishlist-button :product="$product" class="h-11 rounded-full! border-transparent! bg-transparent! px-0! text-[15px] hover:underline">{{ __('Wishlist') }}</x-wishlist-button>
    </div>
</div>
