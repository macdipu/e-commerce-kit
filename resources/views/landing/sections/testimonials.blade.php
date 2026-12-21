@php
    $disk = Storage::disk(config('hellosquare.media_disk'));
    $items = collect((array) $section->get('items', []))->filter(fn ($i) => ! empty($i['name']) && ! empty($i['text']))->values();
    $carousel = $section->get('display') === 'carousel';
    $card = 'flex flex-col rounded-2xl border border-stone-200 bg-white p-5 text-left shadow-sm';
@endphp
@if ($items->isNotEmpty())
    <section class="mx-auto max-w-5xl px-4 py-10">
        @if ($h = $section->get('heading'))<h2 class="mb-6 text-center text-2xl font-bold sm:text-3xl">{{ $h }}</h2>@endif
        @php ob_start(); @endphp
        @foreach ($items as $item)
            <article @class([$card, 'w-[85%] shrink-0 snap-center sm:w-[48%] lg:w-[32%]' => $carousel])>
                @if (($stars = (int) ($item['rating'] ?? 5)) > 0)
                    <p class="text-amber-500" aria-label="{{ __(':n out of 5 stars', ['n' => $stars]) }}">{{ str_repeat('★', $stars) }}<span class="text-stone-300">{{ str_repeat('★', 5 - $stars) }}</span></p>
                @endif
                <p class="mt-2 grow leading-relaxed whitespace-pre-line text-stone-700">“{{ $item['text'] }}”</p>
                <div class="mt-4 flex items-center gap-3">
                    @if (! empty($item['photo']))
                        <img src="{{ $disk->url($item['photo']) }}" alt="" loading="lazy" class="size-11 shrink-0 rounded-full object-cover">
                    @else
                        <span class="grid size-11 shrink-0 place-items-center rounded-full bg-brand-50 text-lg font-bold text-brand">{{ mb_substr($item['name'], 0, 1) }}</span>
                    @endif
                    <div class="min-w-0">
                        <p class="truncate text-sm font-semibold text-stone-900">{{ $item['name'] }}</p>
                        @if (! empty($item['place']))<p class="truncate text-xs text-stone-500">{{ $item['place'] }}</p>@endif
                    </div>
                </div>
            </article>
        @endforeach
        @php $cards = ob_get_clean(); @endphp
        @if ($carousel)
            <x-carousel :autoplay="5000" :label="$section->get('heading') ?: __('What customers say')" gap="gap-3">{!! $cards !!}</x-carousel>
        @else
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">{!! $cards !!}</div>
        @endif
    </section>
@elseif ($builder ?? false)
    @include('landing.sections.empty', ['text' => 'Add a testimonial: the customer name and what they said.'])
@endif
