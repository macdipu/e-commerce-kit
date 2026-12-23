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
<article {{ $attributes->merge(['class' => 'group relative flex min-h-full flex-col rounded-[4px] border border-[#ccc] bg-white p-2 transition hover:shadow-[0_4px_16px_rgba(0,0,0,.08)]']) }}>
    <a href="{{ $product->url() }}" @class(['relative block overflow-hidden bg-white', 'aspect-[3/4]' => $portrait, 'aspect-square lg:aspect-[263/237]' => ! $portrait]) tabindex="-1" aria-hidden="true">
        @if ($product->primaryImage)
            <img src="{{ $product->primaryImage->url('card') }}"
                 srcset="{{ $product->primaryImage->srcset() }}"
                 sizes="(min-width: 1280px) 280px, (min-width: 640px) 33vw, 50vw"
                 alt="{{ $product->primaryImage->alt ?: $product->name }}"
                 width="480" height="480"
                 loading="{{ $eager ? 'eager' : 'lazy' }}" decoding="async"
                 class="size-full object-cover transition duration-300 group-hover:scale-[1.04]">
        @endif
        @if ($isBest || $isNew)
            <span class="absolute top-1.5 left-1.5 rounded-[4px] bg-accent px-1.5 text-[10px] leading-5 text-white">{{ $isBest ? __('Best Selling') : __('New Arrival') }}</span>
        @endif
        @if ($savePercent > 0 && $inStock && settings('storefront.show_discount_badge', true))
            <span class="absolute top-1.5 right-1.5 rounded-[4px] bg-[#32b97e] px-1.5 text-[10px] leading-5 text-white">{{ __('Save :percent%', ['percent' => $savePercent]) }}</span>
        @endif
        @if ($product->isWaitlist() || $product->isPreorder())
            <span class="absolute inset-x-0 bottom-0 bg-amber-500/90 py-1.5 text-center text-xs font-semibold text-white">{{ $product->isWaitlist() ? __('Coming soon') : __('Pre-order') }}</span>
        @elseif (! $inStock)
            <span class="absolute inset-x-0 bottom-0 bg-stone-900/70 py-1.5 text-center text-xs font-semibold text-white">{{ __('Out of stock') }}</span>
        @endif
    </a>
    <div class="flex flex-1 flex-col pt-2.5">
        <h3 class="line-clamp-2 text-[14px] leading-[18px] font-medium text-[#232930] lg:text-[16px] lg:leading-[22px]">
            <a href="{{ $product->url() }}" class="hover:text-accent">{{ $product->name }}</a>
        </h3>
        <div class="mt-auto flex flex-wrap items-baseline gap-x-2 pt-3">
            <span class="text-[16px] font-semibold text-accent">{{ Money::format($min) }}@if ($max > $min)<span class="text-xs font-medium"> +</span>@endif</span>
            @if ($save > 0)
                <span class="text-[16px] text-[#aaa] line-through">{{ Money::format((int) $old) }}</span>
            @endif
        </div>
        @if ($stockLeft)
            <p class="pt-1 text-xs font-semibold text-red-600">{{ __('Only :count left', ['count' => $stockLeft]) }}</p>
        @endif
        @if (settings('storefront.quick_add', 'always') !== 'hide')
        <button type="button" x-data x-on:click="hsQuickAdd({{ $product->id }})" @disabled(! $inStock)
                class="mt-[13px] inline-flex h-[34px] w-full items-center justify-center gap-1.5 rounded-[4px] border border-accent bg-white px-2 text-[12px] font-semibold text-accent transition hover:bg-accent hover:text-white disabled:cursor-not-allowed disabled:border-stone-300 disabled:text-stone-400 disabled:hover:bg-white lg:h-10 lg:text-[14px]">
            <x-icon name="cart" class="size-4" /> {{ __('Add To Cart') }}
        </button>
        @endif
    </div>
</article>
