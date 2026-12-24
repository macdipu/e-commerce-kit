{{-- Live search dropdown (inside an x-data="hsLiveSearch()" form). --}}
<div x-cloak x-show="open && q.trim().length >= 2" x-transition.opacity
     class="absolute inset-x-0 top-full z-50 shop-menu mt-2 max-h-[70vh] overflow-y-auto rounded-2xl border border-line bg-white p-2 text-left"
     role="listbox" aria-label="{{ __('Search results') }}">
    <template x-for="(item, i) in items" :key="item.url">
        <a :href="item.url" role="option" :aria-selected="active === i" x-on:mouseenter="active = i"
           class="flex items-center gap-3 rounded-xl px-2 py-2" :class="active === i ? 'bg-wash' : ''">
            <span class="size-12 shrink-0 overflow-hidden rounded-lg bg-wash">
                <img x-show="item.image" :src="item.image" alt="" width="48" height="48" class="size-full object-cover" loading="lazy">
            </span>
            <span class="min-w-0 flex-1">
                <span class="line-clamp-2 text-[14px] text-ink" x-text="item.name"></span>
                <span class="mt-0.5 block text-[14px] font-semibold text-ink"><span x-text="item.price"></span>
                    <del x-show="item.compare" class="ml-1 text-[12px] font-normal text-muted" x-text="item.compare"></del></span>
            </span>
        </a>
    </template>
    <p x-show="loading && !items.length" class="px-3 py-3 text-[14px] text-muted">{{ __('Searching…') }}</p>
    <p x-show="!loading && !items.length" class="px-3 py-3 text-[14px] text-muted">{{ __('No products found.') }}</p>
    <a x-show="items.length" :href="allUrl" class="block rounded-xl px-3 py-3 text-center text-[14px] font-semibold text-ink hover:underline">{{ __('See all results') }}</a>
</div>
