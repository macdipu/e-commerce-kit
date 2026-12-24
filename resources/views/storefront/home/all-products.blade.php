{{-- Home section "all_products" (App\Domain\Content\HomeLayout): product grid with "Load more" --}}
@if ($more->isNotEmpty())
    <section class="shop-wrap pt-12 lg:pt-20" aria-labelledby="all-heading" x-data="{ shown: 10 }">
        @include('storefront.partials.section-head', ['id' => 'all-heading', 'title' => \App\Domain\Content\HomeLayout::title('all_products'), 'href' => route('shop')])
        <div class="mt-6 shop-shelf grid grid-cols-2 gap-x-4 gap-y-10 sm:grid-cols-3 lg:grid-cols-5 lg:gap-x-6 lg:gap-y-14">
            @foreach ($more as $product)
                <x-product-card :product="$product" x-show="{{ $loop->index }} < shown" />
            @endforeach
        </div>
        <div class="mt-10 text-center">
            @if ($more->count() > 10)
                <button type="button" x-show="shown < {{ $more->count() }}" x-on:click="shown += 10" class="shop-btn-line">{{ __('Load more') }}</button>
            @endif
            <a href="{{ route('shop') }}" @if ($more->count() > 10) x-show="shown >= {{ $more->count() }}" x-cloak @endif class="shop-btn-line">{{ __('View all items') }}</a>
        </div>
    </section>
@endif
