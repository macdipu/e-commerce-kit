<x-layouts.store :title="__('Wishlist')" :noindex="true">
    <div class="bg-[#faf8f3]">
        <div class="mx-auto max-w-[1512px] px-4 py-8 sm:py-12"
             x-data="{ html: '' }"
             x-init="fetch('{{ route('wishlist.items') }}?ids=' + $store.wishlist.ids.join(','), { headers: { Accept: 'text/html' } }).then(r => r.text()).then(h => html = h)">
            @include('storefront.partials.section-head', ['id' => 'wl-heading', 'title' => __('Wishlist'), 'href' => null])
            <div class="mt-7" x-html="html">
                <p class="py-10 text-center text-[#888]">{{ __('Loading…') }}</p>
            </div>
        </div>
    </div>
</x-layouts.store>
