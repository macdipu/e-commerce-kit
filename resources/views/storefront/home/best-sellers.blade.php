{{-- Home section "best_sellers" (App\Domain\Content\HomeLayout) --}}
@if ($topSelling->isNotEmpty())
    <section class="mx-auto max-w-[1512px] px-3 pt-8 lg:px-4" aria-labelledby="top-heading">
        <h2 id="top-heading" class="text-center text-[20px] leading-6 font-semibold text-[#232930] sm:text-[28px] sm:leading-[34px]">{{ \App\Domain\Content\HomeLayout::title('best_sellers') }}</h2>
        <div class="mt-4 grid grid-cols-2 gap-3 lg:mt-8 lg:gap-6">
            @foreach ($topSelling as $product)
                <x-product-card-wide :product="$product" :eager="$first && $loop->index < 2" />
            @endforeach
        </div>
    </section>
@endif
