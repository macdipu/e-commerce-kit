<x-layouts.store :title="__('Your cart')" noindex>
    @php $cartLines = app(\App\Domain\Cart\CartService::class)->lines()->filter(fn ($l) => $l->purchasable); @endphp
    @if ($cartLines->isNotEmpty())
        <x-tracking.event name="ViewCart" :data="\App\Domain\Tracking\Tracking::linesData($cartLines)" />
    @endif
    <livewire:storefront.cart-page />
</x-layouts.store>
