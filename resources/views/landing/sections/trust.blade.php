@php
    $icons = ['cash' => 'banknotes', 'truck' => 'truck', 'return' => 'arrow-path', 'shield' => 'shield-check', 'phone' => 'phone', 'star' => 'star', 'leaf' => 'heart', 'clock' => 'clock'];
    $items = collect((array) $section->get('items', []))->filter(fn ($i) => ! empty($i['title']));
@endphp
@if ($items->isNotEmpty())
    <section class="mx-auto max-w-5xl px-4 py-8">
        @if ($h = $section->get('heading'))<h2 class="mb-6 text-center text-2xl font-bold sm:text-3xl">{{ $h }}</h2>@endif
        <ul class="grid grid-cols-2 gap-3 lg:grid-cols-{{ min(4, max(2, $items->count())) }}">
            @foreach ($items as $item)
                <li class="flex flex-col items-center gap-2 rounded-2xl border border-stone-200 bg-white p-4 text-center">
                    <span class="grid size-11 place-items-center rounded-full bg-brand-50 text-brand"><x-icon :name="$icons[$item['icon'] ?? ''] ?? 'check'" class="size-5" /></span>
                    <p class="text-sm font-bold sm:text-base">{{ $item['title'] }}</p>
                    @if (! empty($item['text']))<p class="text-xs text-stone-600 sm:text-sm">{{ $item['text'] }}</p>@endif
                </li>
            @endforeach
        </ul>
    </section>
@elseif ($builder ?? false)
    @include('landing.sections.empty', ['text' => 'Add a badge.'])
@endif
