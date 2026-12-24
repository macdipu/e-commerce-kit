@php use App\Domain\Support\Money; @endphp
<div>
@foreach ($bundles as $bundle)
    {{-- Display only: the cart works out the bundle price again on the server. --}}
    <section wire:key="bundle-{{ $bundle['promotion']->id }}" aria-label="{{ $bundle['promotion']->name }}"
             class="mt-14 rounded-3xl bg-wash p-5 md:p-8">
        <h2 class="shop-h3 lg:text-[22px]!">{{ __('Bought together') }}: {{ $bundle['promotion']->name }}</h2>
        <div class="mt-3 grid grid-cols-2 gap-2 md:flex md:items-center md:gap-4">
            @foreach ($bundle['items'] as $i => $item)
                @if ($i > 0)<span class="hidden w-[11px] text-center text-[20px] leading-8 text-muted md:block" aria-hidden="true">+</span>@endif
                <div class="relative block min-w-0 rounded-2xl bg-white p-3 md:flex-1">
                    <span class="block text-center md:flex md:gap-2 md:text-left">
                        <span class="mx-auto block size-12 overflow-hidden rounded-xl bg-wash md:mx-0 md:size-[70px] md:shrink-0">
                            @if ($item['product']->primaryImage)
                                <img src="{{ $item['product']->primaryImage->url('thumb') }}" alt="" width="70" height="70" loading="lazy" decoding="async" class="size-full object-cover">
                            @endif
                        </span>
                        <span class="block min-w-0 md:flex md:flex-1 md:flex-col md:justify-between md:py-1.5">
                            <a href="{{ $item['product']->url() }}" class="mb-1.5 line-clamp-2 block text-[14px] leading-snug font-medium text-ink hover:underline md:mb-0">
                                {{ $item['product']->name }}@if ($item['variant']) — {{ $item['variant']->title }}@endif
                            </a>
                            <span class="block text-[15px] font-semibold text-ink">
                                @if ($item['quantity'] > 1){{ $item['quantity'] }} × @endif{{ Money::format($item['price']) }}
                            </span>
                        </span>
                    </span>
                </div>
            @endforeach
            <span class="hidden w-[11px] text-center text-[20px] leading-8 text-muted md:block" aria-hidden="true">=</span>
            <div class="col-span-2 pt-2 text-center md:w-[190px] md:shrink-0 md:pt-0">
                <p class="text-[22px] font-semibold text-ink">{{ Money::format($bundle['price']) }}</p>
                <p class="text-[14px] text-ink-2"><span class="line-through opacity-80">{{ Money::format($bundle['normal']) }}</span> · {{ __('Save') }} {{ Money::format($bundle['normal'] - $bundle['price']) }}</p>
                <button type="button" wire:click="add({{ $bundle['promotion']->id }})" wire:loading.attr="disabled" wire:target="add"
                        class="shop-btn mt-3 h-11! w-full px-3! text-[14px]!">
                    <span wire:loading.remove wire:target="add">{{ __('Add bundle to cart') }}</span>
                    <span wire:loading wire:target="add">{{ __('Adding to cart...') }}</span>
                </button>
            </div>
        </div>
    </section>
@endforeach
</div>
