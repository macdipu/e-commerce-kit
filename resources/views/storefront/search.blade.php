<x-layouts.store :title="$q !== '' ? __('Search: :q', ['q' => $q]) : __('Search')" noindex>
    @if ($q !== '')<x-tracking.event name="Search" :data="['search_term' => $q]" />@endif
    <div class="mx-auto max-w-7xl px-4 py-8 sm:px-6">
        <form action="{{ route('search') }}" method="get" role="search" class="mx-auto mb-8 flex max-w-xl gap-2">
            <label for="q-page" class="sr-only">{{ __('Search products') }}</label>
            <input id="q-page" name="q" type="search" value="{{ $q }}" placeholder="{{ __('Search for products…') }}" class="hs-input rounded-full" autofocus>
            <button type="submit" class="hs-btn-primary rounded-full px-5">{{ __('Search') }}</button>
        </form>

        @if ($q === '')
            <p class="text-center text-stone-500">{{ __('Type a product name to search.') }}</p>
        @elseif ($products->isEmpty() && $filters->active() === 0)
            <div class="py-12 text-center">
                <p class="text-lg font-semibold text-stone-800">{{ __('No products found for “:q”.', ['q' => $q]) }}</p>
                <p class="mt-2 text-stone-500">{{ __('Try a shorter word, or browse all products.') }}</p>
                <a href="{{ route('shop') }}" class="hs-btn-primary mt-6">{{ __('All products') }}</a>
            </div>
        @else
            <h1 class="mb-5 text-xl font-bold text-stone-900">{{ trans_choice(':count result for “:q”|:count results for “:q”', $products->total(), ['count' => $products->total(), 'q' => $q]) }}</h1>
            <form method="get" x-data="{ filters: false }" x-ref="f" class="grid items-start gap-5 lg:grid-cols-[290px_1fr]">
                <input type="hidden" name="q" value="{{ $q }}">
                @include('storefront.partials.filters', ['children' => collect(), 'clearUrl' => route('search', ['q' => $q])])
                <div class="min-w-0">
                    <button type="button" x-on:click="filters = true" class="mb-4 inline-flex h-10 items-center gap-1.5 rounded-[4px] border border-stone-200 px-3 text-[13px] text-[#444] lg:hidden"><x-icon name="more" class="size-4" />{{ __('Filters') }}@if ($filters->active()) ({{ $filters->active() }})@endif</button>
                    @if ($products->isEmpty())
                        <p class="rounded-md bg-white py-20 text-center text-[#646464]">{{ __('No products match these filters.') }}</p>
                    @else
                        @php $hsCols = (int) settings('storefront.cards_per_row', 4); @endphp
                        <div @class(['grid grid-cols-2 gap-3 sm:grid-cols-3 sm:gap-4 lg:gap-[18px]', 'xl:grid-cols-3' => $hsCols === 3, 'xl:grid-cols-4' => $hsCols === 4, 'xl:grid-cols-5' => $hsCols === 5])>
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
