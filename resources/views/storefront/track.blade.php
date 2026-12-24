<x-layouts.store :title="__('Track your order')" :noindex="true">
    <div class="mx-auto max-w-2xl px-4 py-8 sm:py-12">
        <h1 class="font-sign text-[38px] leading-none font-extrabold tracking-[-0.02em] text-ink sm:text-[56px]">{{ __('Track your order') }}</h1>
        <livewire:storefront.track-order />
    </div>
</x-layouts.store>
