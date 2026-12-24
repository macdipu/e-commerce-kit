@php
    use App\Domain\Support\Money;
    $mainImage = $product->images->first();
    $category = $product->categories->first();
    $available = $product->isVariable() ? null : $product->availableStock();
    $youtubeId = $product->youtubeId();
    $phone = settings('business.phone');
    // Blocks the owner switched off (Settings → Storefront → Product page, or this product's own design) are left out.
    $shows = fn (string $part) => \App\Domain\Catalog\ProductPageDesign::shows($product, $part);
    $showReviews = $shows('reviews');
    $showQuestions = $shows('questions');
    // The owner's own design for this product (D-060), or null. Placement: description | after_description | top.
    $design ??= null;
    $placement = $design['placement'] ?? null;
    $hasBlocks = $design !== null && $design['blocks'] !== [];
    $questionCount = $showQuestions ? \App\Domain\Questions\Models\ProductQuestion::query()->published()->where('product_id', $product->id)->count() : 0;
    $tabs = array_keys(array_filter(['reviews' => $showReviews, 'questions' => $showQuestions]));
    // Product facts for search engines and AI assistants (schema.org). One Offer per option, so each
    // shows its own price and stock; only real reviews (sample reviews exist only in demo mode).
    $offer = fn (int $price, bool $inStock, string $url, ?string $sku = null, ?string $name = null) => array_filter([
        '@type' => 'Offer', 'priceCurrency' => \App\Domain\Support\Money::currency(), 'price' => $price / 100, 'url' => $url, 'sku' => $sku, 'name' => $name,
        'availability' => 'https://schema.org/'.($inStock ? 'InStock' : 'OutOfStock'),
        'itemCondition' => 'https://schema.org/NewCondition',
        'seller' => ['@type' => 'Organization', 'name' => settings('business.name')],
    ], fn ($v) => $v !== null && $v !== '');
    $stockCounted = ! $product->sellsWithoutStock();
    $jsonLd = array_filter([
        "\x40context" => 'https://schema.org', // \x40 is the at sign (a bare at-context is a Blade directive)
        '@type' => 'Product',
        'name' => $product->name,
        'description' => Str::limit(trim(strip_tags($product->short_description ?: (string) $product->description)), 500) ?: $product->name,
        'sku' => $product->sku,
        'url' => $product->url(),
        'category' => $category?->name,
        'image' => $product->images->map(fn ($i) => $i->url('large'))->all(),
        'brand' => ['@type' => 'Brand', 'name' => $product->brand ?: settings('business.name')],
        'offers' => $product->isVariable() && $product->variants->count() > 1
            ? $product->variants->take(50)->map(fn ($v) => $offer((int) $v->price, ! $stockCounted || $v->stock > 0, $product->url().'?variant='.$v->id, $v->sku, $v->title))->values()->all()
            : $offer((int) $product->price, $product->inStock(), $product->url(), $product->sku),
    ], fn ($v) => $v !== null && $v !== '' && $v !== []);
    if ($product->review_count > 0 && \App\Domain\Settings\AppMode::isProduction()) {
        $jsonLd['aggregateRating'] = ['@type' => 'AggregateRating', 'ratingValue' => round($product->rating_avg / 100, 1), 'reviewCount' => $product->review_count];
        $jsonLd['review'] = \App\Domain\Reviews\Models\Review::query()->published()->where('product_id', $product->id)->whereRaw('LENGTH(body) >= 10')->latest()->limit(5)->get(['name', 'rating', 'body', 'created_at'])
            ->map(fn ($r) => ['@type' => 'Review', 'author' => ['@type' => 'Person', 'name' => $r->name ?: __('Customer')], 'datePublished' => $r->created_at?->toDateString(),
                'reviewRating' => ['@type' => 'Rating', 'ratingValue' => (int) $r->rating, 'bestRating' => 5], 'reviewBody' => Str::limit(strip_tags((string) $r->body), 500)])->all();
        if ($jsonLd['review'] === []) {
            unset($jsonLd['review']);
        }
    }
    $crumbs = array_values(array_filter([
        ['name' => __('Home'), 'item' => route('home')],
        $category ? ['name' => $category->name, 'item' => route('categories.show', $category)] : null,
        ['name' => $product->name, 'item' => $product->url()],
    ]));
    $breadcrumbLd = ["\x40context" => 'https://schema.org', '@type' => 'BreadcrumbList',
        'itemListElement' => array_map(fn ($c, $i) => ['@type' => 'ListItem', 'position' => $i + 1] + $c, $crumbs, array_keys($crumbs))];
@endphp
<x-layouts.store :title="$product->seo_title ?: $product->name" :description="$product->seo_description ?: $product->short_description" :image="$mainImage?->url('large')" :canonical="$product->url()" og-type="product">
    <x-slot:head>
        <script type="application/ld+json">{!! json_encode($jsonLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
        <script type="application/ld+json">{!! json_encode($breadcrumbLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
        @if (\App\Domain\Agents\AgentShop::enabled())<link rel="alternate" type="text/markdown" href="{{ route('products.markdown', $product->slug) }}">@endif
        @if ($mainImage && ! request()->has('variant'))<link rel="preload" as="image" href="{{ $mainImage->url('large') }}" imagesrcset="{{ $mainImage->srcset() }}" imagesizes="(min-width: 1024px) 600px, 100vw">@endif
    </x-slot:head>
    @if ($design && ($pageCss = \App\Domain\Content\CustomCss::clean($design['page_css'])) !== '')
        {{-- This product's "whole page" CSS, after the shop's own CSS so it wins. "<" removed; off with ?safe-mode=1. --}}
        @push('page-css')<style id="hs-product-css">{!! $pageCss !!}</style>@endpush
    @endif


    <x-tracking.event name="ViewContent" :data="['value' => round($product->price / 100, 2), 'items' => [\App\Domain\Tracking\Tracking::item(\App\Domain\Tracking\Tracking::itemIdFor($product), $product->name, $product->price)]]" />
    <div class="bg-[#f9f9f9] pb-14">
    <div class="mx-auto max-w-[1512px] px-4">
        <nav aria-label="{{ __('Breadcrumb') }}" class="-mx-1 py-0 text-[13px] leading-5 text-[#232930] sm:mx-0 sm:py-3">
            <ol class="flex flex-wrap items-center gap-1">
                <li><a href="{{ route('home') }}" class="hover:text-accent">{{ __('Home') }}</a></li>
                <li aria-hidden="true"><x-icon name="chevron-right" class="size-2.5! text-[#646464]" /></li>
                @if ($category)
                    <li><a href="{{ route('categories.show', $category) }}" class="hover:text-accent">{{ $category->name }}</a></li>
                    <li aria-hidden="true"><x-icon name="chevron-right" class="size-2.5! text-[#646464]" /></li>
                @endif
                <li aria-current="page" class="line-clamp-1 text-[#646464]">{{ $product->name }}</li>
            </ol>
        </nav>

        {{-- Gallery + details card --}}
        <div class="-mx-[14px] rounded-xl bg-white px-[14px] py-2 shadow-[0_2px_4px_rgba(0,0,0,.10)] sm:mx-0 sm:p-6">
            <div class="grid grid-cols-[50px_minmax(0,1fr)] gap-x-[18px] gap-y-4 lg:grid-cols-[80px_minmax(0,590px)_minmax(0,1fr)] lg:gap-x-4 lg:gap-y-6 xl:gap-x-[17px]">
                @php $count = $product->images->count(); @endphp
                @php
                    // A link to one variation (?variant=) opens with its photo; choosing a variation shows its photo.
                    $linked = $product->isVariable() ? $product->variants->firstWhere('id', (int) request()->query('variant', 0)) : null;
                    $start = $linked?->image_id ? max(0, (int) $product->images->search(fn ($i) => $i->id === $linked->image_id)) : 0;
                @endphp
                <div x-data="{ active: {{ $start }}, n: {{ max(1, $count) }}, ids: @js($product->images->pluck('id')->all()) }" x-on:hs-variation-photo.window="active = Math.max(0, ids.indexOf($event.detail.id))" class="contents">
                    {{-- Thumbnails: a column left of the main image on every screen size --}}
                    @if ($count > 0)
                        <div class="flex flex-col gap-2.5 pt-[18px] lg:pt-[17px]">
                            @foreach ($product->images as $i => $image)
                                <button type="button" x-on:click="active = {{ $i }}" class="size-[50px] shrink-0 overflow-hidden rounded-[4px] border bg-white lg:size-20" :class="active === {{ $i }} ? 'border-accent' : 'border-[#232930]/10'" aria-label="{{ __('Show image :n', ['n' => $i + 1]) }}">
                                    <img src="{{ $image->url('thumb') }}" alt="" width="80" height="80" loading="lazy" class="size-full object-cover">
                                </button>
                            @endforeach
                        </div>
                    @else
                        <div></div>
                    @endif
                    {{-- Main image --}}
                    <div class="relative aspect-[260/274] overflow-hidden rounded-[4px] border border-[#232930]/10 bg-white lg:aspect-[590/608]">
                        @forelse ($product->images as $i => $image)
                            <img src="{{ $image->url('large') }}" srcset="{{ $image->srcset() }}" sizes="(min-width: 1024px) 590px, 75vw"
                                 alt="{{ $image->alt ?: $product->name }}" width="{{ $image->width ?: 1200 }}" height="{{ $image->height ?: 1200 }}"
                                 x-show="active === {{ $i }}" @if ($i !== $start) x-cloak loading="lazy" @else fetchpriority="high" @endif
                                 class="size-full object-cover">
                        @empty
                            <div class="grid size-full place-items-center text-stone-400"><x-icon name="store" class="size-16" /></div>
                        @endforelse
                        @if ($count > 1)
                            <button type="button" x-on:click="active = (active - 1 + n) % n" class="absolute top-1/2 left-3 grid size-8 -translate-y-1/2 place-items-center text-sky-600" aria-label="{{ __('Previous') }}"><x-icon name="chevron-left" class="size-5" /></button>
                            <button type="button" x-on:click="active = (active + 1) % n" class="absolute top-1/2 right-3 grid size-8 -translate-y-1/2 place-items-center text-sky-600" aria-label="{{ __('Next') }}"><x-icon name="chevron-right" class="size-5" /></button>
                        @endif
                    </div>
                </div>

                {{-- Details --}}
                <div class="col-span-2 lg:col-span-1 lg:pl-8">
                    <h1 class="text-[18px] leading-[1.2] font-medium text-[#232930] sm:text-[24px]">{{ $product->name }}</h1>
                    @if ($showReviews && $product->review_count > 0)
                        <a href="#product-tabs" x-data x-on:click="$dispatch('show-tab', 'reviews')" class="mt-2 inline-flex items-center gap-2 text-[13px] text-[#646464] hover:text-accent">
                            <x-stars :rating="$product->rating_avg / 100" /> {{ __(':count reviews', ['count' => $product->review_count]) }}
                        </a>
                    @endif
                    <div id="buy" class="mt-2 scroll-mt-4 sm:mt-3">
                        <livewire:storefront.product-purchase :product-id="$product->id" :size-chart="$sizeChart !== null" />
                    </div>
                    @if ($sizeChart)
                        <dialog x-data x-on:open-size-chart.window="$el.showModal()" x-on:click="if ($event.target === $el) $el.close()" aria-labelledby="size-chart-title" class="m-auto w-[calc(100%-24px)] max-w-2xl rounded-lg bg-white p-0 text-[#232930] shadow-xl backdrop:bg-black/50">
                            <div class="p-4 sm:p-6">
                                <div class="mb-4 flex items-start justify-between gap-4">
                                    <h2 id="size-chart-title" class="text-[18px] font-semibold">{{ __('Size chart') }}</h2>
                                    <button type="button" x-on:click="$root.close()" class="grid size-9 shrink-0 place-items-center rounded-full bg-[#f4f4f4] text-[20px] leading-none" aria-label="{{ __('Close') }}">×</button>
                                </div>
                                <div class="overflow-x-auto">
                                    <table class="w-full border-collapse text-left text-[14px]">
                                        <thead><tr class="bg-[#f4f4f4]">@foreach ($sizeChart['columns'] as $column)<th scope="col" class="border border-stone-200 px-3 py-2 font-semibold whitespace-nowrap">{{ $column }}</th>@endforeach</tr></thead>
                                        <tbody>
                                            @foreach ($sizeChart['rows'] as $row)
                                                <tr>@foreach ($sizeChart['columns'] as $c => $column)@if ($c === 0)<th scope="row" class="border border-stone-200 px-3 py-2 font-semibold whitespace-nowrap">{{ $row[0] ?? '' }}</th>@else<td class="border border-stone-200 px-3 py-2 whitespace-nowrap">{{ $row[$c] ?? '' }}</td>@endif @endforeach</tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                                @if ($sizeChart['note'])<p class="mt-3 text-[13px] whitespace-pre-line text-[#646464]">{{ $sizeChart['note'] }}</p>@endif
                            </div>
                        </dialog>
                    @endif

                    @if ($product->isBundle() && $product->bundleItems->isNotEmpty())
                        <div class="mt-6 rounded-md border border-stone-200 p-4">
                            <p class="mb-3 text-[15px] font-semibold text-[#232930]">{{ __('This combo includes') }}</p>
                            <ul class="space-y-2 text-sm">
                                @foreach ($product->bundleItems as $item)
                                    <li class="flex items-center gap-3">
                                        @if ($item->component?->primaryImage)<img src="{{ $item->component->primaryImage->url('thumb') }}" alt="" class="size-10 rounded object-cover" loading="lazy">@endif
                                        <span class="text-[#444]">{{ $item->quantity }} × {{ $item->component?->name }}@if ($item->componentVariant) ({{ $item->componentVariant->title }})@endif</span>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        @if ($hasBlocks && $placement === 'top')
            <x-product-design :design="$design" :product="$product" class="mt-6" />
        @endif

        @if ($shows('bought_together'))
            <livewire:storefront.bought-together :product-id="$product->id" />
        @endif
        {{-- Bundle offers marked "Show on product pages" (Admin → Bundle offers). --}}
        @if ($shows('bundles'))
            <livewire:storefront.product-bundles :product-id="$product->id" />
        @endif

        {{-- Description / reviews tabs --}}
        <div id="product-tabs" x-data="{ tabs: @js($tabs), tab: 'description' }" x-init="if (tabs.includes(location.hash.slice(1))) tab = location.hash.slice(1)" x-on:show-tab.window="if (tabs.includes($event.detail)) tab = $event.detail" class="mt-10 scroll-mt-4">
            <div class="flex gap-3 rounded-md bg-white p-2.5 shadow-[0_2px_4px_rgba(0,0,0,.08)]" role="tablist">
                <button type="button" role="tab" :aria-selected="tab === 'description'" x-on:click="tab = 'description'" class="rounded-[4px] px-4 py-3 text-[14px] font-semibold sm:px-6" :class="tab === 'description' ? 'bg-[#f4f4f4] text-[#232930]' : 'bg-[#f4f4f4] text-[#646464] opacity-70'">{{ __('Description') }}</button>
                @if ($youtubeId)
                <button type="button" role="tab" :aria-selected="tab === 'video'" x-on:click="tab = 'video'" class="rounded-[4px] px-4 py-3 text-[14px] font-semibold sm:px-6" :class="tab === 'video' ? 'bg-[#f4f4f4] text-[#232930]' : 'bg-[#f4f4f4] text-[#646464] opacity-70'">{{ __('Product Video') }}</button>
                @endif
                @if ($showReviews)<button type="button" role="tab" :aria-selected="tab === 'reviews'" x-on:click="tab = 'reviews'" class="rounded-[4px] px-4 py-3 text-[14px] font-semibold sm:px-6" :class="tab === 'reviews' ? 'bg-[#f4f4f4] text-[#232930]' : 'bg-[#f4f4f4] text-[#646464] opacity-70'">{{ __('Customer Reviews (:count)', ['count' => $product->review_count]) }}</button>@endif
                @if ($showQuestions)<button type="button" role="tab" :aria-selected="tab === 'questions'" x-on:click="tab = 'questions'" class="rounded-[4px] px-4 py-3 text-[14px] font-semibold sm:px-6" :class="tab === 'questions' ? 'bg-[#f4f4f4] text-[#232930]' : 'bg-[#f4f4f4] text-[#646464] opacity-70'">{{ __('Questions (:count)', ['count' => $questionCount]) }}</button>@endif
            </div>

            @if ($hasBlocks && $placement === 'description')
                {{-- The owner's design takes the place of the default description. --}}
                <div x-show="tab === 'description'" class="mt-6"><x-product-design :design="$design" :product="$product" /></div>
            @else
            <section x-show="tab === 'description'" class="mt-6 rounded-md bg-white p-6 shadow-[0_2px_4px_rgba(0,0,0,.08)]" aria-labelledby="details-heading">
                <h2 id="details-heading" class="relative inline-block pb-2 text-[16px] font-bold text-[#232930] after:absolute after:bottom-0 after:left-0 after:h-[3px] after:w-[60px] after:bg-accent">{{ __('Product details') }}</h2>
                @if ($product->short_description)<p class="mt-5 text-[14px] leading-relaxed text-[#232930]">{{ $product->short_description }}</p>@endif
                {{-- Description HTML is sanitised when saved (HtmlSanitizer). --}}
                <div class="mt-4 max-w-none space-y-3 text-[14px] leading-relaxed text-[#232930] [&_a]:text-accent [&_a]:underline [&_h3]:mt-6 [&_h3]:font-bold [&_ol]:list-decimal [&_ol]:pl-6 [&_table]:w-full [&_td]:border [&_td]:border-stone-200 [&_td]:p-2 [&_ul]:list-disc [&_ul]:pl-6">
                    {!! $product->description !!}
                </div>
            </section>
            @endif
            @if ($hasBlocks && $placement === 'after_description')
                <div x-show="tab === 'description'" class="mt-6"><x-product-design :design="$design" :product="$product" /></div>
            @endif

            @php
                $detailGroups = $product->detailGroups();
                if ($warranty = \App\Domain\Warranty\Warranty::length($product->warranty_months)) {
                    $detailGroups = ['' => ($detailGroups[''] ?? []) + [__('Warranty') => $warranty]] + $detailGroups;
                }
            @endphp
            @if ($detailGroups || $product->brand)
                <section x-show="tab === 'description'" class="mt-6 rounded-md bg-white p-6 shadow-[0_2px_4px_rgba(0,0,0,.08)]" aria-labelledby="facts-heading" data-product-details>
                    <h2 id="facts-heading" class="relative inline-block pb-2 text-[16px] font-bold text-[#232930] after:absolute after:bottom-0 after:left-0 after:h-[3px] after:w-[60px] after:bg-accent">{{ __('Product information') }}</h2>
                    {{-- Brand first, then the shop's specifications; a group the owner named gets its own heading. --}}
                    @php $detailGroups = array_key_exists('', $detailGroups) || ! $product->brand ? $detailGroups : ['' => []] + $detailGroups; @endphp
                    @foreach ($detailGroups as $groupName => $rows)
                        @if ($groupName !== '')<h3 class="mt-6 text-[14px] font-bold text-[#232930]">{{ $groupName }}</h3>@endif
                        <dl class="{{ $groupName === '' ? 'mt-5' : 'mt-2' }} text-[14px] text-[#232930]">
                            @foreach (($groupName === '' ? array_filter([__('Brand') => $product->brand]) : []) + $rows as $name => $value)
                                <div class="flex gap-4 border-b border-stone-200 py-2.5">
                                    <dt class="w-2/5 shrink-0 text-[#646464] sm:w-1/3">{{ $name }}</dt>
                                    <dd class="min-w-0 break-words">@if ($groupName === '' && $loop->first && $product->brand && $value === $product->brand)<a class="text-accent hover:underline" href="{{ route('shop', ['brand' => [$product->brand]]) }}">{{ $value }}</a>@else{{ $value }}@endif</dd>
                                </div>
                            @endforeach
                        </dl>
                    @endforeach
                </section>
            @endif

            @foreach ($specTables as $i => $specTable)
                <section x-show="tab === 'description'" class="mt-6 rounded-md bg-white p-6 shadow-[0_2px_4px_rgba(0,0,0,.08)]" aria-labelledby="spec-table-{{ $i }}" data-spec-table>
                    <h2 id="spec-table-{{ $i }}" class="relative inline-block pb-2 text-[16px] font-bold text-[#232930] after:absolute after:bottom-0 after:left-0 after:h-[3px] after:w-[60px] after:bg-accent">{{ $specTable['name'] }}</h2>
                    <div class="mt-5 overflow-x-auto">
                        <table class="w-full border-collapse text-left text-[14px] text-[#232930]">
                            <thead><tr class="bg-[#f4f4f4]">@foreach ($specTable['columns'] as $column)<th scope="col" class="border border-stone-200 px-3 py-2 font-semibold">{{ $column }}</th>@endforeach</tr></thead>
                            <tbody>
                                @foreach ($specTable['rows'] as $row)
                                    <tr>@foreach ($specTable['columns'] as $c => $column)@if ($c === 0)<th scope="row" class="border border-stone-200 px-3 py-2 font-semibold">{{ $row[0] ?? '' }}</th>@else<td class="border border-stone-200 px-3 py-2">{{ $row[$c] ?? '' }}</td>@endif @endforeach</tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if ($specTable['note'])<p class="mt-3 text-[13px] whitespace-pre-line text-[#646464]">{{ $specTable['note'] }}</p>@endif
                </section>
            @endforeach

            @if ($youtubeId)
                {{-- Video card: shown under the description and on its own tab. The YouTube player loads only when played. --}}
                <section x-show="tab === 'description' || tab === 'video'" class="mt-6 rounded-md bg-white p-4 shadow-[0_2px_4px_rgba(0,0,0,.08)] sm:px-6 sm:pt-8 sm:pb-6" aria-labelledby="video-heading">
                    <h2 id="video-heading" class="relative mb-6 inline-block pb-2 text-[15px] font-bold text-[#232930] after:absolute after:bottom-0 after:left-0 after:h-[3px] after:w-[60px] after:bg-accent">{{ __('Video') }}</h2>
                    <div class="h-[150px] w-full overflow-hidden bg-black sm:h-[300px] lg:h-[460px]" x-data="{ play: false }">
                        <button type="button" x-show="!play" x-on:click="play = true" class="group relative size-full" aria-label="{{ __('Play video') }}">
                            {{-- Small thumbnail first; on wide screens swap in the HD one if the video has it (YouTube returns a 120 px placeholder when not). --}}
                            <img src="https://i.ytimg.com/vi/{{ $youtubeId }}/hqdefault.jpg" alt="" loading="lazy" class="size-full object-cover"
                                 x-init="if (window.innerWidth >= 640) { const hd = new Image(); hd.onload = () => { if (hd.naturalWidth > 120) $el.src = hd.src }; hd.src = 'https://i.ytimg.com/vi/{{ $youtubeId }}/maxresdefault.jpg' }">
                            <span class="absolute top-1/2 left-1/2 h-[34px] w-12 -translate-x-1/2 -translate-y-1/2 lg:h-12 lg:w-[68px]" aria-hidden="true">
                                <svg viewBox="0 0 68 48" class="size-full"><path d="M66.5 7.7c-.8-2.9-2.5-5.4-5.4-6.2C55.8.1 34 0 34 0S12.2.1 6.9 1.6c-3 .7-4.6 3.2-5.4 6.1C.1 13 0 24 0 24s.1 11 1.5 16.3c.8 2.9 2.5 5.4 5.4 6.2C12.2 47.9 34 48 34 48s21.8-.1 27.1-1.6c3-.7 4.6-3.2 5.4-6.1C67.9 35 68 24 68 24s-.1-11-1.5-16.3z" class="fill-[#212121] opacity-80 transition group-hover:fill-[#f00] group-hover:opacity-100"/><path d="M45 24 27 14v20" fill="#fff"/></svg>
                            </span>
                        </button>
                        <template x-if="play">
                            <iframe class="size-full" src="https://www.youtube-nocookie.com/embed/{{ $youtubeId }}?autoplay=1&rel=0" title="{{ $product->name }}" allow="autoplay; encrypted-media; picture-in-picture; fullscreen" allowfullscreen></iframe>
                        </template>
                    </div>
                </section>
            @endif

            @if ($showReviews)
            <div id="reviews" x-show="tab === 'reviews'" x-cloak class="mt-6 scroll-mt-4">
                <livewire:storefront.product-reviews :product-id="$product->id" />
            </div>
            @endif

            @if ($showQuestions)
            <div id="questions" x-show="tab === 'questions'" x-cloak class="mt-6 scroll-mt-4">
                <livewire:storefront.product-questions :product-id="$product->id" />
            </div>
            @endif
        </div>

        @if ($related->isNotEmpty())
            <section class="mt-12" aria-labelledby="related-heading">
                <div class="flex items-end justify-between border-b border-stone-200 pb-4">
                    <h2 id="related-heading" class="text-[20px] font-bold text-[#232930]">{{ __('Related Products') }}</h2>
                    <a href="{{ $category ? route('categories.show', $category) : route('shop') }}" class="inline-flex items-center gap-1.5 text-[14px] font-semibold text-accent">{{ __('More Products') }} <x-icon name="arrow-right" class="size-4" /></a>
                </div>
                <x-carousel class="mt-5" :label="__('Related Products')">
                    @foreach ($related as $item)
                        <x-product-card :product="$item" class="w-[calc((100%-12px)/2)] shrink-0 snap-start sm:w-[calc((100%-32px)/3)] lg:w-[calc((100%-80px)/5)]" />
                    @endforeach
                </x-carousel>
            </section>
        @endif
    </div>
    </div>
</x-layouts.store>
