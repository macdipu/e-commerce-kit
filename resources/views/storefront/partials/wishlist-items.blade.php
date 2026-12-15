@if ($products->isEmpty())
    <p class="rounded-md bg-white p-10 text-center text-[#646464]">{{ __('Your wishlist is empty.') }} <a href="{{ route('shop') }}" class="font-semibold text-accent">{{ __('Start shopping') }}</a></p>
@else
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 sm:gap-4 lg:grid-cols-5 lg:gap-5">
        @foreach ($products as $product)
            <div class="relative">
                <x-product-card :product="$product" />
                <button type="button" x-on:click="$store.wishlist.toggle({{ $product->id }}); $el.closest('.relative').remove()" class="absolute top-3 right-3 z-10 grid size-8 place-items-center rounded-full bg-white text-red-500 shadow" aria-label="{{ __('Remove from wishlist') }}"><x-icon name="x" class="size-4" /></button>
            </div>
        @endforeach
    </div>
@endif
