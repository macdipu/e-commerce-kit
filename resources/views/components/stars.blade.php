{{-- Star rating display. rating: 0–5 (decimals round to the nearest half visually by width). --}}
@props(['rating' => 0, 'size' => 'size-4'])
@php $pct = max(0, min(100, ($rating / 5) * 100)); @endphp
<span {{ $attributes->merge(['class' => 'relative inline-flex shrink-0']) }} role="img" aria-label="{{ __(':n out of 5 stars', ['n' => number_format((float) $rating, 1)]) }}">
    <span class="flex text-stone-300">@for ($i = 0; $i < 5; $i++)<svg viewBox="0 0 20 20" class="{{ $size }}" fill="currentColor" aria-hidden="true"><path d="M10 1.5l2.6 5.3 5.9.9-4.3 4.1 1 5.8L10 14.9l-5.2 2.7 1-5.8L1.5 7.7l5.9-.9z"/></svg>@endfor</span>
    <span class="absolute inset-y-0 left-0 flex overflow-hidden text-amber-400" style="width: {{ $pct }}%">@for ($i = 0; $i < 5; $i++)<svg viewBox="0 0 20 20" class="{{ $size }} shrink-0" fill="currentColor" aria-hidden="true"><path d="M10 1.5l2.6 5.3 5.9.9-4.3 4.1 1 5.8L10 14.9l-5.2 2.7 1-5.8L1.5 7.7l5.9-.9z"/></svg>@endfor</span>
</span>
