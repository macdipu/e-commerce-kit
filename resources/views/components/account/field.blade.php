{{-- Shop account box (sign in, register, forgot password): the floating-label box with the shop's icon.
     Pass wire:model etc. through $attributes. "password" adds a show/hide eye; text boxes get an × to clear. --}}
@props(['id', 'label', 'icon', 'error' => null, 'password' => false])
<x-float-field kit="shop" :id="$id" :label="$label" :icon="$icon" :error="$error"
               :type="$password ? 'password' : $attributes->get('type', 'text')" {{ $attributes->except('type') }} />
