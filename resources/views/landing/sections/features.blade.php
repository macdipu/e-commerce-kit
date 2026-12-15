@php
    $items = collect((array) $section->get('items', []))->filter(fn ($i) => ! empty($i['title']))->values();
    $layout = $section->get('layout', 'checks');
@endphp
@if ($items->isNotEmpty())
<section class="mx-auto max-w-5xl px-4 py-10">
    @if ($h = $section->get('heading'))<h2 class="text-center text-2xl font-bold sm:text-3xl">{{ $h }}</h2>@endif
    @if ($layout === 'numbered')
        <ol class="mx-auto mt-8 max-w-2xl space-y-4">
            @foreach ($items as $n => $item)
                <li class="flex gap-4 rounded-2xl border border-stone-200 bg-white p-4">
                    <span class="grid size-10 shrink-0 place-items-center rounded-full bg-accent text-lg font-bold text-white">{{ $n + 1 }}</span>
                    <div class="self-center"><p class="font-semibold">{{ $item['title'] }}</p>@if (! empty($item['text']))<p class="mt-0.5 text-sm text-stone-600">{{ $item['text'] }}</p>@endif</div>
                </li>
            @endforeach
        </ol>
    @elseif ($layout === 'cards')
        <ul class="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-{{ $items->count() >= 4 ? 4 : max(2, $items->count()) }}">
            @foreach ($items as $item)
                <li class="rounded-2xl border border-stone-200 bg-white p-5 text-center shadow-sm">
                    <span class="mx-auto grid size-12 place-items-center rounded-full bg-brand-50 text-brand"><x-icon name="check" class="size-6" /></span>
                    <p class="mt-3 font-bold">{{ $item['title'] }}</p>
                    @if (! empty($item['text']))<p class="mt-1 text-sm text-stone-600">{{ $item['text'] }}</p>@endif
                </li>
            @endforeach
        </ul>
    @else
        <ul class="mt-8 grid gap-4 sm:grid-cols-2">
            @foreach ($items as $item)
                <li class="flex gap-3 rounded-2xl border border-stone-200 bg-white p-4">
                    <span class="grid size-8 shrink-0 place-items-center rounded-full bg-brand-50 text-brand"><x-icon name="check" class="size-4" /></span>
                    <div><p class="font-semibold">{{ $item['title'] }}</p>@if (! empty($item['text']))<p class="mt-0.5 text-sm text-stone-600">{{ $item['text'] }}</p>@endif</div>
                </li>
            @endforeach
        </ul>
    @endif
</section>
@elseif ($builder ?? false)
    @include('landing.sections.empty', ['text' => 'Add a benefit.'])
@endif
