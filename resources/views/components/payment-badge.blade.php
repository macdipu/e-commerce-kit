{{-- One "Pay With" mark: the brand's logo (public/images/payments), or a cash icon for Cash on Delivery. --}}
@props(['method'])
@php
    $label = __(\App\Domain\Payments\PaymentBadges::ALL[$method] ?? $method);
    $logo = \App\Domain\Payments\PaymentBadges::LOGOS[$method] ?? null;
@endphp
<span {{ $attributes->merge(['class' => 'inline-flex h-8 items-center gap-1.5 rounded-md border border-stone-200 bg-white px-2.5 text-[12px] leading-none font-semibold whitespace-nowrap text-[#444] shadow-sm']) }} title="{{ $label }}">
    @if ($logo)
        <img src="{{ asset('images/payments/'.$logo) }}" alt="{{ $label }}" loading="lazy" decoding="async"
             @class(['w-auto', 'h-5' => ! in_array($method, ['bangla_qr', 'upay', 'amex'], true), 'h-6' => in_array($method, ['bangla_qr', 'upay', 'amex'], true), 'h-4!' => $method === 'visa'])>
    @else
        <svg viewBox="0 0 24 24" class="size-4 text-[#16a34a]" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 12h.01M18 12h.01"/></svg>
        <span>{{ $label }}</span>
    @endif
</span>
