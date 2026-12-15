{{-- Home section "all_products" (App\Domain\Content\HomeLayout): product grid with "Load more" --}}
@if ($more->isNotEmpty())
    <section class="mx-auto max-w-[1512px] px-3 pt-8 lg:px-4" aria-labelledby="all-heading" x-data="{ shown: 10 }">
        @include('storefront.partials.section-head', ['id' => 'all-heading', 'title' => \App\Domain\Content\HomeLayout::title('all_products'), 'href' => route('shop')])
        <div class="mt-7 grid grid-cols-2 gap-3 sm:grid-cols-3 sm:gap-4 lg:grid-cols-5 lg:gap-5">
            @foreach ($more as $product)
                <x-product-card :product="$product" x-show="{{ $loop->index }} < shown" />
            @endforeach
        </div>
        <div class="mt-8 text-center">
            @if ($more->count() > 10)
                <button type="button" x-show="shown < {{ $more->count() }}" x-on:click="shown += 10" class="inline-flex h-11 items-center rounded-full border-2 border-accent px-7 text-[14px] font-semibold text-accent uppercase hover:bg-accent hover:text-white">{{ __('Load more') }}</button>
            @endif
            <a href="{{ route('shop') }}" @if ($more->count() > 10) x-show="shown >= {{ $more->count() }}" x-cloak @endif class="inline-flex h-11 items-center rounded-full border-2 border-accent px-7 text-[14px] font-semibold text-accent uppercase hover:bg-accent hover:text-white">{{ __('View all items') }}</a>
        </div>
    </section>
@endif
