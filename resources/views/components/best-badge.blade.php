{{-- The red "Best Selling" label with a flame. It sits in the top right corner of a product card or photo. --}}
<span {{ $attributes->merge(['class' => 'absolute top-0 right-0 z-10 inline-flex h-7 items-center gap-1 rounded-tl-[3px] rounded-tr-2xl rounded-br-[3px] rounded-bl-xl bg-[#ff3f33] pr-3 pl-2.5 text-[12px] font-bold text-white']) }}>
    <x-icon name="fire" class="size-4 shrink-0" /> {{ __('Best Selling') }}
</span>
