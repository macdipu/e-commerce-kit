{{-- Heart toggle for the browser-side wishlist (Alpine store "wishlist", resources/js/app.js). --}}
@props(['product'])
<button type="button" x-data x-on:click="$store.wishlist.toggle({{ $product->id }})"
        :aria-pressed="$store.wishlist.has({{ $product->id }})"
        {{ $attributes->merge(['class' => 'inline-flex items-center justify-center gap-1.5 rounded-md border border-stone-300 bg-white text-[#444] transition hover:border-accent hover:text-accent']) }}
        :class="$store.wishlist.has({{ $product->id }}) && '!border-accent !text-accent'">
    <svg viewBox="0 0 24 24" class="size-5" stroke="currentColor" stroke-width="1.6" :fill="$store.wishlist.has({{ $product->id }}) ? 'currentColor' : 'none'" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21 8.25c0-2.485-2.099-4.5-4.688-4.5-1.935 0-3.597 1.126-4.312 2.733-.715-1.607-2.377-2.733-4.313-2.733C5.1 3.75 3 5.765 3 8.25c0 7.22 9 12 9 12s9-4.78 9-12Z"/></svg>
    {{ $slot }}
</button>
