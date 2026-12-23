{{-- Where the order came from: a small round logo (+ label). Needs $src (OrderSource::of); optional $srcSize, $srcLabel (false, true or 'kind'). --}}
@php
    $srcSize ??= 20;
    $srcLabel ??= false;
    $g = (int) round($srcSize * 0.62);
    [$bg, $extra] = match ($src['key']) {
        'facebook' => ['#1877F2', ''],
        'instagram' => ['linear-gradient(45deg,#F58529,#DD2A7B 55%,#8134AF)', 'border-radius:30%;'],
        'google' => ['#fff', 'box-shadow:inset 0 0 0 1px var(--line);'],
        'youtube' => ['#FF0000', 'border-radius:30%;'],
        'tiktok' => ['#111', ''],
        'whatsapp' => ['#25D366', ''],
        'staff', 'counter' => ['var(--surface-2)', 'box-shadow:inset 0 0 0 1px var(--line);'],
        'agent' => ['#6D28D9', ''],
        default => ['var(--active)', ''],
    };
@endphp
<span class="ol-srcl" title="{{ $src['title'] }}">
    <span class="ol-src" style="width:{{ $srcSize }}px;height:{{ $srcSize }}px;background:{{ $bg }};{{ $extra }}" aria-hidden="true">
        @switch($src['key'])
            @case('facebook')<svg width="{{ $g }}" height="{{ $g }}" viewBox="0 0 24 24" fill="#fff"><path d="M13.6 21v-7.6h2.6l.4-3h-3V8.5c0-.9.3-1.5 1.5-1.5h1.6V4.3c-.3 0-1.2-.1-2.3-.1-2.3 0-3.9 1.4-3.9 4v2.2H8v3h2.6V21z"/></svg>@break
            @case('instagram')<svg width="{{ $g }}" height="{{ $g }}" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.2"><rect x="4" y="4" width="16" height="16" rx="5"/><circle cx="12" cy="12" r="3.6"/><circle cx="17.2" cy="6.8" r=".6" fill="#fff"/></svg>@break
            @case('google')<svg width="{{ $g }}" height="{{ $g }}" viewBox="0 0 24 24"><path fill="#4285F4" d="M21.6 12.2c0-.7-.1-1.4-.2-2H12v3.8h5.4a4.6 4.6 0 0 1-2 3v2.5h3.2c1.9-1.7 3-4.3 3-7.3"/><path fill="#34A853" d="M12 22c2.7 0 5-.9 6.6-2.4l-3.2-2.5c-.9.6-2 1-3.4 1-2.6 0-4.8-1.8-5.6-4.1H3.1v2.6A10 10 0 0 0 12 22"/><path fill="#FBBC05" d="M6.4 14c-.2-.6-.3-1.3-.3-2s.1-1.4.3-2V7.4H3.1a10 10 0 0 0 0 9.2z"/><path fill="#EA4335" d="M12 5.9c1.5 0 2.8.5 3.8 1.5l2.9-2.9A10 10 0 0 0 3.1 7.4L6.4 10c.8-2.3 3-4.1 5.6-4.1"/></svg>@break
            @case('youtube')<svg width="{{ $g }}" height="{{ $g }}" viewBox="0 0 24 24" fill="#fff"><path d="M9.5 7.5v9l7-4.5z"/></svg>@break
            @case('tiktok')<svg width="{{ $g }}" height="{{ $g }}" viewBox="0 0 24 24" fill="#fff"><path d="M16.6 5.8A4.3 4.3 0 0 1 15.5 3h-3.1v12.4a2.6 2.6 0 1 1-2.6-2.6c.3 0 .5 0 .8.1V9.7a5.7 5.7 0 1 0 4.9 5.7V9a7.4 7.4 0 0 0 4.3 1.4V7.3a4.3 4.3 0 0 1-3.2-1.5"/></svg>@break
            @case('whatsapp')<x-admin.whatsapp-icon style="width:{{ $g }}px;height:{{ $g }}px;color:#fff" />@break
            @case('staff')<svg width="{{ $g }}" height="{{ $g }}" viewBox="0 0 24 24" fill="none" stroke="var(--ink-2)" stroke-width="2"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg>@break
            @case('counter')<svg width="{{ $g }}" height="{{ $g }}" viewBox="0 0 24 24" fill="none" stroke="var(--ink-2)" stroke-width="2"><path d="M3 9l1.5-5h15L21 9"/><path d="M4 9v11h16V9"/><path d="M3 9h18"/><path d="M9 20v-6h6v6"/></svg>@break
            @case('agent')<svg width="{{ $g }}" height="{{ $g }}" viewBox="0 0 24 24" fill="#fff"><path d="M12 2.5l1.9 5.6 5.6 1.9-5.6 1.9L12 17.5l-1.9-5.6L4.5 10l5.6-1.9zM18.5 15l.9 2.6 2.6.9-2.6.9-.9 2.6-.9-2.6-2.6-.9 2.6-.9z"/></svg>@break
            @default<svg width="{{ $g }}" height="{{ $g }}" viewBox="0 0 24 24" fill="none" stroke="var(--link)" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg>
        @endswitch
    </span>
    @if ($srcLabel)<span class="ol-srct">{{ $src['label'] }}@if ($srcLabel === 'kind')<span class="muted"> · {{ $src['kind'] }}</span>@endif</span>@else<span class="sr-only">{{ $src['label'] }}</span>@endif
</span>
