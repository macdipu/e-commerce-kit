@php $ends = ($e = $section->get('ends_at')) ? \Illuminate\Support\Carbon::parse($e) : null; @endphp
@if ($ends && $ends->isFuture())
    <section @class(["py-8", "bg-accent-50" => ! ($hasBg ?? false)])>
        <div class="mx-auto max-w-3xl px-4 text-center"
             x-data="{ end: {{ $ends->getTimestamp() * 1000 }}, d: 0, h: 0, m: 0, s: 0,
                tick() { const t = Math.max(0, this.end - Date.now()) / 1000; this.d = Math.floor(t / 86400); this.h = Math.floor(t % 86400 / 3600); this.m = Math.floor(t % 3600 / 60); this.s = Math.floor(t % 60); } }"
             x-init="tick(); setInterval(() => tick(), 1000)">
            @if ($h = $section->get('heading'))<h2 class="text-xl font-bold sm:text-2xl {{ ($dark ?? false) ? "" : "text-accent-700" }}">{{ $h }}</h2>@endif
            <div class="mt-4 flex justify-center gap-3" role="timer">
                @foreach (['d' => __('Days'), 'h' => __('Hours'), 'm' => __('Minutes'), 's' => __('Seconds')] as $k => $label)
                    <div class="w-18 rounded-xl bg-white p-3 text-stone-900 shadow-sm"><p class="text-2xl font-bold tabular-nums" x-text="String({{ $k }}).padStart(2, '0')">00</p><p class="text-xs text-stone-500">{{ $label }}</p></div>
                @endforeach
            </div>
        </div>
    </section>
@endif
