@php use App\Domain\Support\Money; @endphp
<div class="mx-auto max-w-5xl px-4 py-6 sm:px-6 sm:py-10">
    <h1 class="mb-6 text-2xl font-bold text-stone-900">{{ __('Your cart') }}</h1>
    @if (session('cart_note'))<p class="mb-5 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900" role="status">{{ session('cart_note') }}</p>@endif

    @if ($lines->isEmpty())
        <div class="rounded-2xl border border-dashed border-stone-300 py-16 text-center">
            <x-icon name="cart" class="mx-auto size-10 text-stone-300" />
            <p class="mt-3 text-stone-600">{{ __('Your cart is empty.') }}</p>
            <a href="{{ route('shop') }}" class="hs-btn-primary mt-6">{{ __('Start shopping') }}</a>
        </div>
    @else
        <div class="grid gap-8 lg:grid-cols-3">
            <ul class="divide-y divide-stone-100 rounded-2xl border border-stone-200 lg:col-span-2">
                @foreach ($lines as $line)
                    <li wire:key="line-{{ $line->itemId }}" class="flex gap-4 p-4">
                        <a href="{{ $line->product->url() }}" class="shrink-0">
                            @if ($line->photo())
                                <img src="{{ $line->photo()->url('thumb') }}" alt="" width="80" height="80" class="size-20 rounded-xl border border-stone-100 object-cover">
                            @else
                                <span class="block size-20 rounded-xl bg-stone-100"></span>
                            @endif
                        </a>
                        <div class="min-w-0 flex-1">
                            <a href="{{ $line->product->url() }}" class="line-clamp-2 font-semibold text-stone-900 hover:text-brand">{{ $line->name() }}</a>
                            @if ($line->variantTitle())<p class="text-sm text-stone-500">{{ $line->variantTitle() }}</p>@endif
                            <x-answers :list="$line->answers" class="text-sm text-stone-500" />
                            <p class="mt-1 text-sm font-semibold text-brand-700">{{ Money::format($line->unitPrice) }}</p>

                            @if (! $line->purchasable)
                                <p class="mt-1 text-sm font-medium text-red-600">{{ __('No longer available — please remove it.') }}</p>
                            @elseif (! $line->hasEnoughStock())
                                <p class="mt-1 text-sm font-medium text-red-600">{{ $line->available > 0 ? __('Only :count left in stock.', ['count' => $line->available]) : __('Sorry, this is out of stock.') }}</p>
                            @endif

                            <div class="mt-3 flex items-center justify-between gap-3">
                                <div class="flex items-center rounded-lg border border-stone-300">
                                    <button type="button" wire:click="decrement({{ $line->itemId }})" class="grid size-9 place-items-center disabled:opacity-40" @disabled($line->quantity <= 1) aria-label="{{ __('Decrease quantity') }}"><x-icon name="minus" class="size-4" /></button>
                                    <span class="w-8 text-center text-sm font-semibold">{{ $line->quantity }}</span>
                                    <button type="button" wire:click="increment({{ $line->itemId }})" class="grid size-9 place-items-center" aria-label="{{ __('Increase quantity') }}"><x-icon name="plus" class="size-4" /></button>
                                </div>
                                <button type="button" wire:click="remove({{ $line->itemId }})" class="text-sm font-medium text-stone-500 hover:text-red-600">{{ __('Remove') }}</button>
                            </div>
                        </div>
                        <p class="hidden shrink-0 font-semibold text-stone-900 sm:block">{{ Money::format($line->total()) }}</p>
                    </li>
                @endforeach
            </ul>

            <aside class="h-fit rounded-2xl border border-stone-200 bg-stone-50 p-5 lg:sticky lg:top-36">
                <dl class="space-y-2 text-sm">
                    <div class="flex justify-between"><dt class="text-stone-600">{{ __('Subtotal') }}</dt><dd class="font-semibold">{{ Money::format($subtotal) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-stone-600">{{ __('Delivery') }}</dt><dd class="text-stone-500">{{ __('Calculated at checkout') }}</dd></div>
                </dl>
                @if ($blocked)
                    <p class="mt-4 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{{ __('Please fix the items marked in red before checking out.') }}</p>
                @endif
                <a href="{{ route('checkout') }}" @class(['hs-btn-primary mt-5 w-full py-3.5 text-base', 'pointer-events-none opacity-50' => $blocked]) @if ($blocked) aria-disabled="true" @endif>{{ __('Proceed to checkout') }}</a>
                <a href="{{ route('shop') }}" class="mt-3 block text-center text-sm font-medium text-stone-600 hover:text-brand">{{ __('Continue shopping') }}</a>
            </aside>
        </div>
    @endif
</div>
