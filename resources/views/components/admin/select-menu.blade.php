@props([
    'label',            // text before the value, e.g. "Sort by:"
    'model',            // Livewire property this menu sets
    'options' => [],    // value => label
    'value' => null,    // current value
    'placeholder' => null, // shown instead of the value when nothing is chosen (e.g. 'Filter')
    'icon' => 'chevron', // chevron | filter
    'lead' => null,     // optional icon before the label: calendar
    'aria' => null,     // name for screen readers when there is no label (e.g. 'Date range')
])
{{-- The design's "Label: <b>Value</b> ⌄" select button with a small menu. Sets a Livewire property.
     The menu is never narrower than the button and lines up with its right edge; the chosen row is
     highlighted with a tick. Arrow keys move between rows, Escape closes. --}}
<div style="position:relative" x-data="hsSelMenu()"
     x-on:click.outside="open = false" x-on:keydown.escape="open = false; $refs.btn.focus()">
    <button type="button" class="select" x-ref="btn" x-on:click="toggle()"
        x-on:keydown.arrow-down.prevent="if (! open) toggle(); else go(1)" aria-haspopup="listbox" x-bind:aria-expanded="open">
        @if ($lead === 'calendar')<svg class="i i-sm" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"></rect><path d="M16 2v4M8 2v4M3 10h18"></path></svg>@endif
        @if ($label !== ''){{ $label }} @endif<b>{{ $placeholder !== null && (string) $value === '' ? $placeholder : ($options[$value] ?? reset($options)) }}</b>
        @if ($icon === 'filter')<svg class="i i-sm" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6h18M7 12h10M10 18h4"></path></svg>@else<svg class="i i-sm" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6"></path></svg>@endif
    </button>
    <div class="pop sel-menu" x-bind:class="left && 'to-left'" x-ref="menu" role="listbox" aria-label="{{ $aria ?? (trim($label, ': ') ?: $placeholder) }}" x-show="open" x-cloak x-transition.opacity.duration.100ms
         x-on:keydown.arrow-down.prevent="go(1)" x-on:keydown.arrow-up.prevent="go(-1)">
        @foreach ($options as $optValue => $optLabel)
            @php $chosen = (string) $optValue === (string) $value; @endphp
            <button type="button" role="option" aria-selected="{{ $chosen ? 'true' : 'false' }}"
                wire:click="$set('{{ $model }}', @js((string) $optValue))" x-on:click="open = false"
                @class(['pop-i', 'on' => $chosen])><span style="flex:1">{{ $optLabel }}</span>@if ($chosen)<svg class="i i-sm" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path d="M20 6 9 17l-5-5"></path></svg>@endif</button>
        @endforeach
    </div>
</div>
