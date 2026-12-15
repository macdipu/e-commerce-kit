{{-- Home section "category_rows" (App\Domain\Content\HomeLayout): one carousel per home-page category --}}
@foreach ($rows as $row)
    <section class="mx-auto max-w-[1512px] px-3 pt-8 lg:px-4" aria-labelledby="row-{{ $row['category']->id }}">
        @include('storefront.partials.section-head', ['id' => 'row-'.$row['category']->id, 'title' => $row['category']->name, 'href' => route('categories.show', $row['category'])])
        <x-carousel class="mt-7" gap="gap-5" :label="$row['category']->name">
            @foreach ($row['products'] as $product)
                <x-product-card :product="$product" class="w-[calc((100%-20px)/2)] shrink-0 snap-start sm:w-[calc((100%-40px)/3)] lg:w-[calc((100%-80px)/5)]" />
            @endforeach
        </x-carousel>
    </section>
@endforeach
