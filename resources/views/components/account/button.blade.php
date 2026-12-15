@props(['target' => null])
<button {{ $attributes->merge(['type' => 'submit', 'class' => 'inline-flex h-12 w-full items-center justify-center gap-2 rounded-lg bg-accent text-[15px] font-semibold text-white transition hover:bg-accent-700 disabled:opacity-60']) }} wire:loading.attr="disabled" @if ($target) wire:target="{{ $target }}" @endif>
    <svg wire:loading @if ($target) wire:target="{{ $target }}" @endif class="size-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity=".3" stroke-width="3"/><path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
    {{ $slot }}
</button>
