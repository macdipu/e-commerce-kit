{{--
    Sign-in style text box with a floating label (like Instagram's sign-in): the label sits inside the box and
    slides up small when the box is tapped or filled. Text boxes get an × to clear them; passwords get a show/hide eye.
    Both buttons keep the keyboard open (mousedown.prevent). Used by the admin sign-in screens (kit="admin") and the
    shop's account forms (kit="shop"). Styles: .fl* in resources/css/app.css. Pass name, value, wire:model etc. through.
--}}
@props(['id', 'label', 'type' => 'text', 'icon' => null, 'error' => null, 'kit' => 'shop', 'clear' => null])
@php
    $password = $type === 'password';
    $clear ??= ! $password;
    $errorId = $error ? $id.'-error' : null;
@endphp
<div>
    <div @class(['fl', 'fl-has-icon' => $icon, 'fl-has-end' => $password || $clear]) @if ($password) x-data="{ show: false }" @endif>
        @if ($icon)
            @if ($kit === 'admin')<x-admin.lucide :name="$icon" class="fl-icon" />@else<x-icon :name="$icon" class="fl-icon" />@endif
        @endif
        <input id="{{ $id }}" type="{{ $type }}" @if ($password) :type="show ? 'text' : 'password'" @endif
               {{ $attributes->merge(['class' => 'fl-input', 'placeholder' => ' ']) }}
               @if ($error) aria-invalid="true" aria-describedby="{{ $errorId }}" @endif>
        <label for="{{ $id }}" class="fl-label">{{ $label }}</label>
        @if ($password)
            <button type="button" class="fl-end" @mousedown.prevent @click="show = !show" :aria-label="show ? @js(__('Hide password')) : @js(__('Show password'))" :aria-pressed="show">
                <svg x-show="!show" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                <svg x-show="show" x-cloak viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.73 5.08A10.7 10.7 0 0 1 21.94 11.65a1 1 0 0 1 0 .7 10.7 10.7 0 0 1-1.44 2.49"/><path d="M14.08 14.16a3 3 0 0 1-4.24-4.24"/><path d="M17.48 17.5A10.75 10.75 0 0 1 2.06 12.35a1 1 0 0 1 0-.7 10.75 10.75 0 0 1 4.45-5.14"/><path d="m2 2 20 20"/></svg>
            </button>
        @elseif ($clear)
            <button type="button" class="fl-end fl-clear" tabindex="-1" aria-label="{{ __('Clear') }}" @mousedown.prevent
                    @click="const i = $el.parentElement.querySelector('input'); i.value = ''; i.dispatchEvent(new Event('input', { bubbles: true })); i.focus()">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>
            </button>
        @endif
    </div>
    @if ($error)<p id="{{ $errorId }}" class="fl-err" role="alert">{{ $error }}</p>@endif
</div>
