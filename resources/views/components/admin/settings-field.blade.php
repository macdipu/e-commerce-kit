{{-- Label + control + help + validation error, built like the design: <label class="field"><span>Label</span><input …></label>.
     <x-admin.settings-field label="Shop name" for="f-name" error="form.name"><input id="f-name" class="input" …></x-admin.settings-field>
     Use as="div" when the slot holds more than one control (buttons, colour picker + text). --}}
@props(['label', 'for' => null, 'help' => null, 'error' => null, 'as' => 'label'])
<{{ $as }} {{ $attributes->merge(['class' => 'field']) }} @if ($as === 'label' && $for) for="{{ $for }}" @endif>
    @if ($as === 'label')<span>{{ $label }}</span>@else<label @if ($for) for="{{ $for }}" @endif style="font-size:inherit;font-weight:inherit">{{ $label }}</label>@endif
    {{ $slot }}
    @if ($help)<span class="help">{{ $help }}</span>@endif
    @if ($error)
        @error($error)<span class="err">{{ $message }}</span>@enderror
    @endif
</{{ $as }}>
