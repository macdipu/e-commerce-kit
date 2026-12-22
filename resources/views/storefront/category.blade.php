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
    <div class="bg-[#f4f4f4] pb-14">
    <div class="mx-auto max-w-[1512px] px-4">
        <div class="flex flex-wrap items-center justify-between gap-2 py-4">
            <h1 class="text-[22px] font-medium text-[#232930] sm:text-[26px]">{{ $heading }}</h1>
            <nav aria-label="{{ __('Breadcrumb') }}" class="text-[13px] text-[#444]">
                <ol class="flex flex-wrap items-center gap-1.5">
                    <li><a href="{{ route('home') }}" class="hover:text-accent">{{ __('Home') }}</a></li>
                    @if ($category?->parent)
                        <li aria-hidden="true"><x-icon name="chevron-right" class="size-3" /></li>
                        <li><a href="{{ route('categories.show', $category->parent) }}" class="hover:text-accent">{{ $category->parent->name }}</a></li>
                    @endif
                    <li aria-hidden="true"><x-icon name="chevron-right" class="size-3" /></li>
                    <li aria-current="page" class="text-[#232930]">{{ $heading }}</li>
                </ol>
            </nav>
        </div>

        <form method="get" x-data="{ filters: false }" class="grid items-start gap-5 lg:grid-cols-[290px_1fr]" x-ref="f">
            @if (! empty($offers))<input type="hidden" name="offers" value="1">@endif
            @include('storefront.partials.filters', ['clearUrl' => url()->current().(! empty($offers) ? '?offers=1' : '')])

            {{-- Sort bar + grid --}}
            <div class="min-w-0">
                <div class="flex items-center justify-between gap-2 rounded-md bg-white px-2.5 py-2.5 shadow-[0_1px_4px_rgba(0,0,0,.05)] sm:gap-3 sm:px-3 sm:py-3">
                    <div class="flex items-center gap-2.5">
                        <button type="button" x-on:click="filters = true" class="inline-flex h-10 items-center gap-1.5 rounded-[4px] border border-stone-200 px-3 text-[13px] text-[#444] lg:hidden"><x-icon name="more" class="size-4" />{{ __('Filters') }}@if ($active) ({{ $active }})@endif</button>
                        <label for="sort" class="hidden text-[14px] font-semibold text-[#232930] sm:inline">{{ __('Sort By') }} :</label>
                        <select id="sort" name="sort" onchange="this.form.submit()" class="h-10 max-w-[150px] rounded-[4px] border sm:max-w-none border-stone-200 bg-white pr-8 pl-2.5 text-[13px] text-[#444] focus:border-accent focus:outline-none">
                            @foreach ($sorts as $key => $label)<option value="{{ $key }}" @selected($sort === $key)>{{ $label }}</option>@endforeach
                        </select>
                    </div>
                    <div class="flex items-center gap-3">
                        <span class="hidden text-[13px] text-[#888] md:inline">{{ trans_choice(':count product|:count products', $products->total(), ['count' => $products->total()]) }}</span>
                        <label for="per_page" class="sr-only">{{ __('Products per page') }}</label>
                        <select id="per_page" name="per_page" onchange="this.form.submit()" class="hidden h-10 rounded-[4px] sm:block border border-stone-200 bg-white pr-8 pl-2.5 text-[13px] text-accent focus:border-accent focus:outline-none">
                            @foreach (\App\Http\Controllers\Storefront\CategoryController::PER_PAGE as $n)<option value="{{ $n }}" @selected($perPage === $n)>{{ $n === 24 ? __('Default') : $n }}</option>@endforeach
                        </select>
                    </div>
                </div>

                @if ($products->isEmpty())
                    <p class="mt-5 rounded-md bg-white py-20 text-center text-[#646464]">{{ __('No products match these filters.') }}</p>
                @else
                    @php $hsCols = (int) settings('storefront.cards_per_row', 4); @endphp
                    <div @class(['mt-6 grid grid-cols-2 gap-3 sm:grid-cols-3 sm:gap-4 lg:gap-[18px]', 'xl:grid-cols-3' => $hsCols === 3, 'xl:grid-cols-4' => $hsCols === 4, 'xl:grid-cols-5' => $hsCols === 5])>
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
