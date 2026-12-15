{{-- Home section "hero" (App\Domain\Content\HomeLayout): slider (+ side banner) when the shop has banners, otherwise a text hero --}}
@php($heroImage = settings('storefront.hero_image_path'))
@if ($heroBanners->isNotEmpty())
    <section class="mx-auto max-w-[1512px] px-2 pt-5 lg:px-4" aria-label="{{ __('Offers') }}">
        <div @class(['grid gap-5', 'lg:grid-cols-[2.04fr_1fr]' => $sideBanner])>
            <x-carousel :autoplay="7000" :dots="false" :dots-inside="true" :arrows="true" arrow-style="square" gap="gap-0" class="min-w-0 overflow-hidden rounded-lg bg-stone-200" :label="__('Offers')">
                @foreach ($heroBanners as $k => $banner)
                    <a href="{{ $banner->link ?: route('shop') }}" class="relative block w-full shrink-0 snap-start">
                        <img src="{{ $banner->url() }}" srcset="{{ $banner->srcset() }}" sizes="(min-width: 1280px) 980px, 100vw" alt="{{ $banner->title ?: settings('business.name') }}"
                             width="{{ $banner->width ?: 1600 }}" height="{{ $banner->height ?: 600 }}" class="aspect-[344/193] w-full object-cover lg:aspect-auto lg:h-[394px]" @if ($k === 0 && $first) fetchpriority="high" @else loading="lazy" @endif>
                        @if ($banner->title || $banner->button_text)
                            <span class="absolute inset-0 flex items-center bg-gradient-to-r from-black/60 via-black/25 to-transparent p-5 sm:p-10 lg:p-14">
                                <span class="max-w-md text-white">
                                    @if ($banner->title)<span class="block text-xl leading-tight font-bold sm:text-3xl lg:text-[40px]">{{ $banner->title }}</span>@endif
                                    @if ($banner->subtitle)<span class="mt-2 block text-sm sm:text-lg">{{ $banner->subtitle }}</span>@endif
                                    @if ($banner->button_text)<span class="mt-4 inline-flex rounded-full bg-accent px-5 py-2 text-sm font-bold text-white shadow sm:px-7 sm:py-3 sm:text-lg">{{ $banner->button_text }}</span>@endif
                                </span>
                            </span>
                        @endif
                    </a>
                @endforeach
            </x-carousel>
            @if ($sideBanner)
                <a href="{{ $sideBanner->link ?: route('shop') }}" class="relative hidden overflow-hidden rounded-lg bg-stone-200 lg:block">
                    <img src="{{ $sideBanner->url() }}" alt="{{ $sideBanner->title ?: __('Offer') }}" width="{{ $sideBanner->width ?: 800 }}" height="{{ $sideBanner->height ?: 660 }}" class="h-[394px] w-full object-cover" @if ($first) fetchpriority="high" @else loading="lazy" @endif>
                    @if ($sideBanner->title)
                        <span class="absolute inset-x-0 top-0 bg-gradient-to-b from-black/55 to-transparent p-6 text-center text-white">
                            <span class="block text-2xl leading-tight font-bold">{{ $sideBanner->title }}</span>
                            @if ($sideBanner->subtitle)<span class="mt-1 block text-sm">{{ $sideBanner->subtitle }}</span>@endif
                        </span>
                    @endif
                </a>
            @endif
        </div>
    </section>
@else
    <section class="mx-auto max-w-[1512px] px-4 pt-5">
        <div class="grid items-center gap-8 rounded-md bg-white px-6 py-10 sm:px-10 lg:grid-cols-2 lg:py-14">
            <div>
                <p class="text-3xl leading-tight font-bold text-[#232930] sm:text-4xl">{{ settings('storefront.hero_title') ?: settings('business.name') }}</p>
                <p class="mt-4 max-w-lg text-base text-[#646464] sm:text-lg">{{ settings('storefront.hero_subtitle') }}</p>
                <a href="{{ route('shop') }}" class="mt-7 inline-flex rounded-md bg-accent px-6 py-3 font-semibold text-white hover:bg-accent-700">{{ settings('storefront.hero_cta') ?: __('Shop now') }}</a>
            </div>
            @if ($heroImage)
                <img src="{{ Storage::disk(config('hellosquare.media_disk'))->url($heroImage) }}" alt="" class="w-full rounded-md object-cover" @if ($first) fetchpriority="high" @else loading="lazy" @endif>
            @endif
        </div>
    </section>
@endif
