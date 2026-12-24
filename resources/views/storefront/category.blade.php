@php
    $title = $category?->seo_title ?: $category?->name ?? (! empty($offers) ? __('Offer Zone') : __('All products'));
    $sorts = ['popular' => __('Default Sorting'), 'newest' => __('Newest'), 'price_asc' => __('Price: low to high'), 'price_desc' => __('Price: high to low')];
@endphp
<x-layouts.store :title="$title" :description="$category?->seo_description ?: $category?->description" :canonical="$category ? route('categories.show', $category) : route('shop')">
    @if ($products->count() > 0 && (int) request('page', 1) === 1)
        <x-tracking.event name="ViewCategory" :data="[
            'category' => $title,
            'items' => collect($products->items())->take(10)->map(fn ($p) => \App\Domain\Tracking\Tracking::item(\App\Domain\Tracking\Tracking::itemIdFor($p), $p->name, $p->price))->values()->all(),
        ]" />
    @endif
    <x-slot:head>
        @if ($category)
            <script type="application/ld+json">{!! json_encode([
                "\x40context" => 'https://schema.org', '@type' => 'BreadcrumbList',
                'itemListElement' => array_values(array_filter([
                    ['@type' => 'ListItem', 'position' => 1, 'name' => __('Home'), 'item' => route('home')],
                    $category->parent ? ['@type' => 'ListItem', 'position' => 2, 'name' => $category->parent->name, 'item' => route('categories.show', $category->parent)] : null,
                    ['@type' => 'ListItem', 'position' => $category->parent ? 3 : 2, 'name' => $category->name, 'item' => route('categories.show', $category)],
                ])),
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
        @endif
    </x-slot:head>

    @php
        $heading = $category?->name ?? (! empty($offers) ? __('Offer Zone') : __('All products'));
        $active = $filters->active();
    @endphp
    <div class="pb-8">
    {{-- Title band: where you are, and the smaller categories inside this one --}}
    <div class="mb-8 bg-brand-100 lg:mb-12">
        <div class="shop-wrap flex items-center justify-between gap-6 py-7 lg:py-12">
            <div class="min-w-0">
                <nav aria-label="{{ __('Breadcrumb') }}" class="text-[13px] text-ink-2">
                <ol class="flex flex-wrap items-center gap-1.5">
                    <li><a href="{{ route('home') }}" class="hover:text-accent-ink">{{ __('Home') }}</a></li>
                    @if ($category?->parent)
                        <li aria-hidden="true"><x-icon name="chevron-right" class="size-3" /></li>
                        <li><a href="{{ route('categories.show', $category->parent) }}" class="hover:text-accent-ink">{{ $category->parent->name }}</a></li>
                    @endif
                    <li aria-hidden="true"><x-icon name="chevron-right" class="size-3" /></li>
                    <li aria-current="page" class="text-ink">{{ $heading }}</li>
                </ol>
            </nav>
                <h1 class="mt-3 font-sign font-extrabold tracking-[-0.025em] text-ink text-[44px] leading-[0.95] sm:text-[76px]">{{ $heading }}</h1>
                @if (($children ?? collect())->isNotEmpty() && $category)
                    <div class="mt-5 flex flex-wrap gap-2">
                        @foreach ($children as $child)
                            <a href="{{ route('categories.show', $child) }}" class="inline-flex h-11 items-center rounded-full bg-white px-4 text-[15px] font-medium text-ink hover:underline">{{ $child->name }}</a>
                        @endforeach
                    </div>
                @endif
            </div>
            @if ($category?->image_path)<img src="{{ $category->imageUrl() }}" alt="" width="180" height="180" class="size-24 shrink-0 object-contain sm:size-36 lg:size-44">@endif
        </div>
    </div>
    <div class="shop-wrap">
        <form method="get" x-data="{ filters: false }" class="grid items-start gap-10 lg:grid-cols-[240px_1fr]" x-ref="f">
            @if (! empty($offers))<input type="hidden" name="offers" value="1">@endif
            @include('storefront.partials.filters', ['clearUrl' => url()->current().(! empty($offers) ? '?offers=1' : '')])

            {{-- Sort bar + grid --}}
            <div class="min-w-0">
                <div class="flex items-center justify-between gap-3">
                    <div class="flex items-center gap-2.5">
                        <button type="button" x-on:click="filters = true" class="inline-flex h-11 items-center gap-2 rounded-full border border-stone-300 px-4 text-[14px] font-semibold text-ink lg:hidden"><x-icon name="filter" class="size-[18px]" />{{ __('Filters') }}@if ($active) ({{ $active }})@endif</button>
                        <label for="sort" class="hidden text-[14px] text-muted sm:inline">{{ __('Sort By') }} :</label>
                        <select id="sort" name="sort" onchange="this.form.submit()" class="h-11 max-w-[200px] rounded-full border border-stone-300 bg-white pr-8 pl-4 text-[14px] text-ink focus:border-ink focus:outline-none sm:max-w-none">
                            @foreach ($sorts as $key => $label)<option value="{{ $key }}" @selected($sort === $key)>{{ $label }}</option>@endforeach
                        </select>
                    </div>
                    <div class="flex items-center gap-3">
                        <span class="hidden text-[14px] text-muted md:inline">{{ trans_choice(':count product|:count products', $products->total(), ['count' => $products->total()]) }}</span>
                        <label for="per_page" class="sr-only">{{ __('Products per page') }}</label>
                        <select id="per_page" name="per_page" onchange="this.form.submit()" class="hidden h-11 rounded-full border border-stone-300 bg-white pr-8 pl-4 text-[14px] text-ink focus:border-ink focus:outline-none sm:block">
                            @foreach (\App\Http\Controllers\Storefront\CategoryController::PER_PAGE as $n)<option value="{{ $n }}" @selected($perPage === $n)>{{ $n === 24 ? __('Default') : $n }}</option>@endforeach
                        </select>
                    </div>
                </div>

                @if ($products->isEmpty())
                    <p class="mt-6 rounded-3xl bg-wash py-20 text-center text-muted">{{ __('No products match these filters.') }}</p>
                @else
                    @php $hsCols = (int) settings('storefront.cards_per_row', 4); @endphp
                    <div @class(['mt-6 shop-shelf grid grid-cols-2 gap-x-4 gap-y-10 sm:grid-cols-3 lg:gap-x-6 lg:gap-y-14', 'xl:grid-cols-3' => $hsCols === 3, 'xl:grid-cols-4' => $hsCols === 4, 'xl:grid-cols-5' => $hsCols === 5])>
                        @foreach ($products as $product)
                            <x-product-card :product="$product" :eager="$loop->index < 2" />
                        @endforeach
                    </div>
                    <div class="mt-8">{{ $products->links() }}</div>
                @endif
            </div>
        </form>
    </div>
    </div>
</x-layouts.store>
