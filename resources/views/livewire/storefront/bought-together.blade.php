@php
    use App\Domain\Support\Money;
    $save = fn ($p) => \App\Domain\Wholesale\Wholesale::shown($p) === $p->price && $p->compare_at_price > $p->price ? $p->compare_at_price - $p->price : 0;
    $price = fn ($p) => \App\Domain\Wholesale\Wholesale::shown($p);
@endphp
<div>
@if ($product && $suggestions->isNotEmpty())
    {{-- Prices here are only for display; the cart uses the server's prices. --}}
    <section aria-labelledby="bought-together-heading"
             x-data="{
                 picked: @js($suggestions->pluck('id')->all()),
                 price: @js($suggestions->mapWithKeys(fn ($p) => [$p->id => $price($p)])),
                 save: @js($suggestions->mapWithKeys(fn ($p) => [$p->id => $save($p)])),
                 mainPrice: {{ $price($product) }}, mainSave: {{ $save($product) }}, busy: false,
                 sum(map, base) { return this.picked.reduce((t, id) => t + (map[id] || 0), base) },
                 money(poisha) { const t = poisha / 100; return @js((string) settings('business.currency_symbol', Money::symbol())) + t.toLocaleString('en-IN', { minimumFractionDigits: t % 1 ? 2 : 0, maximumFractionDigits: 2 }) },
                 async add() { if (! this.picked.length || this.busy) return; this.busy = true; try { await $wire.add(this.picked) } finally { this.busy = false } },
             }"
             class="-mx-1 mt-5 rounded-[8px] bg-white p-4 shadow-[0_2px_4px_rgba(0,0,0,.10)] sm:mx-0 md:p-6">
        <h2 id="bought-together-heading" class="inline-block border-b border-[#ddd] pb-3 text-[14px] leading-5 font-semibold text-[#232930] md:text-[20px]">{{ __('Frequently bought together') }}</h2>

        <div class="mt-[3px] grid grid-cols-2 gap-2 md:mt-0 md:flex md:items-center md:gap-4">
            @foreach ([$product, ...$suggestions->all()] as $i => $item)
                @if ($i > 0)
                    <span class="hidden w-[11px] text-center text-[20px] leading-8 text-[#9ca3af] md:block" aria-hidden="true">+</span>
                @endif
                <label wire:key="fbt-{{ $item->id }}" @class([
                    'relative block min-w-0 rounded-[6px] border border-accent p-2 md:flex-1',
                    'bg-[#f4f4f4]' => $i === 0,
                    'cursor-pointer bg-[#f8faff]' => $i > 0,
                ])>
                    @if ($i === 0)
                        <input type="checkbox" checked disabled class="peer sr-only" aria-label="{{ __(':name (this product)', ['name' => $item->name]) }}">
                    @else
                        <input type="checkbox" value="{{ $item->id }}" x-model.number="picked" class="peer sr-only">
                    @endif
                    <span class="block text-center md:flex md:gap-2 md:text-left">
                        <span class="mx-auto block size-12 overflow-hidden rounded-[8px] bg-white md:mx-0 md:size-[70px] md:shrink-0">
                            @if ($item->primaryImage)
                                <img src="{{ $item->primaryImage->url('thumb') }}" alt="" width="70" height="70" loading="lazy" decoding="async" class="size-full object-cover">
                            @endif
                        </span>
                        <span class="block min-w-0 md:flex md:flex-1 md:flex-col md:justify-between md:py-1.5 md:pr-5">
                            <span class="mb-1.5 line-clamp-2 block text-[12px] leading-[14.4px] font-medium text-[#374151] md:mb-0 md:leading-4">
                                @if ($i === 0){{ $item->name }}@else<a href="{{ $item->url() }}" class="hover:text-accent">{{ $item->name }}</a>@endif
                            </span>
                            <span class="block text-[12px] leading-[14.4px] font-semibold text-[#232930] md:text-[14px] md:leading-[17px]">{{ Money::format($price($item)) }}</span>
                        </span>
                    </span>
                    <span class="absolute right-1.5 bottom-1.5 grid size-4 place-items-center rounded-[3px] border-2 border-accent bg-white text-[12px] leading-none font-bold text-white peer-checked:bg-accent peer-focus-visible:ring-2 peer-focus-visible:ring-accent/40" aria-hidden="true">✓</span>
                </label>
            @endforeach
            <span class="hidden w-[11px] text-center text-[20px] leading-8 text-[#9ca3af] md:block" aria-hidden="true">=</span>
            <div class="rounded-[8px] bg-accent px-3 pt-[30px] pb-3 text-center text-white md:w-[154px] md:shrink-0 md:pt-3">
                <p class="text-[14px] leading-[17px] font-bold md:text-[16px] md:leading-[19px]" x-text="money(sum(price, mainPrice))">{{ Money::format($price($product) + $suggestions->sum($price)) }}</p>
                <p class="text-[12px] leading-[19px]" x-show="sum(save, mainSave) > 0">{{ __('Save') }} <span x-text="money(sum(save, mainSave))"></span></p>
                <button type="button" x-on:click="add()" :disabled="busy || ! picked.length"
                        class="mt-1 w-full rounded-[4px] bg-white px-3 py-1.5 whitespace-nowrap text-[10px] leading-[14px] font-medium text-[#232930] transition hover:bg-accent-50 disabled:opacity-60 md:text-[12px] md:leading-[17px]">
                    <span x-show="! busy">{{ __('Add') }} <span x-text="picked.length + 1">{{ $suggestions->count() + 1 }}</span> {{ __('items to cart') }}</span>
                    <span x-show="busy" x-cloak>{{ __('Adding to cart...') }}</span>
                </button>
            </div>
        </div>
    </section>
@endif
</div>
