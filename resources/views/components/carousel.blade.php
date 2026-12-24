{{-- Horizontal carousel: children scroll with snap points; dots (and optional arrows) page through them. --}}
@props(['arrows' => false, 'arrowStyle' => 'round', 'dots' => true, 'dotsInside' => false, 'autoplay' => 0, 'step' => 'page', 'pauseOnHover' => true, 'gap' => 'gap-3 sm:gap-4 lg:gap-5', 'label' => null])
<div x-data="hsCarousel({{ (int) $autoplay }}, @js($step))" x-on:pointerdown="stop()" {{ $attributes->merge(['class' => 'relative']) }} @if ($label) role="region" aria-roledescription="carousel" aria-label="{{ $label }}" @endif>
    <div x-ref="track" x-on:scroll.debounce.80ms="update()" class="flex snap-x snap-mandatory overflow-x-auto scroll-smooth [scrollbar-width:none] [&::-webkit-scrollbar]:hidden {{ $gap }}">
        {{ $slot }}
    </div>
    @if ($arrows)
        @php $spot = $arrowStyle === 'square' ? ['left-4', 'right-4'] : ['-left-5', '-right-5']; @endphp
        <button type="button" x-show="pages > 1" x-cloak x-on:click="stop(); prev()" class="absolute top-1/2 {{ $spot[0] }} z-10 hidden size-11 -translate-y-1/2 place-items-center rounded-full border border-stone-200 bg-white text-stone-900 transition hover:bg-stone-50 lg:grid" aria-label="{{ __('Previous') }}"><x-icon name="chevron-left" class="size-4 stroke-2" /></button>
        <button type="button" x-show="pages > 1" x-cloak x-on:click="stop(); next()" class="absolute top-1/2 {{ $spot[1] }} z-10 hidden size-11 -translate-y-1/2 place-items-center rounded-full border border-stone-200 bg-white text-stone-900 transition hover:bg-stone-50 lg:grid" aria-label="{{ __('Next') }}"><x-icon name="chevron-right" class="size-4 stroke-2" /></button>
    @endif
    @if ($dotsInside)
        <div x-show="pages > 1" x-cloak class="absolute inset-x-0 bottom-4 flex justify-center gap-2">
            <template x-for="i in pages" :key="i">
                <button type="button" x-on:click="stop(); go(i - 1)" class="h-2 rounded-full bg-white transition-all" :class="page === i - 1 ? 'w-6' : 'w-2 opacity-60'" :aria-label="'{{ __('Page') }} ' + i"></button>
            </template>
        </div>
    @endif
    @if ($dots)
        <div x-show="pages > 1" x-cloak class="mt-6 flex justify-center gap-2">
            <template x-for="i in pages" :key="i">
                <button type="button" x-on:click="stop(); go(i - 1)" class="h-2 rounded-full transition-all" :class="page === i - 1 ? 'w-6 bg-stone-800' : 'w-2 bg-stone-300'" :aria-label="'{{ __('Page') }} ' + i"></button>
            </template>
        </div>
    @endif
</div>
