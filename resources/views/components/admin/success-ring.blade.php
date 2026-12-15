@props(['percent' => null, 'size' => 44, 'title' => null, 'stroke' => 3.2])
{{-- Delivery success ring: green 70%+, amber 50–69%, red under 50%, grey when unknown. Tokens only, so it reads in light and dark.
     The number always fits inside the ring: three digits (100%) use a smaller size. --}}
@php
    $r = 15.9155; // circumference 100, so the dash length is the percent
    $color = $percent === null ? 'var(--line)' : ($percent >= 70 ? 'var(--good)' : ($percent >= 50 ? 'var(--accent)' : 'var(--bad)'));
    $font = $size >= 96 ? 24 : ($size >= 64 ? 16 : ($size >= 52 ? 14 : ($size >= 40 ? 12 : 10.5)));
    if ($percent !== null && $percent >= 100) {
        $font = round($font * 0.82, 1); // "100%" is one digit wider: a smaller size keeps it inside the ring
    }
@endphp
<div {{ $attributes->merge(['class' => 'relative inline-grid shrink-0 place-items-center']) }} style="width: {{ $size }}px; height: {{ $size }}px" role="img"
     aria-label="{{ $percent === null ? 'Success rate unknown' : 'Success rate '.$percent.'%' }}" @if ($title) title="{{ $title }}" @endif>
    <svg viewBox="0 0 36 36" class="absolute inset-0 size-full -rotate-90" aria-hidden="true">
        <circle cx="18" cy="18" r="{{ $r }}" fill="none" stroke="var(--surface-2)" stroke-width="{{ $stroke }}" />
        @if ($percent !== null)
            <circle cx="18" cy="18" r="{{ $r }}" fill="none" stroke="{{ $color }}" stroke-width="{{ $stroke }}" stroke-linecap="round" stroke-dasharray="{{ max(0, min(100, $percent)) }} 100" />
        @endif
    </svg>
    <span class="relative font-semibold tabular-nums" style="color:var(--ink);font-size:{{ $font }}px;line-height:1;letter-spacing:-.02em;white-space:nowrap">{{ $percent === null ? "—" : $percent."%" }}</span>
</div>
