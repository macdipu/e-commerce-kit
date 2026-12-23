@php use App\Domain\Support\Money; @endphp
<div x-data="{ open: false }" x-on:open-cart.window="open = true; $wire.set('opened', true)" x-on:keydown.escape.window="open = false">
    <div x-cloak x-show="open" x-transition.opacity class="fixed inset-0 z-[60] bg-black/40" x-on:click="open = false"></div>
    <aside x-cloak x-show="open" x-transition:enter="transition duration-200" x-transition:enter-start="translate-x-full" x-transition:leave="transition duration-200" x-transition:leave-end="translate-x-full"
           class="fixed inset-y-0 right-0 z-[61] flex w-full max-w-[400px] flex-col bg-white shadow-2xl" role="dialog" aria-modal="true" aria-label="{{ __('Shopping cart') }}">
        <div class="flex items-center justify-between border-b border-stone-100 px-6 py-3.5">
            <p class="text-[14px] font-semibold tracking-wide text-[#232930] uppercase">{{ __('Shopping cart') }}</p>
            <button type="button" x-on:click="open = false" class="inline-flex items-center gap-1.5 text-[14px] text-[#232930] hover:text-accent">{{ __('Close') }} <x-icon name="arrow-right" class="size-4" /></button>
        </div>

        <div class="flex-1 space-y-3 overflow-y-auto px-5 py-5">
            @if (! $opened)
                <p class="py-16 text-center text-[14px] text-[#888]">{{ __('Loading…') }}</p>
            @else
            @forelse ($lines as $line)
                <div class="relative flex items-center gap-3 rounded-md bg-white p-2 pr-9 shadow-[0_1px_6px_rgba(0,0,0,.08)]" wire:key="dl-{{ $line->itemId }}">
                    <span class="size-14 shrink-0 overflow-hidden rounded border border-stone-200">
                        @if ($line->photo())<img src="{{ $line->photo()->url('thumb') }}" alt="" width="56" height="56" class="size-full object-cover">@endif
                    </span>
                    <div class="min-w-0 flex-1">
                        <p class="line-clamp-1 text-[14px] text-[#232930]">{{ $line->name() }}@if ($line->variantTitle()) <span class="text-[#888]">({{ $line->variantTitle() }})</span>@endif</p>
                        <x-answers :list="$line->answers" class="text-[13px] text-[#646464]" />
                        <div class="mt-1.5 flex flex-wrap items-center gap-2 text-[12px] text-[#444]">
                            <span class="inline-flex items-center overflow-hidden rounded-full bg-stone-100">
                                <button type="button" wire:click="decrement({{ $line->itemId }})" class="grid size-6 place-items-center hover:text-accent" aria-label="{{ __('Decrease quantity') }}">-</button>
                                <span class="w-5 text-center font-semibold">{{ $line->quantity }}</span>
                                <button type="button" wire:click="increment({{ $line->itemId }})" class="grid size-6 place-items-center hover:text-accent" aria-label="{{ __('Increase quantity') }}">+</button>
                            </span>
                            <span>× {{ Money::format($line->unitPrice) }} = <strong class="font-semibold">{{ Money::format($line->total()) }}</strong></span>
                        </div>
                        @unless ($line->purchasable)<p class="mt-1 text-[11px] text-red-600">{{ __('No longer available') }}</p>@endunless
                    </div>
                    <button type="button" wire:click="remove({{ $line->itemId }})" class="absolute top-1/2 right-2 grid size-7 -translate-y-1/2 place-items-center text-[#232930] hover:text-red-600" aria-label="{{ __('Remove') }}"><x-icon name="x" class="size-5" /></button>
                </div>
            @empty
                <div class="py-16 text-center">
                    <x-icon name="bag" class="mx-auto size-12 text-stone-300" />
                    <p class="mt-3 text-[14px] text-[#646464]">{{ __('Your cart is empty.') }}</p>
                    <a href="{{ route('shop') }}" class="mt-4 inline-flex h-10 items-center rounded-md bg-accent px-5 text-sm font-semibold text-white">{{ __('Start shopping') }}</a>
                </div>
            @endforelse
            @endif
        </div>

        @if ($suggestions->isNotEmpty())
            <div class="border-t border-stone-100 bg-[#f9f9f9] px-5 pt-4 pb-3">
                <div class="mb-3 flex items-center justify-between">
                    <p class="relative pb-1.5 text-[17px] font-semibold text-[#232930] after:absolute after:bottom-0 after:left-0 after:h-[2px] after:w-10 after:bg-accent">{{ __('You May Also Like') }}</p>
                </div>
                <x-carousel :dots="false" gap="gap-3" :label="__('You May Also Like')">
                    @foreach ($suggestions as $s)
                        <div class="flex w-[85%] shrink-0 snap-start items-center gap-3 rounded-md border border-stone-200 bg-white p-3" wire:key="sg-{{ $s->id }}">
                            <span class="size-14 shrink-0 overflow-hidden rounded">@if ($s->primaryImage)<img src="{{ $s->primaryImage->url('thumb') }}" alt="" width="56" height="56" loading="lazy" class="size-full object-cover">@endif</span>
                            <div class="min-w-0">
                                <p class="line-clamp-1 text-[13px] font-semibold text-[#232930]">{{ $s->name }}</p>
                                <p class="text-[12px] text-[#888]">{{ Money::format(\App\Domain\Wholesale\Wholesale::shown($s)) }}</p>
                                <button type="button" x-on:click="hsQuickAdd({{ $s->id }})" class="mt-1 inline-flex h-5 items-center gap-1 rounded-full bg-accent px-2.5 text-[11px] font-semibold text-white">+ {{ __('Add') }}</button>
                            </div>
                        </div>
                    @endforeach
                </x-carousel>
            </div>
        @endif

        <div class="space-y-2.5 border-t border-stone-100 px-6 py-4">
            <p class="flex items-center justify-between text-[14px] text-[#232930]"><span>{{ __('Total') }}:</span> <strong class="text-[18px] font-semibold">{{ Money::format($subtotal) }}</strong></p>
            <a href="{{ route('checkout') }}" @class(['flex h-11 items-center justify-center rounded-md bg-accent text-[14px] font-semibold text-white uppercase hover:bg-accent-700', 'pointer-events-none opacity-50' => $lines->isEmpty()])>{{ __('Checkout') }}</a>
            @if ($wa && $waText)
                <a href="https://wa.me/{{ $wa }}?text={{ rawurlencode($waText) }}" target="_blank" rel="noopener" class="flex h-11 items-center justify-center gap-2 rounded-md bg-[#20a564] text-[14px] font-semibold text-white hover:brightness-95">{{ __('Order On WhatsApp') }}</a>
            @endif
        </div>
    </aside>
</div>
