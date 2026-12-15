@php
    $colours = ['brand' => 'bg-brand text-white', 'dark' => 'bg-stone-900 text-white', 'yellow' => 'bg-amber-300 text-stone-900'];
    $own = ($hasBg ?? false) ? '' : ($colours[$section->get('style')] ?? 'bg-accent text-white');
    $text = (string) $section->get('text');
@endphp
@if ($text !== '')
    <section class="{{ $own }} overflow-hidden py-2.5 text-sm font-semibold sm:text-base">
        @if ($section->get('scroll'))
            <div class="lp-marquee" aria-label="{{ $text }}"><div class="lp-marquee-track" aria-hidden="true">@for ($i = 0; $i < 4; $i++)<span class="px-8">{{ $text }}</span>@endfor</div></div>
        @else
            <p class="mx-auto max-w-5xl px-4 text-center">{{ $text }}</p>
        @endif
    </section>
@endif
