@php
    $disk = Storage::disk(config('hellosquare.media_disk'));
    $photos = collect((array) $section->get('images', []))->filter(fn ($i) => ! empty($i['image']))
        ->map(fn ($i) => ['src' => $disk->url($i['image']), 'caption' => (string) ($i['caption'] ?? '')])->values();
    // None added: the photos of the products on this page.
    if ($photos->isEmpty() && $section->get('use_product_photos', true)) {
        $photos = $page->products->map(fn ($lp) => $lp->product)->filter()->unique('id')
            ->flatMap(fn ($p) => $p->images->isNotEmpty() ? $p->images : collect([$p->primaryImage])->filter())
            ->unique('id')->take(20)->map(fn ($img) => ['src' => $img->url('large'), 'caption' => ''])->values();
    }
    $display = $section->get('display', 'grid');
    $shape = \App\Domain\Landing\SectionTypes::SHAPE_CLASSES[$section->get('shape', 'square')] ?? 'aspect-square object-cover';
    $cols = ['2' => 'sm:grid-cols-2', '4' => 'grid-cols-2 sm:grid-cols-4'][(string) $section->get('columns', '3')] ?? 'sm:grid-cols-3';
@endphp
@if ($photos->isNotEmpty())
    <section @class(['mx-auto px-4 py-10', 'max-w-3xl' => in_array($display, ['stacked', 'single'], true), 'max-w-5xl' => ! in_array($display, ['stacked', 'single'], true)])>
        @if ($h = $section->get('heading'))<h2 class="mb-6 text-center text-2xl font-bold sm:text-3xl">{{ $h }}</h2>@endif
        @if ($display === 'carousel')
            <x-carousel :autoplay="((int) $section->get('autoplay', 4)) * 1000" :arrows="true" :label="$section->get('heading') ?: __('Photos')" gap="gap-3">
                @foreach ($photos as $p)
                    <figure class="w-[85%] shrink-0 snap-center sm:w-[60%] lg:w-[45%]">
                        <img src="{{ $p['src'] }}" alt="{{ $p['caption'] }}" loading="lazy" class="{{ $shape }} w-full rounded-2xl">
                        @if ($p['caption'] !== '')<figcaption class="mt-2 text-center text-sm opacity-80">{{ $p['caption'] }}</figcaption>@endif
                    </figure>
                @endforeach
            </x-carousel>
        @elseif ($display === 'stacked' || $display === 'single')
            <div class="space-y-4">
                @foreach ($display === 'single' ? $photos->take(1) : $photos as $p)
                    <figure>
                        <img src="{{ $p['src'] }}" alt="{{ $p['caption'] }}" loading="lazy" class="w-full rounded-2xl">
                        @if ($p['caption'] !== '')<figcaption class="mt-2 text-center text-sm opacity-80">{{ $p['caption'] }}</figcaption>@endif
                    </figure>
                @endforeach
            </div>
        @else
            <div class="grid grid-cols-2 gap-3 {{ $cols }}">
                @foreach ($photos as $p)
                    <figure>
                        <img src="{{ $p['src'] }}" alt="{{ $p['caption'] }}" loading="lazy" class="{{ $shape }} w-full rounded-xl">
                        @if ($p['caption'] !== '')<figcaption class="mt-1 text-center text-xs opacity-80">{{ $p['caption'] }}</figcaption>@endif
                    </figure>
                @endforeach
            </div>
        @endif
    </section>
@elseif ($builder ?? false)
    @include('landing.sections.empty', ['text' => 'Add photos, or connect a product with photos.'])
@endif
