@php
    use App\Domain\Support\Money;
    $disk = Storage::disk(config('hellosquare.media_disk'));
    $style = $section->get('style', 'brand');
    $layout = $section->get('layout', 'right');
    $center = $section->get('align', 'left') === 'center';
    $first = $page->products->first();
    // No photo of its own: the first product's photo, so a template works as soon as a product is connected.
    $img = $layout === 'none' ? null : ($section->get('image') ? $disk->url($section->get('image')) : $first?->product?->primaryImage?->url('large'));
    $behind = $layout === 'background' && $img;
    $own = ! ($hasBg ?? false) && ! $behind;
    $classes = $own ? match ($style) { 'dark' => 'bg-stone-900 text-white lp-dark', 'light' => 'bg-stone-50 text-stone-900', default => 'bg-brand text-white lp-dark' } : ($behind ? 'text-white lp-dark' : '');
    $regular = $first?->product ? ($first->variant->price ?? $first->product->price) : null;
    $price = $first?->product ? ($first->offer_price ?? $regular) : null;
@endphp
<section class="{{ $classes }} relative overflow-hidden" @if ($behind) style="background-image:linear-gradient(rgba(0,0,0,.55),rgba(0,0,0,.55)),url('{{ str_replace(["'", ' '], ['%27', '%20'], $img) }}');background-size:cover;background-position:center" @endif>
    <div @class([
        'mx-auto max-w-5xl px-4',
        'py-10 sm:py-14' => ! $behind,
        'py-20 sm:py-28' => $behind,
        'grid items-center gap-8 md:grid-cols-2' => $img && in_array($layout, ['right', 'left'], true),
        'text-center' => $center || $behind,
    ])>
        @if ($img && $layout === 'top')
            <img src="{{ $img }}" alt="" class="mx-auto mb-8 max-h-[420px] w-auto max-w-full rounded-2xl object-contain shadow-xl" fetchpriority="high">
        @endif
        <div @class(['md:order-2' => $img && $layout === 'left', 'mx-auto max-w-3xl' => ! ($img && in_array($layout, ['right', 'left'], true))])>
            <h1 class="text-3xl leading-tight font-bold sm:text-4xl">{{ $section->get('heading') }}</h1>
            @if ($sub = $section->get('subheading'))<p class="mt-4 text-lg opacity-90">{{ $sub }}</p>@endif
            @if ($section->get('show_price') && $price !== null)
                <p class="mt-5 flex flex-wrap items-baseline gap-x-3 gap-y-1 {{ ($center || $behind) ? 'justify-center' : '' }}">
                    <span class="text-3xl font-extrabold">{{ Money::format($price) }}</span>
                    @if ($price < $regular)<span class="text-lg line-through opacity-70">{{ Money::format($regular) }}</span><span class="rounded-full bg-accent px-2.5 py-0.5 text-sm font-bold text-white">{{ __(':p% off', ['p' => (int) round(($regular - $price) * 100 / max(1, $regular))]) }}</span>@endif
                </p>
            @endif
            <a href="#order" class="mt-7 inline-flex items-center justify-center rounded-xl bg-accent px-7 py-3.5 text-lg font-bold text-white shadow-lg transition hover:scale-[1.02]">{{ $section->get('button_text') ?: $buttonText }}</a>
        </div>
        @if ($img && in_array($layout, ['right', 'left'], true))
            <img src="{{ $img }}" alt="" class="w-full rounded-2xl object-cover shadow-xl @if ($layout === 'left') md:order-1 @endif" fetchpriority="high">
        @endif
    </div>
</section>
