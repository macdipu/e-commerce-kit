{{-- Runtime brand colours from Admin → Settings → Business. Values are validated hex colours. --}}
@php
    $hex = fn ($v, $fallback) => is_string($v) && preg_match('/^#[0-9a-fA-F]{6}$/', $v) ? $v : $fallback;
@endphp
<style>:root{--brand:{{ $hex(settings('business.primary_color'), '#0d5652') }};--accent:{{ $hex(settings('business.accent_color'), '#f2852a') }};}</style>
