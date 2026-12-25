@php use App\Domain\Support\Money; @endphp
<div class="mx-auto max-w-[1120px] px-4 py-6 lg:px-8 lg:py-12">
    <h1 class="mb-6 font-sign font-extrabold tracking-[-0.025em] text-ink text-[44px] leading-none md:pb-8 md:text-[64px]">{{ __('Your cart') }}</h1>
    @if (session('cart_note'))<p class="mb-5 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900" role="status">{{ session('cart_note') }}</p>@endif

    @if ($lines->isEmpty())
        <div class="rounded-3xl bg-wash py-20 text-center">
            <x-icon name="cart" class="mx-auto size-10 text-stone-300" />
            <p class="mt-3 text-ink-2">{{ __('Your cart is empty.') }}</p>
            <a href="{{ route('shop') }}" class="hs-btn-primary mt-6">{{ __('Start shopping') }}</a>
        </div>
    @else
        <div class="grid gap-10 lg:grid-cols-3">
            <ul class="divide-y divide-line border-y border-line lg:col-span-2">
                @foreach ($lines as $line)
                    <li wire:key="line-{{ $line->itemId }}" class="flex gap-4 py-5 lg:gap-6">
                        <a href="{{ $line->product->url() }}" class="shrink-0">
                            @if ($line->photo())
                                <img src="{{ $line->photo()->url('thumb') }}" alt="" width="80" height="80" class="size-24 rounded-2xl bg-wash object-cover lg:size-28">
                            @else
                                <span class="block size-24 rounded-2xl bg-wash lg:size-28"></span>
                            @endif
                        </a>
                        <div class="min-w-0 flex-1">
                            <a href="{{ $line->product->url() }}" class="line-clamp-2 text-[16px] font-medium text-ink hover:underline">{{ $line->name() }}</a>
                            @if ($line->variantTitle())<p class="text-sm text-muted">{{ $line->variantTitle() }}</p>@endif
                            <x-answers :list="$line->answers" class="text-sm text-muted" />
                            <p class="mt-1 text-[15px] text-ink-2">{{ Money::format($line->unitPrice) }}</p>

                            @if (! $line->purchasable)
                                <p class="mt-1 text-sm font-medium text-red-600">{{ __('No longer available — please remove it.') }}</p>
                            @elseif (! $line->hasEnoughStock())
                                <p class="mt-1 text-sm font-medium text-red-600">{{ $line->available > 0 ? __('Only :count left in stock.', ['count' => $line->available]) : __('Sorry, this is out of stock.') }}</p>
                            @endif

                            <div class="mt-3 flex items-center justify-between gap-3">
                                <div class="flex items-center rounded-full border border-stone-300">
                                    <button type="button" wire:click="decrement({{ $line->itemId }})" class="grid size-11 place-items-center disabled:opacity-40" @disabled($line->quantity <= 1) aria-label="{{ __('Decrease quantity') }}"><x-icon name="minus" class="size-4" /></button>
                                    <span class="w-8 text-center text-sm font-semibold">{{ $line->quantity }}</span>
                                    <button type="button" wire:click="increment({{ $line->itemId }})" class="grid size-11 place-items-center" aria-label="{{ __('Increase quantity') }}"><x-icon name="plus" class="size-4" /></button>
                                </div>
                                <button type="button" wire:click="remove({{ $line->itemId }})" class="px-2 py-2 text-[15px] text-ink-2 underline underline-offset-4 hover:text-red-700">{{ __('Remove') }}</button>
                            </div>
                        </div>
                        <p class="shrink-0 text-[16px] font-semibold text-ink">{{ Money::format($line->total()) }}</p>
                    </li>
                @endforeach
            </ul>

            <aside class="shop-receipt h-fit lg:sticky lg:top-44">
                <dl class="space-y-2.5 text-[15px]">
                    <div class="flex justify-between"><dt class="text-ink-2">{{ __('Subtotal') }}</dt><dd class="font-semibold">{{ Money::format($subtotal) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-ink-2">{{ __('Delivery') }}</dt><dd class="text-muted">{{ __('Calculated at checkout') }}</dd></div>
                </dl>
                @if ($blocked)
                    <p class="mt-4 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{{ __('Please fix the items marked in red before checking out.') }}</p>
                @endif
                <a href="{{ route('checkout') }}" @class(['hs-btn-primary mt-5 w-full py-3.5 text-base', 'pointer-events-none opacity-50' => $blocked]) @if ($blocked) aria-disabled="true" @endif>{{ __('Proceed to checkout') }}</a>
                <a href="{{ route('shop') }}" class="mt-3 block text-center text-sm font-medium text-ink-2 hover:text-ink">{{ __('Continue shopping') }}</a>
            </aside>
        </div>
    @endif
</div>
