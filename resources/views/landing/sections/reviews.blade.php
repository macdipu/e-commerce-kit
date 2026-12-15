@php
    use App\Domain\Reviews\Models\Review;
    $disk = Storage::disk(config('hellosquare.media_disk'));
    // Real approved reviews of this page's products (never made-up ones), and screenshots the shop added.
    $ids = $page->products->pluck('product_id')->filter()->unique()->values();
    $reviews = $section->get('use_product_reviews', true) && $ids->isNotEmpty()
        ? Review::query()->published()->whereIn('product_id', $ids)->latest('id')->limit(9)->get(['id', 'product_id', 'name', 'rating', 'body'])
        : collect();
    $shots = collect((array) $section->get('screenshots', []))->filter(fn ($s) => ! empty($s['image']))->map(fn ($s) => $disk->url($s['image']))->values();
    $carousel = $section->get('display') === 'carousel';
    $card = 'rounded-2xl border border-stone-200 bg-white p-5 text-left';
@endphp
@if ($reviews->isNotEmpty() || $shots->isNotEmpty())
    <section class="mx-auto max-w-5xl px-4 py-10">
        <h2 class="mb-6 text-center text-2xl font-bold sm:text-3xl">{{ $section->get('heading') ?: __('What customers say') }}</h2>
        @if ($reviews->isNotEmpty())
            @if ($carousel)
                <x-carousel :autoplay="5000" :label="__('Reviews')" gap="gap-3">
                    @foreach ($reviews as $r)
                        <article class="{{ $card }} w-[85%] shrink-0 snap-center sm:w-[48%] lg:w-[32%]">@include('landing.sections.review-card', ['r' => $r])</article>
                    @endforeach
                </x-carousel>
            @else
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($reviews as $r)<article class="{{ $card }}">@include('landing.sections.review-card', ['r' => $r])</article>@endforeach
                </div>
            @endif
        @endif
        @if ($shots->isNotEmpty())
            <div class="mt-6 columns-2 gap-3 sm:columns-3 [&>img]:mb-3">
                @foreach ($shots as $src)<img src="{{ $src }}" alt="{{ __('Customer review') }}" loading="lazy" class="w-full break-inside-avoid rounded-xl border border-stone-200">@endforeach
            </div>
        @endif
    </section>
@elseif ($builder ?? false)
    @include('landing.sections.empty', ['text' => 'Approved reviews of your products show here, or add review screenshots.'])
@endif
