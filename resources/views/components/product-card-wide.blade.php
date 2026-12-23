{{-- "Top selling" card: picture on top on phones; from md up a 300px picture on the left and details on the right. --}}
@props(['product', 'eager' => false])
@php
    use App\Domain\Support\Money;
    [$min, $max, $old] = \App\Domain\Wholesale\Wholesale::onCard($product);
    $inStock = $product->inStock();
    $save = $old !== null ? $old - ($old === $product->compare_at_price ? $product->price : $min) : 0;
    $isBest = $product->sold_count >= \App\Http\Controllers\Storefront\CategoryController::BEST_SELLING_FROM;
@endphp
<article {{ $attributes->merge(['class' => 'relative flex flex-col overflow-hidden rounded-[8px] bg-white md:flex-row md:items-center']) }}>
    @if ($isBest)
        <span class="absolute top-0 right-0 z-10 inline-flex h-[23px] items-center gap-1 rounded-[2px_8px] bg-[#ff3f33] px-2 text-[12px] font-semibold text-white md:font-bold">
            <x-icon name="fire" class="size-3.5" /> {{ __('Best Selling') }}
        </span>
    @endif
    <a href="{{ $product->url() }}" class="mt-[5px] block aspect-square overflow-hidden rounded-[8px] md:mt-0 md:aspect-auto md:h-[300px] md:w-[300px] md:shrink-0" tabindex="-1" aria-hidden="true">
        @if ($product->primaryImage)
            <img src="{{ $product->primaryImage->url('card') }}" srcset="{{ $product->primaryImage->srcset() }}" sizes="(min-width: 768px) 300px, 45vw"
                 alt="{{ $product->name }}" width="480" height="480" loading="{{ $eager ? 'eager' : 'lazy' }}" decoding="async" class="size-full object-cover">
        @endif
    </a>
    <div class="flex min-w-0 flex-1 flex-col px-3 pt-[7px] pb-3 md:p-6">
        <h3 class="line-clamp-2 text-[14px] leading-[17px] font-semibold text-[#232930] md:text-[20px] md:leading-[26px]">
            <a href="{{ $product->url() }}" class="hover:text-accent">{{ $product->name }}</a>
        </h3>
        <p class="mt-2 flex flex-wrap items-baseline gap-x-1.5">
            <span class="text-[14px] font-bold text-accent md:text-[18px]">{{ Money::format($min) }}@if ($max > $min)<span class="text-xs font-medium"> +</span>@endif</span>
            @if ($save > 0)<span class="text-[14px] font-medium text-[#767a7a] line-through md:text-[18px]">{{ Money::format((int) $old) }}</span>@endif
        </p>
        @if ($save > 0)
            <span class="mt-1.5 w-fit rounded-full bg-[#bfdb38] px-1.5 text-[10px] leading-4 font-semibold text-[#232930] md:mt-2 md:px-2 md:text-[12px] md:leading-[22px]">{{ __('Save :amount', ['amount' => Money::format($save)]) }}</span>
        @endif
        <div class="mt-auto flex gap-[7px] pt-3 md:mt-[30px] md:pt-0">
            <button type="button" x-data x-on:click="hsQuickAdd({{ $product->id }})" @disabled(! $inStock)
                    class="inline-flex h-[30px] w-full items-center justify-center gap-1.5 rounded-[6px] border border-accent bg-white px-2 text-[12px] font-semibold text-accent transition hover:bg-accent-50 disabled:opacity-50 md:h-10 md:w-[132px] md:text-[14px]">
                <x-icon name="cart" class="size-4" /> {{ __('Add To Cart') }}
            </button>
            <button type="button" x-data x-on:click="hsQuickAdd({{ $product->id }}, true)" @disabled(! $inStock)
                    class="hidden h-10 w-[110px] items-center justify-center rounded-[6px] bg-accent px-2 text-[14px] font-semibold text-white transition hover:bg-accent-700 disabled:opacity-50 md:inline-flex">
                {{ __('Buy now') }}
            </button>
        </div>
    </div>
</article>
