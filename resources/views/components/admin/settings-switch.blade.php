{{-- One on/off line, as in the design: <div class="row"><div><p class="v">Label</p><p class="help">…</p></div><label class="swl">…</label></div>.
     Extra attributes (wire:model, disabled…) go on the checkbox.
     <x-admin.settings-switch label="Ask for email" help="…" wire:model="showEmail" /> --}}
@props(['label', 'help' => null])
<div class="row">
    <div style="min-width:0">
        <p class="v">{{ $label }}</p>
        @if ($help)<p class="help">{{ $help }}</p>@endif
        {{ $slot }}
    </div>
    <label class="swl"><input type="checkbox" aria-label="{{ $label }}" {{ $attributes }}><span class="sw"></span></label>
</div>
