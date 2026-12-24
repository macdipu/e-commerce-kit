{{-- Home section "category_rows" (App\Domain\Content\HomeLayout): a coloured title tile, then the products of the category --}}
@foreach ($rows as $row)
    @php($rowCategory = $row['category'])
    <section class="shop-wrap grid gap-5 pt-12 lg:grid-cols-[250px_minmax(0,1fr)] lg:gap-6 lg:pt-16" aria-labelledby="row-{{ $rowCategory->id }}">
        <a href="{{ route('categories.show', $rowCategory) }}" @class(['group/tile relative flex items-center justify-between gap-4 overflow-hidden rounded-3xl p-5 lg:flex-col lg:items-start lg:p-7', 'bg-brand-100' => $loop->odd, 'bg-accent/20' => $loop->even])>
            <span class="relative z-10 min-w-0">
                <span role="heading" aria-level="2" id="row-{{ $rowCategory->id }}" class="block font-sign text-[32px] leading-[0.95] font-extrabold tracking-[-0.025em] text-ink lg:text-[46px]">{{ $rowCategory->name }}</span>
                <span class="mt-2 inline-flex items-center gap-1.5 text-[15px] font-semibold text-ink lg:mt-4">{{ __('View all items') }} <x-icon name="arrow-right" class="size-4 transition-transform group-hover/tile:translate-x-1" /></span>
            </span>
            @if ($rowCategory->image_path)<img src="{{ $rowCategory->imageUrl() }}" alt="" width="180" height="180" loading="lazy" class="size-20 shrink-0 object-contain lg:mt-auto lg:size-40 lg:self-end">@endif
        </a>
        <x-carousel :arrows="true" :dots="false" gap="gap-4 lg:gap-6" class="min-w-0" :label="$rowCategory->name">
            @foreach ($row['products'] as $product)
                <x-product-card :product="$product" class="w-[calc((100%-16px)/2)] shrink-0 snap-start sm:w-[calc((100%-32px)/3)] lg:w-[calc((100%-72px)/4)]" />
            @endforeach
        </x-carousel>
    </section>
@endforeach
