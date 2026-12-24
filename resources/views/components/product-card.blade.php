{{-- Product card used in grids and carousels. Expects primaryImage + variants eager loaded (Product::cardRelations()). --}}
@props(['product', 'eager' => false])
@php
    use App\Domain\Support\Money;
    [$min, $max, $old] = \App\Domain\Wholesale\Wholesale::onCard($product);
    $inStock = $product->inStock();
    $save = $old !== null ? $old - ($old === $product->compare_at_price ? $product->price : $min) : 0;
    $savePercent = $old !== null ? Money::discountPercent($old - $save, $old) : 0;
    $isNew = $product->published_at && $product->published_at->gt(now()->subDays(14));
    $isBest = $product->sold_count >= \App\Http\Controllers\Storefront\CategoryController::BEST_SELLING_FROM;
    // Card options from Settings → Storefront.
    $portrait = settings('storefront.image_shape', 'square') === 'portrait';
    $stockLeft = settings('storefront.show_stock_left', false) && $product->isLowStock() ? $product->availableStock() : null;
@endphp
<article {{ $attributes->merge(['class' => 'group relative flex min-h-full flex-col']) }}>
    <a href="{{ $product->url() }}" @class(['relative block overflow-hidden rounded-t-2xl bg-wash', 'aspect-[3/4]' => $portrait, 'aspect-square' => ! $portrait]) tabindex="-1" aria-hidden="true">
        @if ($product->primaryImage)
            <img src="{{ $product->primaryImage->url('card') }}"
                 srcset="{{ $product->primaryImage->srcset() }}"
                 sizes="(min-width: 1280px) 280px, (min-width: 640px) 33vw, 50vw"
                 alt="{{ $product->primaryImage->alt ?: $product->name }}"
                 width="480" height="480"
                 loading="{{ $eager ? 'eager' : 'lazy' }}" decoding="async"
                 @class(['size-full object-cover transition duration-500 group-hover:scale-[1.03]', 'opacity-60' => ! $inStock])>
        @endif
        {{-- Best Selling sits top right. The other corners hold at most one label each, so nothing overlaps on a phone. --}}
        @if ($isBest && $inStock && ! $product->isWaitlist() && ! $product->isPreorder())
            <x-best-badge />
        @endif
        @if ($product->isWaitlist() || $product->isPreorder())
            <span class="absolute top-2.5 left-2.5 rounded-full bg-white px-2.5 text-[12px] leading-6 font-semibold text-ink">{{ $product->isWaitlist() ? __('Coming soon') : __('Pre-order') }}</span>
        @elseif (! $inStock)
            <span class="absolute top-2.5 left-2.5 rounded-full bg-white px-2.5 text-[12px] leading-6 font-semibold text-ink">{{ __('Out of stock') }}</span>
        @elseif ($savePercent > 0 && settings('storefront.show_discount_badge', true))
            <span class="absolute bottom-2.5 left-2.5 rounded-full bg-ink px-2.5 text-[12px] leading-6 font-semibold text-white">{{ __('Save :percent%', ['percent' => $savePercent]) }}</span>
        @elseif ($isNew && ! $isBest)
            <span class="absolute top-2.5 left-2.5 rounded-full bg-white px-2.5 text-[12px] leading-6 font-semibold text-ink">{{ __('New Arrival') }}</span>
        @endif
    </a>
    <div class="shop-board" aria-hidden="true"></div>
    <div class="flex flex-1 flex-col">
        <p @class(['shop-tag self-start', 'is-sale' => $save > 0])>{{ Money::format($min) }}@if ($max > $min)<span class="text-[15px]">+</span>@endif @if ($save > 0)<s>{{ Money::format((int) $old) }}</s>@endif</p>
        <h3 class="mt-3 mb-auto line-clamp-2 text-[16px] leading-snug font-semibold text-ink lg:text-[17px]">
            <a href="{{ $product->url() }}" class="hover:underline">{{ $product->name }}</a>
        </h3>
        @if ($stockLeft)
            <p class="pt-1 text-[13px] font-medium text-red-700">{{ __('Only :count left', ['count' => $stockLeft]) }}</p>
        @endif
        @if (settings('storefront.quick_add', 'always') !== 'hide')
        <button type="button" x-data x-on:click="hsQuickAdd({{ $product->id }})" @disabled(! $inStock)
                class="mt-3 inline-flex h-11 w-full items-center justify-center gap-1.5 rounded-full border-2 border-brand px-2 text-[14px] font-bold text-ink transition hover:bg-brand hover:text-on-brand disabled:cursor-not-allowed disabled:border-line disabled:bg-white disabled:text-muted">
            {{ __('Add To Cart') }}
        </button>
        @endif
    </div>
</article>
