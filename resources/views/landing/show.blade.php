@php
    use Illuminate\Support\Facades\Storage;
    use App\Domain\Landing\LandingDesign;
    $builder ??= false;            // inside the admin builder's live preview
    $templatePreview ??= false;    // a template shown with a sample product
    $mock = $builder || $templatePreview; // unsaved page: the order form is a picture, not a real form
    $siteName = settings('business.site_name', config('app.name'));
    $logo = settings('business.logo_path');
    $phone = settings('business.phone');
    $disk = Storage::disk(config('hellosquare.media_disk'));
    $firstProduct = $page->products->first()?->product;
    $ogImage = $page->og_image_path ? $disk->url($page->og_image_path)
        : (($img = $page->sections->firstWhere('type', 'hero')?->get('image')) ? $disk->url($img) : $firstProduct?->primaryImage?->url('large'));
    $buttonText = $page->setting('button_text') ?: __('Order now');
    $hex = fn ($v) => is_string($v) && preg_match('/^#[0-9a-fA-F]{6}$/', $v) ? $v : null;
    $buttonColor = $hex($page->setting('button_color'));
    $pageBg = $hex($page->setting('page_bg'));
    // Top bar: the page's own colour, else the shop colour; dark or white text is chosen so it stays readable.
    $headerBg = $hex($page->setting('header_bg')) ?? $hex(settings('business.primary_color'));
    $showHeader = (bool) $page->setting('show_header', true);
    $headerLight = $headerBg !== null && LandingDesign::isDark($headerBg);
    $track = ! $mock && $page->trackingEnabled();
    // Drawn from the owner's own design file instead of blocks (never inside the block builder).
    $design = ! $mock && $page->exists && $page->usesOwnDesign() ? $page->design : null;
    $showSlots ??= false;
    // Each block's look, worked out once; the page loads only the fonts its blocks use.
    $looks = $page->sections->map(fn ($s) => LandingDesign::wrap((array) $s->get('design', [])))->values();
    $fontCss = \App\Domain\Landing\LandingFonts::css($design
        ? collect(\App\Domain\Landing\LandingFonts::FONTS)->filter(fn ($f) => str_contains((string) $design->css.$design->html, $f[1]))->keys()
        : $looks->pluck('font'));
    $animated = ! $design && $looks->contains(fn ($l) => $l['animate'] !== '');
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover, interactive-widget=resizes-content">
    <title>{{ $page->seo_title ?: $page->title }} | {{ $siteName }}</title>
    <meta name="description" content="{{ $page->seo_description }}">
    @if ($preview)<meta name="robots" content="noindex">@endif
    @unless ($mock)
        <link rel="canonical" href="{{ $page->url() }}">
        <meta property="og:title" content="{{ $page->seo_title ?: $page->title }}">
        <meta property="og:description" content="{{ $page->seo_description }}">
        <meta property="og:url" content="{{ $page->url() }}">
        @if ($ogImage)<meta property="og:image" content="{{ $ogImage }}">@endif
    @endunless
    <meta name="theme-color" content="{{ settings('business.primary_color', '#0d5652') }}">
    @unless ($preview)<meta name="hs-visit" content="{{ route('visit.beat') }}">@endunless
    @if ($f = settings('business.favicon_path'))<link rel="icon" type="image/png" href="{{ Storage::disk('public')->url($f) }}">@endif
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <x-brand-style />
    @if ($buttonColor)<style>:root{--accent:{{ $buttonColor }};}</style>@endif
    @if ($fontCss !== '')<style>{!! $fontCss !!}</style>@endif
    @if ($animated)<script>if ('IntersectionObserver' in window) document.documentElement.classList.add('lp-js');</script>@endif
    @if ($track)<x-tracking.scripts />@else<!-- Tracking is off for this landing page. -->@endif
</head>
<body class="bg-white pb-20 text-stone-900 md:pb-0 @if ($builder) lp-builder @endif" @if ($pageBg) style="background-color: {{ $pageBg }}" @endif>
@if ($templatePreview)
    <div class="bg-stone-900 px-4 py-2 text-center text-sm font-semibold text-white">Template preview, shown with {{ $firstProduct ? '“'.$firstProduct->name.'”' : 'no product yet' }}. Photos and prices come from the product you connect.</div>
@elseif ($preview && ! $builder)
    <div class="bg-amber-400 px-4 py-2 text-center text-sm font-semibold text-amber-950">Preview — this page is not live (status: {{ $page->status }}).</div>
@endif

@if ($showHeader)
<header data-lp-header @class(['border-b', 'border-stone-100 bg-white' => ! $headerBg, 'border-transparent' => $headerBg, 'text-white' => $headerLight, 'text-stone-900' => $headerBg && ! $headerLight]) @if ($headerBg) style="background-color: {{ $headerBg }}" @endif>
    <div class="mx-auto flex h-14 max-w-5xl items-center justify-between px-4">
        <a href="{{ route('home') }}" class="flex items-center gap-2">
            @if ($logo)<img src="{{ Storage::disk('public')->url($logo) }}" alt="{{ $siteName }}" class="h-8 w-auto">@else<span class="text-lg font-bold">{{ $siteName }}</span>@endif
        </a>
        @if ($phone)<a href="tel:{{ $phone }}" @class(['flex items-center gap-1.5 text-sm font-semibold', 'text-brand-700' => ! $headerBg])><x-icon name="phone" class="size-4" /> {{ $phone }}</a>@endif
    </div>
</header>
@endif

<main class="overflow-x-clip">
    @if ($track)
    <x-tracking.event name="ViewContent" :data="[
        'value' => round(($page->products->first()?->offer_price ?? $page->products->first()?->product?->price ?? 0) / 100, 2),
        'items' => $page->products->filter(fn ($lp) => $lp->product)->map(fn ($lp) => \App\Domain\Tracking\Tracking::item(\App\Domain\Tracking\Tracking::itemIdFor($lp->product, $lp->variant), $lp->product->name, $lp->offer_price ?? ($lp->variant->price ?? $lp->product->price)))->values()->all(),
    ]" />
    @endif
    @if ($design)
        @include('landing.design', ['design' => $design, 'page' => $page, 'buttonText' => $buttonText, 'showSlots' => $showSlots])
    @else
    @foreach ($page->sections->values() as $n => $section)
        @php $look = $looks[$n]; @endphp
        <div class="{{ $look['class'] }}" @if ($look['style']) style="{{ $look['style'] }}" @endif @if ($look['animate']) data-lp-anim="{{ $look['animate'] }}" @endif
             @if ($builder) data-lp-index="{{ $section->builder_index }}" data-lp-label="{{ \App\Domain\Landing\SectionTypes::all()[$section->type]['label'] ?? '' }}" @endif>
            @includeIf('landing.sections.'.$section->type, ['section' => $section, 'page' => $page, 'buttonText' => $buttonText, 'hasBg' => $look['hasBg'], 'dark' => $look['dark'], 'builder' => $builder, 'mock' => $mock])
        </div>
    @endforeach

    @unless ($page->sections->contains('type', 'order_form'))
        @include('landing.sections.order_form', ['section' => new App\Domain\Landing\Models\LandingPageSection(['data' => []]), 'page' => $page, 'buttonText' => $buttonText, 'hasBg' => false, 'dark' => false, 'builder' => $builder, 'mock' => $mock])
    @endunless
    @endif
</main>

<footer class="mt-12 border-t border-stone-200 bg-stone-50 py-6 text-center text-xs text-stone-500">
    <p>© {{ date('Y') }} {{ settings('business.name') }} @if ($phone)· {{ $phone }}@endif</p>
    <x-attribution class="mt-1 text-stone-400" />
</footer>

<div data-kb-hide class="fixed inset-x-0 bottom-0 z-30 flex gap-2 border-t border-stone-200 bg-white p-2.5 pb-[calc(0.625rem+env(safe-area-inset-bottom))] md:hidden">
    @if ($phone)<a href="tel:{{ $phone }}" class="hs-btn-secondary px-4" aria-label="{{ __('Call') }}"><x-icon name="phone" class="size-5" /></a>@endif
    <a href="#order" class="flex-1 rounded-xl bg-accent py-3 text-center text-base font-bold text-white">{{ $buttonText }}</a>
</div>

@if ($animated)
    {{-- Blocks with an animation appear when they scroll into view. Without this script they are simply visible. --}}
    <script>
        (() => {
            if (!('IntersectionObserver' in window)) return;
            const seen = new IntersectionObserver((entries) => entries.forEach((e) => {
                if (e.isIntersecting) { e.target.classList.add('lp-in'); seen.unobserve(e.target); }
            }), { threshold: 0.12 });
            document.querySelectorAll('[data-lp-anim]').forEach((el) => seen.observe(el));
        })();
    </script>
@endif
@if ($builder)
    {{-- Builder preview: click a block to edit it; the builder asks to scroll to the chosen block. --}}
    <script>
        (() => {
            document.addEventListener('click', (e) => {
                const block = e.target.closest('[data-lp-index]');
                e.preventDefault();
                if (block) parent.postMessage({ lp: 'select', index: Number(block.dataset.lpIndex) }, location.origin);
            }, true);
            document.addEventListener('submit', (e) => e.preventDefault(), true);
            window.addEventListener('message', (e) => {
                if (e.origin !== location.origin || !e.data || e.data.lp !== 'show') return;
                document.querySelectorAll('.lp-picked').forEach((el) => el.classList.remove('lp-picked'));
                const block = document.querySelector('[data-lp-index="' + Number(e.data.index) + '"]');
                if (block) { block.classList.add('lp-picked'); if (e.data.scroll) block.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
            });
            parent.postMessage({ lp: 'ready' }, location.origin);
        })();
    </script>
@endif
</body>
</html>
