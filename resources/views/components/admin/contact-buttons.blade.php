@props(['phone', 'name' => null, 'order' => null, 'orderId' => null, 'size' => 'sm'])
{{-- Call and WhatsApp the customer. Only render this for staff who may see the phone number.
     The Call button opens the staff member's own phone (tel:). Add-ons can take it over through its
     data-hs-call attributes (e.g. the office phone add-on dials through the PBX). --}}
@php
    $wa = \App\Domain\Support\Phone::toE164Digits((string) $phone);
    $text = trim('Hello '.($name ?? '').($order ? ', about your order '.$order : '').'.');
    [$box, $icon] = match ($size) {
        'lg' => ['width:40px;height:40px', 'i'],      // phone cards: easy to tap
        'md' => ['width:36px;height:36px', 'i'],
        'xs' => ['width:26px;height:26px', 'i-sm'], // dense order list rows
        default => ['width:30px;height:30px', 'i-sm'],
    };
@endphp
<div {{ $attributes->merge(['class' => 'flex items-center gap-1.5']) }}>
    <a href="tel:{{ $phone }}" data-hs-call data-number="{{ $phone }}" data-order="{{ $orderId }}" data-name="{{ $name }}" class="icon-btn" style="{{ $box }};border:1px solid var(--brand);color:var(--link)" title="Call {{ $phone }}" aria-label="Call {{ $name ?? $phone }}">
        <x-icon name="phone" class="{{ $icon }}" />
    </a>
    <a href="https://wa.me/{{ $wa }}?text={{ rawurlencode($text) }}" target="_blank" rel="noopener" class="icon-btn" style="{{ $box }};border:1px solid var(--good);color:var(--good-ink)" title="WhatsApp {{ $phone }}" aria-label="WhatsApp {{ $name ?? $phone }}">
        <x-admin.whatsapp-icon class="{{ $icon }}" />
    </a>
</div>
