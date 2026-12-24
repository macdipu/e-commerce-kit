{{-- Home section "best_sellers" (App\Domain\Content\HomeLayout): the best seller large, the next ones in a list beside it --}}
@if ($topSelling->isNotEmpty())
    @php($rest = $topSelling->skip(1))
    <section class="shop-wrap pt-12 lg:pt-20" aria-labelledby="top-heading">
        <h2 id="top-heading" class="shop-h2">{{ \App\Domain\Content\HomeLayout::title('best_sellers') }}</h2>
        <div @class(['mt-6 grid gap-4 lg:mt-8 lg:gap-6', 'lg:grid-cols-[1.25fr_1fr]' => $rest->isNotEmpty()])>
            <x-product-card-wide :product="$topSelling->first()" :eager="$first" size="lead" />
            @if ($rest->isNotEmpty())
                <div @class(['grid content-stretch gap-4', 'lg:gap-5' => $rest->count() < 4])>
                    @foreach ($rest as $product)
                        <x-product-card-wide :product="$product" />
                    @endforeach
                </div>
            @endif
        </div>
    </section>
@endif
