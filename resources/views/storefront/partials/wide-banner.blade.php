{{-- Full-width promotional banner between home sections. --}}
<section class="mx-auto max-w-[1512px] px-3 pt-8 lg:px-4 lg:pt-14" aria-label="{{ $banner->title ?: __('Offer') }}">
    <a href="{{ $banner->link ?: route('shop') }}" class="group relative block overflow-hidden rounded-md bg-stone-200">
        <img src="{{ $banner->url() }}" srcset="{{ $banner->srcset() }}" sizes="(min-width: 1280px) 1480px, 100vw" alt="{{ $banner->title ?: __('Offer') }}" loading="lazy"
             width="{{ $banner->width ?: 1600 }}" height="{{ $banner->height ?: 600 }}" class="aspect-[16/7] w-full object-cover transition duration-500 group-hover:scale-[1.01] lg:aspect-[1484/430]">
        @if ($banner->title)
            <span class="absolute inset-0 flex items-center bg-gradient-to-r from-black/55 via-black/15 to-transparent p-6 sm:p-12 lg:p-20">
                <span class="max-w-lg text-white">
                    <span class="block text-2xl leading-tight font-bold sm:text-4xl lg:text-5xl">{{ $banner->title }}</span>
                    @if ($banner->subtitle)<span class="mt-3 block text-sm sm:text-xl">{{ $banner->subtitle }}</span>@endif
                    @if ($banner->button_text)<span class="mt-5 inline-flex rounded-full bg-accent px-6 py-2.5 text-sm font-bold sm:text-base">{{ $banner->button_text }}</span>@endif
                </span>
            </span>
        @endif
    </a>
</section>
