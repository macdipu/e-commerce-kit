{{-- Bottom bar of every settings page, as in the design: "Changes apply to your shop right away. [Discard] [Save changes]".
     It sticks to the bottom of the screen while a long page scrolls (.save-bar), so Save is always in reach.
     Put it inside the <form wire:submit="…">. Discard reloads the saved values from the server. --}}
@props(['target' => 'save', 'message' => 'Changes apply to your shop right away.', 'label' => 'Save changes'])
<div {{ $attributes->merge(['class' => 'card save-bar']) }} style="display:flex;flex-wrap:wrap;gap:12px;align-items:center;padding:14px 20px">
    <span class="sub">{{ $message }}</span>
    {{ $slot }}
    <span style="margin-left:auto;display:flex;gap:12px;flex-wrap:wrap">
        <button type="button" class="btn btn-ghost" x-data x-on:click="Livewire.navigate(window.location.pathname + window.location.search)">Discard</button>
        <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="{{ $target }}">
            <span wire:loading.remove wire:target="{{ $target }}">{{ $label }}</span>
            <span wire:loading wire:target="{{ $target }}">Saving…</span>
        </button>
    </span>
</div>
