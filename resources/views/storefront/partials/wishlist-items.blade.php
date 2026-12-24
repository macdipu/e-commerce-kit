@if ($products->isEmpty())
    <p class="rounded-3xl bg-wash p-10 text-center text-muted">{{ __('Your wishlist is empty.') }} <a href="{{ route('shop') }}" class="font-semibold text-accent-ink">{{ __('Start shopping') }}</a></p>
@else
    <div class="shop-shelf grid grid-cols-2 gap-x-4 gap-y-10 sm:grid-cols-3 lg:grid-cols-5 lg:gap-x-6">
        @foreach ($products as $product)
            <div class="relative">
                <x-product-card :product="$product" />
                <button type="button" x-on:click="$store.wishlist.toggle({{ $product->id }}); $el.closest('.relative').remove()" class="absolute top-3 right-3 z-10 grid size-10 place-items-center rounded-full bg-white text-ink hover:text-red-600" aria-label="{{ __('Remove from wishlist') }}"><x-icon name="x" class="size-4" /></button>
            </div>
        @endforeach
    </div>
@endif
