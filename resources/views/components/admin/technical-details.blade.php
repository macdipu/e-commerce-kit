{{-- Boxes a chosen company fills in: folded away, but open for "Custom" and when one of them has a mistake. --}}
@props(['custom', 'boxes'])
@php $open = $custom || $errors->hasAny($boxes); @endphp
<div x-data="{ open: @js($open) }" wire:key="tech-{{ $custom ? 1 : 0 }}-{{ $open ? 1 : 0 }}">
    @unless ($custom)<button type="button" class="v" style="display:flex;align-items:center;gap:6px;text-align:left" x-on:click="open = ! open" :aria-expanded="open">Technical details <span class="help">(filled in for you)</span> <x-admin.lucide name="arrow-down" /></button>@endunless
    <div x-show="open" @unless ($open) x-cloak @endunless><div style="display:flex;flex-direction:column;gap:16px;{{ $custom ? '' : 'margin-top:12px' }}">{{ $slot }}</div></div>
</div>
