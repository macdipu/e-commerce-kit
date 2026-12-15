<x-layouts.store :title="__('Checkout')" noindex phone-minimal>
    <x-slot:bottomBar></x-slot:bottomBar>
    @php $lines = app(\App\Domain\Cart\CartService::class)->lines(); @endphp
    @if ($lines->isNotEmpty())
        <x-tracking.event name="InitiateCheckout" :data="['value' => round($lines->sum(fn ($l) => $l->total()) / 100, 2), 'items' => $lines->map(fn ($l) => \App\Domain\Tracking\Tracking::item(\App\Domain\Tracking\Tracking::itemIdFor($l->product, $l->variant), $l->name(), $l->unitPrice, $l->quantity, $l->variantTitle()))->values()->all()]" />
    @endif
    <livewire:storefront.checkout />
</x-layouts.store>
