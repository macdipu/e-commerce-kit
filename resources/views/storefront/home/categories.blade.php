{{-- Home section "categories" (App\Domain\Content\HomeLayout): a full band in the shop's own colour --}}
@if ($categories->isNotEmpty())
    @php($title = \App\Domain\Content\HomeLayout::title('categories'))
    <section @class(['shop-band bg-brand text-on-brand', 'mt-12 lg:mt-20' => ! $first]) aria-labelledby="cat-heading">
        <div class="shop-wrap py-9 lg:py-14">
            <h2 id="cat-heading" class="shop-h2 text-on-brand!">{{ $title }}</h2>
            <x-carousel :arrows="true" :dots="false" step="item" gap="gap-4 lg:gap-6" class="mt-6 lg:mt-8" :label="$title">
                @foreach ($categories as $category)
                    <a href="{{ route('categories.show', $category) }}" class="group w-[92px] shrink-0 snap-start text-center lg:w-[calc((100%-7*24px)/8)]">
                        <span class="grid aspect-square w-full place-items-center overflow-hidden rounded-full bg-white p-4 transition duration-300 group-hover:scale-[1.04] lg:p-6">
                            @if ($category->image_path)
                                <img src="{{ $category->imageUrl() }}" alt="" width="110" height="110" loading="lazy" class="size-full object-contain">
                            @else
                                <span class="text-3xl font-bold text-ink">{{ mb_substr($category->name, 0, 1) }}</span>
                            @endif
                        </span>
                        <span class="mt-3 block text-[14px] leading-snug font-semibold group-hover:underline lg:text-[16px]">{{ $category->name }}</span>
                    </a>
                @endforeach
            </x-carousel>
        </div>
    </section>
@endif
