{{-- Horizontal carousel: children scroll with snap points; dots (and optional arrows) page through them. --}}
@props(['arrows' => false, 'arrowStyle' => 'round', 'dots' => true, 'dotsInside' => false, 'autoplay' => 0, 'step' => 'page', 'pauseOnHover' => true, 'gap' => 'gap-3 sm:gap-4 lg:gap-5', 'label' => null])
<div x-data="hsCarousel({{ (int) $autoplay }}, @js($step))" x-on:pointerdown="stop()" {{ $attributes->merge(['class' => 'relative']) }} @if ($label) role="region" aria-roledescription="carousel" aria-label="{{ $label }}" @endif>
    <div x-ref="track" x-on:scroll.debounce.80ms="update()" class="flex snap-x snap-mandatory overflow-x-auto scroll-smooth [scrollbar-width:none] [&::-webkit-scrollbar]:hidden {{ $gap }}">
        {{ $slot }}
    </div>
    @if ($arrows && $arrowStyle === 'square')
        <button type="button" x-show="pages > 1" x-cloak x-on:click="stop(); prev()" class="absolute top-1/2 left-0 z-10 hidden h-8 w-8 -translate-y-1/2 place-items-center rounded-r-[4px] bg-white text-accent shadow transition hover:bg-accent hover:text-white lg:grid lg:h-10 lg:w-10" aria-label="{{ __('Previous') }}"><x-icon name="arrow-right" class="size-4 rotate-180 stroke-2" /></button>
        <button type="button" x-show="pages > 1" x-cloak x-on:click="stop(); next()" class="absolute top-1/2 right-0 z-10 hidden h-8 w-8 -translate-y-1/2 place-items-center rounded-l-[4px] bg-white text-accent shadow transition hover:bg-accent hover:text-white lg:grid lg:h-10 lg:w-10" aria-label="{{ __('Next') }}"><x-icon name="arrow-right" class="size-4 stroke-2" /></button>
    @elseif ($arrows)
        <button type="button" x-show="pages > 1" x-cloak x-on:click="stop(); prev()" class="absolute top-[38%] -left-3 lg:-left-4 z-10 grid size-8 -translate-y-1/2 place-items-center rounded-full bg-accent/50 text-white transition hover:bg-accent lg:top-1/2" aria-label="{{ __('Previous') }}"><x-icon name="chevron-left" class="size-4 stroke-2" /></button>
        <button type="button" x-show="pages > 1" x-cloak x-on:click="stop(); next()" class="absolute top-[38%] -right-3 lg:-right-4 z-10 grid size-8 -translate-y-1/2 place-items-center rounded-full bg-accent text-white transition hover:bg-accent-700 lg:top-1/2" aria-label="{{ __('Next') }}"><x-icon name="chevron-right" class="size-4 stroke-2" /></button>
    @endif
    @if ($dotsInside)
        <div x-show="pages > 1" x-cloak class="absolute bottom-5 left-[29px] flex gap-2.5 lg:bottom-7 lg:left-8 lg:gap-2">
            <template x-for="i in pages" :key="i">
                <button type="button" x-on:click="stop(); go(i - 1)" class="size-2 rounded-full transition" :class="page === i - 1 ? 'bg-accent' : 'bg-white'" :aria-label="'{{ __('Page') }} ' + i"></button>
            </template>
        </div>
    @endif
    @if ($dots)
        <div x-show="pages > 1" x-cloak class="mt-[35px] flex justify-center gap-2.5 lg:mt-6">
            <template x-for="i in pages" :key="i">
                <button type="button" x-on:click="stop(); go(i - 1)" class="size-2 rounded-full border border-accent transition" :class="page === i - 1 ? 'bg-accent' : 'bg-transparent'" :aria-label="'{{ __('Page') }} ' + i"></button>
            </template>
        </div>
    @endif
</div>
