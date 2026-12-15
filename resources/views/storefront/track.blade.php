<x-layouts.store :title="__('Track your order')" :noindex="true">
    <div class="mx-auto max-w-2xl px-4 py-8 sm:py-12">
        <h1 class="text-2xl font-bold text-stone-900 sm:text-3xl">{{ __('Track your order') }}</h1>
        <livewire:storefront.track-order />
    </div>
</x-layouts.store>
