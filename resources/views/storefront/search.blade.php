<x-layouts.store :title="$q !== '' ? __('Search: :q', ['q' => $q]) : __('Search')" noindex>
    @if ($q !== '')<x-tracking.event name="Search" :data="['search_term' => $q]" />@endif
    <div class="shop-wrap py-8 lg:py-12">
        <form action="{{ route('search') }}" method="get" role="search" class="mx-auto mb-8 flex max-w-xl gap-2">
            <label for="q-page" class="sr-only">{{ __('Search products') }}</label>
            <input id="q-page" name="q" type="search" value="{{ $q }}" placeholder="{{ __('Search for products…') }}" class="hs-input rounded-full" autofocus>
            <button type="submit" class="hs-btn-primary rounded-full px-5">{{ __('Search') }}</button>
        </form>

        @if ($q === '')
            <p class="text-center text-muted">{{ __('Type a product name to search.') }}</p>
        @elseif ($products->isEmpty() && $filters->active() === 0)
            <div class="py-12 text-center">
                <p class="text-lg font-semibold text-ink">{{ __('No products found for “:q”.', ['q' => $q]) }}</p>
                <p class="mt-2 text-muted">{{ __('Try a shorter word, or browse all products.') }}</p>
                <a href="{{ route('shop') }}" class="hs-btn-primary mt-6">{{ __('All products') }}</a>
            </div>
        @else
            <h1 class="shop-h2 mb-6">{{ trans_choice(':count result for “:q”|:count results for “:q”', $products->total(), ['count' => $products->total(), 'q' => $q]) }}</h1>
            <form method="get" x-data="{ filters: false }" x-ref="f" class="grid items-start gap-10 lg:grid-cols-[240px_1fr]">
                <input type="hidden" name="q" value="{{ $q }}">
                @include('storefront.partials.filters', ['children' => collect(), 'clearUrl' => route('search', ['q' => $q])])
                <div class="min-w-0">
                    <button type="button" x-on:click="filters = true" class="mb-5 inline-flex h-11 items-center gap-2 rounded-full border border-stone-300 px-4 text-[14px] font-semibold text-ink lg:hidden"><x-icon name="filter" class="size-[18px]" />{{ __('Filters') }}@if ($filters->active()) ({{ $filters->active() }})@endif</button>
                    @if ($products->isEmpty())
                        <p class="rounded-3xl bg-wash py-20 text-center text-muted">{{ __('No products match these filters.') }}</p>
                    @else
                        @php $hsCols = (int) settings('storefront.cards_per_row', 4); @endphp
                        <div @class(['shop-shelf grid grid-cols-2 gap-x-4 gap-y-10 sm:grid-cols-3 lg:gap-x-6 lg:gap-y-14', 'xl:grid-cols-3' => $hsCols === 3, 'xl:grid-cols-4' => $hsCols === 4, 'xl:grid-cols-5' => $hsCols === 5])>
                            @foreach ($products as $product)
                                <x-product-card :product="$product" />
                            @endforeach
                        </div>
                        <div class="mt-8">{{ $products->links() }}</div>
                    @endif
                </div>
            </form>
        @endif
    </div>
</x-layouts.store>
