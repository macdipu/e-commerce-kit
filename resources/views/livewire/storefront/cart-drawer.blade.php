@php use App\Domain\Support\Money; @endphp
<div x-data="{ open: false }" x-on:open-cart.window="open = true; $wire.set('opened', true)" x-on:keydown.escape.window="open = false">
    <div x-cloak x-show="open" x-transition.opacity class="fixed inset-0 z-[60] bg-ink/40" x-on:click="open = false"></div>
    <aside x-cloak x-show="open" x-transition:enter="transition duration-200" x-transition:enter-start="translate-x-full" x-transition:leave="transition duration-200" x-transition:leave-end="translate-x-full"
           class="fixed inset-y-0 right-0 z-[61] flex w-full max-w-[440px] flex-col bg-white" role="dialog" aria-modal="true" aria-label="{{ __('Shopping cart') }}">
        <div class="flex h-[60px] shrink-0 items-center justify-between border-b border-line pr-3 pl-5 lg:h-[72px]">
            <p class="shop-h3 text-[19px]!">{{ __('Shopping cart') }}</p>
            <button type="button" x-on:click="open = false" class="shop-icon" aria-label="{{ __('Close') }}"><x-icon name="x" class="size-6" /></button>
        </div>

        <div class="flex-1 divide-y divide-line overflow-y-auto px-5">
            @if (! $opened)
                <p class="py-16 text-center text-[14px] text-muted">{{ __('Loading…') }}</p>
            @else
            @forelse ($lines as $line)
                <div class="relative flex gap-4 py-4 pr-10" wire:key="dl-{{ $line->itemId }}">
                    <span class="size-20 shrink-0 overflow-hidden rounded-xl bg-wash">
                        @if ($line->photo())<img src="{{ $line->photo()->url('thumb') }}" alt="" width="56" height="56" class="size-full object-cover">@endif
                    </span>
                    <div class="min-w-0 flex-1">
                        <p class="line-clamp-2 text-[15px] leading-snug font-medium text-ink">{{ $line->name() }}@if ($line->variantTitle()) <span class="text-muted">({{ $line->variantTitle() }})</span>@endif</p>
                        <x-answers :list="$line->answers" class="text-[13px] text-muted" />
                        <div class="mt-2 flex flex-wrap items-center gap-3 text-[14px] text-ink-2">
                            <span class="inline-flex items-center rounded-full border border-stone-300">
                                <button type="button" wire:click="decrement({{ $line->itemId }})" class="grid size-10 place-items-center rounded-full text-[18px] text-ink hover:bg-wash" aria-label="{{ __('Decrease quantity') }}">-</button>
                                <span class="w-6 text-center font-semibold text-ink">{{ $line->quantity }}</span>
                                <button type="button" wire:click="increment({{ $line->itemId }})" class="grid size-10 place-items-center rounded-full text-[18px] text-ink hover:bg-wash" aria-label="{{ __('Increase quantity') }}">+</button>
                            </span>
                            <span><strong class="text-[15px] font-semibold text-ink">{{ Money::format($line->total()) }}</strong>@if ($line->quantity > 1) <span class="text-[13px] text-muted">({{ $line->quantity }} × {{ Money::format($line->unitPrice) }})</span>@endif</span>
                        </div>
                        @unless ($line->purchasable)<p class="mt-1 text-[11px] text-red-600">{{ __('No longer available') }}</p>@endunless
                    </div>
                    <button type="button" wire:click="remove({{ $line->itemId }})" class="absolute top-3 -right-2 grid size-10 place-items-center rounded-full text-muted hover:bg-wash hover:text-ink" aria-label="{{ __('Remove') }}"><x-icon name="x" class="size-5" /></button>
                </div>
            @empty
                <div class="py-16 text-center">
                    <x-icon name="bag" class="mx-auto size-12 text-stone-300" />
                    <p class="mt-3 text-[14px] text-muted">{{ __('Your cart is empty.') }}</p>
                    <a href="{{ route('shop') }}" class="shop-btn mt-5">{{ __('Start shopping') }}</a>
                </div>
            @endforelse
            @endif
        </div>

        @if ($suggestions->isNotEmpty())
            <div class="border-t border-line bg-wash px-5 py-4">
                <div class="mb-3 flex items-center justify-between">
                    <p class="text-[15px] font-semibold text-ink">{{ __('You May Also Like') }}</p>
                </div>
                <x-carousel :dots="false" gap="gap-3" :label="__('You May Also Like')">
                    @foreach ($suggestions as $s)
                        <div class="flex w-[85%] shrink-0 snap-start items-center gap-3 rounded-2xl bg-white p-3" wire:key="sg-{{ $s->id }}">
                            <span class="size-14 shrink-0 overflow-hidden rounded">@if ($s->primaryImage)<img src="{{ $s->primaryImage->url('thumb') }}" alt="" width="56" height="56" loading="lazy" class="size-full object-cover">@endif</span>
                            <div class="min-w-0">
                                <p class="line-clamp-1 text-[13px] font-semibold text-ink">{{ $s->name }}</p>
                                <p class="text-[12px] text-muted">{{ Money::format(\App\Domain\Wholesale\Wholesale::shown($s)) }}</p>
                                <button type="button" x-on:click="hsQuickAdd({{ $s->id }})" class="mt-1 text-[14px] font-semibold text-ink underline underline-offset-4">+ {{ __('Add') }}</button>
                            </div>
                        </div>
                    @endforeach
                </x-carousel>
            </div>
        @endif

        <div class="space-y-2.5 border-t border-line px-5 pt-4 pb-[calc(1rem+env(safe-area-inset-bottom))]">
            <p class="flex items-center justify-between text-[14px] text-ink"><span class="text-[16px]">{{ __('Total') }}</span> <strong class="text-[22px] font-semibold">{{ Money::format($subtotal) }}</strong></p>
            <a href="{{ route('checkout') }}" @class(['shop-btn h-[52px]! w-full', 'pointer-events-none opacity-50' => $lines->isEmpty()])>{{ __('Checkout') }}</a>
            @if ($wa && $waText)
                <a href="https://wa.me/{{ $wa }}?text={{ rawurlencode($waText) }}" target="_blank" rel="noopener" class="shop-btn-line w-full">{{ __('Order On WhatsApp') }}</a>
            @endif
        </div>
    </aside>
</div>
