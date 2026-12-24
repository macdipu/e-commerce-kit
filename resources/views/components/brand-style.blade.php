{{-- Runtime brand colours from Admin → Settings → Business. Values are validated hex colours.
     --on-* = text that can be read on the colour; --accent-ink = the accent, dark enough for text on white. --}}
@php
    use App\Domain\Content\ReadableColour;
    $hex = fn ($v, $fallback) => is_string($v) && preg_match('/^#[0-9a-fA-F]{6}$/', $v) ? $v : $fallback;
    $brand = $hex(settings('business.primary_color'), '#0d5652');
    $accent = $hex(settings('business.accent_color'), '#f2852a');
@endphp
<style>:root{--brand:{{ $brand }};--accent:{{ $accent }};--on-brand:{{ ReadableColour::on($brand) }};--on-accent:{{ ReadableColour::on($accent) }};--accent-ink:{{ ReadableColour::asText($accent) }};}</style>
