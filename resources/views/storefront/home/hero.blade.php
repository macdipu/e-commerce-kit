{{-- Home section "hero" (App\Domain\Content\HomeLayout): slider (+ side banner) when the shop has banners, otherwise a text hero --}}
@php($heroImage = settings('storefront.hero_image_path'))
@if ($heroBanners->isNotEmpty())
    <section class="shop-band" aria-label="{{ __('Offers') }}">
        <div class="flex flex-col-reverse lg:flex-col">
        {{-- What the shop stands for, painted large on the accent colour; the banners keep their own shape. --}}
        <div class="bg-accent text-on-accent">
            <div class="shop-wrap flex flex-col gap-6 py-9 lg:flex-row lg:items-end lg:justify-between lg:gap-12 lg:pt-20 lg:pb-12">
                <p class="max-w-[14ch] font-sign text-[52px] leading-[0.92] font-extrabold tracking-[-0.03em] text-balance sm:text-[76px] lg:max-w-[16ch] xl:text-[104px]">{{ settings('storefront.hero_title') ?: settings('business.name') }}</p>
                <div class="lg:max-w-[340px] lg:pb-3">
                    @if ($heroText = settings('storefront.hero_subtitle') ?: settings('business.tagline'))<p class="text-[17px] leading-snug font-medium lg:text-[19px]">{{ $heroText }}</p>@endif
                    <a href="{{ route('shop') }}" class="shop-btn-brand mt-6 h-14! px-8! text-[17px]!">{{ settings('storefront.hero_cta') ?: __('Shop now') }}</a>
                </div>
            </div>
        </div>
        <div @class(['grid', 'lg:grid-cols-[2.04fr_1fr]' => $sideBanner])>
            <x-carousel :autoplay="7000" :dots="false" :dots-inside="true" :arrows="true" arrow-style="square" gap="gap-0" class="min-w-0 overflow-hidden bg-wash" :label="__('Offers')">
                @foreach ($heroBanners as $k => $banner)
                    <a href="{{ $banner->link ?: route('shop') }}" class="relative block w-full shrink-0 snap-start">
                        <img src="{{ $banner->url() }}" srcset="{{ $banner->srcset() }}" sizes="(min-width: 1280px) 980px, 100vw" alt="{{ $banner->title ?: settings('business.name') }}"
                             width="{{ $banner->width ?: 1600 }}" height="{{ $banner->height ?: 600 }}" class="aspect-[344/193] w-full object-cover lg:aspect-auto lg:h-[clamp(380px,30vw,560px)]" @if ($k === 0 && $first) fetchpriority="high" @else loading="lazy" @endif>
                        @if ($banner->title || $banner->button_text)
                            <span class="absolute inset-0 flex items-center bg-gradient-to-r from-black/60 via-black/25 to-transparent p-6 sm:p-12">
                                <span class="max-w-md text-white">
                                    @if ($banner->title)<span class="block font-sign text-[34px] leading-none font-extrabold tracking-[-0.02em] sm:text-5xl">{{ $banner->title }}</span>@endif
                                    @if ($banner->subtitle)<span class="mt-2 block text-sm sm:text-lg">{{ $banner->subtitle }}</span>@endif
                                    @if ($banner->button_text)<span class="shop-btn mt-5">{{ $banner->button_text }}</span>@endif
                                </span>
                            </span>
                        @endif
                    </a>
                @endforeach
            </x-carousel>
            @if ($sideBanner)
                <a href="{{ $sideBanner->link ?: route('shop') }}" class="relative hidden overflow-hidden bg-wash lg:block">
                    <img src="{{ $sideBanner->url() }}" alt="{{ $sideBanner->title ?: __('Offer') }}" width="{{ $sideBanner->width ?: 800 }}" height="{{ $sideBanner->height ?: 660 }}" class="absolute inset-0 size-full object-cover" @if ($first) fetchpriority="high" @else loading="lazy" @endif>
                    @if ($sideBanner->title)
                        <span class="absolute inset-x-0 top-0 bg-gradient-to-b from-black/55 to-transparent p-6 text-center text-white">
                            <span class="block text-2xl leading-tight font-bold">{{ $sideBanner->title }}</span>
                            @if ($sideBanner->subtitle)<span class="mt-1 block text-sm">{{ $sideBanner->subtitle }}</span>@endif
                        </span>
                    @endif
                </a>
            @endif
        </div>
        </div>
    </section>
@else
    <section class="shop-band bg-accent text-on-accent">
        <div class="shop-wrap grid items-center gap-10 py-14 lg:grid-cols-2 lg:py-28">
            <div>
                <p class="font-sign text-[56px] leading-[0.92] font-extrabold tracking-[-0.03em] sm:text-[92px]">{{ settings('storefront.hero_title') ?: settings('business.name') }}</p>
                <p class="mt-4 max-w-lg text-[17px] opacity-85 sm:text-[19px]">{{ settings('storefront.hero_subtitle') }}</p>
                <a href="{{ route('shop') }}" class="shop-btn-brand mt-8 h-14! px-8! text-[17px]!">{{ settings('storefront.hero_cta') ?: __('Shop now') }}</a>
            </div>
            @if ($heroImage)
                <img src="{{ Storage::disk(config('ecom.media_disk'))->url($heroImage) }}" alt="" class="w-full rounded-3xl object-cover" @if ($first) fetchpriority="high" @else loading="lazy" @endif>
            @endif
        </div>
    </section>
@endif
