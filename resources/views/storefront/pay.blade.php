<x-layouts.store :title="__('Payment')" noindex>
    <x-tracking.event name="AddPaymentInfo" :data="[]" />
    <livewire:storefront.order-payment :order-number="$orderNumber" :secret="$key" />
</x-layouts.store>
