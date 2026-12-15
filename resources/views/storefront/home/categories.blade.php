{{-- Home section "categories" (App\Domain\Content\HomeLayout) --}}
@if ($categories->isNotEmpty())
    @php($title = \App\Domain\Content\HomeLayout::title('categories'))
    <section class="mx-auto max-w-[1512px] px-3 pt-4 lg:px-4 lg:pt-4" aria-labelledby="cat-heading">
        <h2 id="cat-heading" class="text-center text-[18px] leading-[22px] font-medium text-[#232930] sm:text-[22px] sm:leading-[26px]">{{ $title }}</h2>
        <x-carousel :arrows="true" :dots="false" :autoplay="3000" step="item" gap="gap-4 sm:gap-6 lg:gap-[46px]" class="mt-[15px] px-0.5 lg:mt-[33px] lg:px-0" :label="$title">
            @foreach ($categories as $category)
                <a href="{{ route('categories.show', $category) }}" class="group w-[calc((100%-32px)/3)] shrink-0 snap-start text-center sm:w-[calc((100%-5*24px)/6)] lg:w-[calc((100%-7*46px)/8)]">
                    <span class="mx-auto grid aspect-square w-full max-w-[142px] place-items-center overflow-hidden rounded-[20px] bg-white p-2 transition group-hover:shadow-md sm:p-4">
                        @if ($category->image_path)
                            <img src="{{ $category->imageUrl() }}" alt="" width="110" height="110" loading="lazy" class="size-full object-contain">
                        @else
                            <span class="text-3xl font-bold text-accent">{{ mb_substr($category->name, 0, 1) }}</span>
                        @endif
                    </span>
                    <span class="mt-2.5 block truncate text-[16px] leading-[21px] font-medium text-[#232930] group-hover:text-accent">{{ $category->name }}</span>
                </a>
            @endforeach
        </x-carousel>
    </section>
@endif
