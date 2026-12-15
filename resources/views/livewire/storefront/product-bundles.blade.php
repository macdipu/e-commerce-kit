@php use App\Domain\Support\Money; @endphp
<div>
@foreach ($bundles as $bundle)
    {{-- Display only: the cart works out the bundle price again on the server. --}}
    <section wire:key="bundle-{{ $bundle['promotion']->id }}" aria-label="{{ $bundle['promotion']->name }}"
             class="-mx-1 mt-5 rounded-[8px] bg-white p-4 shadow-[0_2px_4px_rgba(0,0,0,.10)] sm:mx-0 md:p-6">
        <h2 class="inline-block border-b border-[#ddd] pb-3 text-[14px] leading-5 font-semibold text-[#232930] md:text-[20px]">{{ __('Bought together') }}: {{ $bundle['promotion']->name }}</h2>
        <div class="mt-3 grid grid-cols-2 gap-2 md:flex md:items-center md:gap-4">
            @foreach ($bundle['items'] as $i => $item)
                @if ($i > 0)<span class="hidden w-[11px] text-center text-[20px] leading-8 text-[#9ca3af] md:block" aria-hidden="true">+</span>@endif
                <div class="relative block min-w-0 rounded-[6px] border border-accent bg-[#f8faff] p-2 md:flex-1">
                    <span class="block text-center md:flex md:gap-2 md:text-left">
                        <span class="mx-auto block size-12 overflow-hidden rounded-[8px] bg-white md:mx-0 md:size-[70px] md:shrink-0">
                            @if ($item['product']->primaryImage)
                                <img src="{{ $item['product']->primaryImage->url('thumb') }}" alt="" width="70" height="70" loading="lazy" decoding="async" class="size-full object-cover">
                            @endif
                        </span>
                        <span class="block min-w-0 md:flex md:flex-1 md:flex-col md:justify-between md:py-1.5">
                            <a href="{{ $item['product']->url() }}" class="mb-1.5 line-clamp-2 block text-[12px] leading-[14.4px] font-medium text-[#374151] hover:text-accent md:mb-0 md:leading-4">
                                {{ $item['product']->name }}@if ($item['variant']) — {{ $item['variant']->title }}@endif
                            </a>
                            <span class="block text-[12px] leading-[14.4px] font-semibold text-[#232930] md:text-[14px] md:leading-[17px]">
                                @if ($item['quantity'] > 1){{ $item['quantity'] }} × @endif{{ Money::format($item['price']) }}
                            </span>
                        </span>
                    </span>
                </div>
            @endforeach
            <span class="hidden w-[11px] text-center text-[20px] leading-8 text-[#9ca3af] md:block" aria-hidden="true">=</span>
            <div class="col-span-2 rounded-[8px] bg-accent px-3 py-3 text-center text-white md:col-span-1 md:w-[170px] md:shrink-0">
                <p class="text-[16px] leading-[19px] font-bold">{{ Money::format($bundle['price']) }}</p>
                <p class="text-[12px] leading-[19px]"><span class="line-through opacity-80">{{ Money::format($bundle['normal']) }}</span> · {{ __('Save') }} {{ Money::format($bundle['normal'] - $bundle['price']) }}</p>
                <button type="button" wire:click="add({{ $bundle['promotion']->id }})" wire:loading.attr="disabled" wire:target="add"
                        class="mt-1.5 w-full rounded-[4px] bg-white px-3 py-1.5 text-[12px] leading-[17px] font-medium whitespace-nowrap text-[#232930] transition hover:bg-accent-50 disabled:opacity-60">
                    <span wire:loading.remove wire:target="add">{{ __('Add bundle to cart') }}</span>
                    <span wire:loading wire:target="add">{{ __('Adding to cart...') }}</span>
                </button>
            </div>
        </div>
    </section>
@endforeach
</div>
