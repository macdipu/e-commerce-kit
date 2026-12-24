{{-- "Top selling" card: picture on top on phones; from md up a 300px picture on the left and details on the right. --}}
@props(['product', 'eager' => false, 'size' => 'row'])
@php
    use App\Domain\Support\Money;
    [$min, $max, $old] = \App\Domain\Wholesale\Wholesale::onCard($product);
    $inStock = $product->inStock();
    $save = $old !== null ? $old - ($old === $product->compare_at_price ? $product->price : $min) : 0;
    $isBest = $product->sold_count >= \App\Http\Controllers\Storefront\CategoryController::BEST_SELLING_FROM;
@endphp
@if ($size === 'lead')
{{-- The number one: a large photo with a white label over it. --}}
<article {{ $attributes->merge(['class' => 'group relative flex min-h-full flex-col overflow-hidden rounded-3xl bg-wash']) }}>
    @if ($isBest)<x-best-badge class="h-9! rounded-tr-3xl! pr-4! text-[14px]!" />@endif
    <a href="{{ $product->url() }}" class="block aspect-[5/4] overflow-hidden lg:absolute lg:inset-0 lg:aspect-auto" tabindex="-1" aria-hidden="true">
        @if ($product->primaryImage)
            <img src="{{ $product->primaryImage->url('large') }}" srcset="{{ $product->primaryImage->srcset() }}" sizes="(min-width: 1024px) 720px, 100vw"
                 alt="{{ $product->name }}" width="1200" height="1200" loading="{{ $eager ? 'eager' : 'lazy' }}" decoding="async" class="size-full object-cover transition duration-700 group-hover:scale-[1.03]">
        @endif
    </a>
    <div class="relative mt-auto flex flex-wrap items-end justify-between gap-4 bg-white p-5 max-lg:border max-lg:border-t-0 max-lg:border-line max-lg:rounded-b-3xl lg:mx-5 lg:mb-5 lg:rounded-2xl lg:p-6">
        <div class="min-w-0 flex-1 basis-52">
            <h3 class="font-sign text-[28px] leading-none font-extrabold tracking-[-0.02em] text-ink lg:text-[40px]"><a href="{{ $product->url() }}" class="hover:underline">{{ $product->name }}</a></h3>
            <p class="mt-1.5 flex flex-wrap items-baseline gap-x-2.5">
                <span class="font-sign text-[26px] leading-tight font-extrabold text-ink">{{ Money::format($min) }}@if ($max > $min)<span class="text-base font-medium"> +</span>@endif</span>
                @if ($save > 0)<span class="text-[16px] text-muted line-through">{{ Money::format((int) $old) }}</span><span class="text-[15px] font-semibold text-accent-ink">{{ __('Save :amount', ['amount' => Money::format($save)]) }}</span>@endif
            </p>
        </div>
        <div class="flex w-full gap-2 sm:w-auto">
            <button type="button" x-data x-on:click="hsQuickAdd({{ $product->id }})" @disabled(! $inStock) class="shop-btn-line flex-1 px-4! sm:flex-none">{{ __('Add To Cart') }}</button>
            <button type="button" x-data x-on:click="hsQuickAdd({{ $product->id }}, true)" @disabled(! $inStock) class="shop-btn flex-1 px-5! sm:flex-none">{{ __('Buy now') }}</button>
        </div>
    </div>
</article>
@else
<article {{ $attributes->merge(['class' => 'group relative flex min-h-[132px] items-stretch overflow-hidden rounded-3xl bg-wash lg:min-h-[164px]']) }}>
    @if ($isBest)<x-best-badge class="rounded-tr-3xl!" />@endif
    <a href="{{ $product->url() }}" class="relative w-[36%] max-w-[210px] shrink-0 overflow-hidden" tabindex="-1" aria-hidden="true">
        @if ($product->primaryImage)
            <img src="{{ $product->primaryImage->url('card') }}" srcset="{{ $product->primaryImage->srcset() }}" sizes="210px"
                 alt="{{ $product->name }}" width="480" height="480" loading="{{ $eager ? 'eager' : 'lazy' }}" decoding="async" class="absolute inset-0 size-full object-cover transition duration-500 group-hover:scale-[1.04]">
        @endif
    </a>
    <div class="flex min-w-0 flex-1 flex-col justify-center gap-1 p-4 pt-9 lg:p-6 lg:pt-10">
        <h3 class="line-clamp-2 text-[16px] leading-snug font-semibold text-ink lg:text-[19px]"><a href="{{ $product->url() }}" class="hover:underline">{{ $product->name }}</a></h3>
        <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2">
            <p class="flex flex-wrap items-baseline gap-x-2">
                <span class="font-sign text-[22px] leading-tight font-extrabold text-ink">{{ Money::format($min) }}@if ($max > $min)<span class="text-sm font-medium"> +</span>@endif</span>
                @if ($save > 0)<span class="text-[14px] text-muted line-through">{{ Money::format((int) $old) }}</span>@endif
            </p>
            <button type="button" x-data x-on:click="hsQuickAdd({{ $product->id }})" @disabled(! $inStock) class="shop-btn-line h-11! px-4! text-[14px]!">{{ __('Add To Cart') }}</button>
        </div>
    </div>
</article>
@endif
