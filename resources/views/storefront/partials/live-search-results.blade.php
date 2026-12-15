{{-- Live search dropdown (inside an x-data="hsLiveSearch()" form). --}}
<div x-cloak x-show="open && q.trim().length >= 2" x-transition.opacity
     class="absolute inset-x-0 top-full z-50 mt-1 max-h-[70vh] overflow-y-auto rounded-md border border-stone-200 bg-white text-left shadow-[0_8px_24px_rgba(0,0,0,.15)]"
     role="listbox" aria-label="{{ __('Search results') }}">
    <template x-for="(item, i) in items" :key="item.url">
        <a :href="item.url" role="option" :aria-selected="active === i" x-on:mouseenter="active = i"
           class="flex items-center gap-3 border-b border-stone-100 px-3 py-2" :class="active === i ? 'bg-stone-50' : ''">
            <span class="size-12 shrink-0 overflow-hidden rounded border border-stone-200 bg-stone-50">
                <img x-show="item.image" :src="item.image" alt="" width="48" height="48" class="size-full object-cover" loading="lazy">
            </span>
            <span class="min-w-0 flex-1">
                <span class="line-clamp-2 text-[14px] text-[#232930]" x-text="item.name"></span>
                <span class="mt-0.5 block text-[14px] font-semibold text-accent"><span x-text="item.price"></span>
                    <del x-show="item.compare" class="ml-1 text-[12px] font-normal text-[#888]" x-text="item.compare"></del></span>
            </span>
        </a>
    </template>
    <p x-show="loading && !items.length" class="px-3 py-3 text-[14px] text-[#646464]">{{ __('Searching…') }}</p>
    <p x-show="!loading && !items.length" class="px-3 py-3 text-[14px] text-[#646464]">{{ __('No products found.') }}</p>
    <a x-show="items.length" :href="allUrl" class="block bg-stone-50 px-3 py-2.5 text-center text-[14px] font-semibold text-accent hover:underline">{{ __('See all results') }}</a>
</div>
