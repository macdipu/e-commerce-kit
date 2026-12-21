@php
    $disk = Storage::disk(config('hellosquare.media_disk'));
    $items = collect((array) $section->get('items', []))->filter(fn ($i) => ! empty($i['name']))->values();
    $dots = $section->get('style', 'photos') === 'dots';
@endphp
@if ($items->isNotEmpty())
    <section class="mx-auto max-w-5xl px-4 py-10 text-center">
        @if ($h = $section->get('heading'))<h2 class="text-2xl font-bold sm:text-3xl">{{ $h }}</h2>@endif
        @if ($t = $section->get('text'))<p class="mx-auto mt-3 max-w-2xl text-stone-600">{{ $t }}</p>@endif
        @if ($dots)
            <ul class="mt-6 flex flex-wrap justify-center gap-x-6 gap-y-4">
                @foreach ($items as $item)
                    <li class="flex w-20 flex-col items-center gap-2">
                        @if (! empty($item['image']))
                            <img src="{{ $disk->url($item['image']) }}" alt="" loading="lazy" class="size-14 rounded-full border border-stone-200 object-cover shadow-sm">
                        @else
                            <span class="size-14 rounded-full border border-stone-300 shadow-sm" style="background-color: {{ $item['color'] ?: '#e7e5e4' }}"></span>
                        @endif
                        <span class="text-sm font-semibold">{{ $item['name'] }}</span>
                    </li>
                @endforeach
            </ul>
        @else
            <ul class="mt-6 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                @foreach ($items as $item)
                    <li class="overflow-hidden rounded-2xl border border-stone-200 bg-white text-left shadow-sm">
                        @if (! empty($item['image']))
                            <img src="{{ $disk->url($item['image']) }}" alt="{{ $item['name'] }}" loading="lazy" class="aspect-square w-full object-cover">
                        @else
                            <span class="block aspect-square w-full" style="background-color: {{ $item['color'] ?: '#e7e5e4' }}"></span>
                        @endif
                        <p class="flex items-center gap-2 px-3 py-2.5 text-sm font-semibold text-stone-900">
                            @if (! empty($item['color']))<span class="size-4 shrink-0 rounded-full border border-stone-300" style="background-color: {{ $item['color'] }}"></span>@endif
                            <span class="truncate">{{ $item['name'] }}</span>
                        </p>
                    </li>
                @endforeach
            </ul>
        @endif
        @if ($section->get('show_button', true))
            <a href="#order" class="mt-7 inline-flex rounded-xl bg-accent px-7 py-3.5 text-lg font-bold text-white shadow-lg">{{ $buttonText }}</a>
        @endif
    </section>
@elseif ($builder ?? false)
    @include('landing.sections.empty', ['text' => 'Add the colours or sizes this product comes in.'])
@endif
