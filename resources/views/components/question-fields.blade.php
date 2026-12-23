{{-- The shop's own questions as form fields. $model = Livewire property that keeps question id => answer. --}}
@props(['questions', 'model', 'id' => 'q', 'admin' => false, 'field' => 'hs-input py-3'])
@foreach ($questions as $q)
    @php
        $key = $model.'.'.$q->id;
        $fid = $id.'-'.$q->id;
        $class = $admin ? 'input' : $field;
        $choices = $q->kind === 'yesno' ? ['yes' => __('Yes'), 'no' => __('No')] : array_combine($q->choices ?? [], array_map($q->withPrice(...), $q->choices ?? []));
        // The total follows at once when a choice has a price.
        $bind = $q->place === 'product' && array_filter($q->prices ?? []) ? 'wire:model.live' : 'wire:model';
    @endphp
    <div wire:key="{{ $fid }}" @if ($admin) class="field" @endif>
        @if ($q->kind === 'multi')
            <fieldset style="border:0;padding:0;margin:0" id="{{ $fid }}" @error($key) aria-describedby="{{ $fid }}-error" @enderror>
                <legend @unless ($admin) class="hs-label" @endunless>{{ $q->label }} @if ($q->is_required && ! $admin)*@elseif (! $admin)<span class="font-normal text-stone-500">({{ $q->max_choices ? __('Choose at most :count.', ['count' => $q->max_choices]) : __('Optional') }})</span>@endif</legend>
                <div style="display:flex;flex-direction:column">
                    @foreach (array_values($choices) as $n => $text)
                        <label style="display:flex;align-items:center;gap:10px;min-height:{{ $admin ? 28 : 40 }}px;cursor:pointer;font-weight:400" @unless ($admin) class="text-[15px]" @endunless wire:key="{{ $fid }}-{{ $n }}"><input type="checkbox" @if ($admin) class="cb" @else class="size-5 shrink-0 accent-[var(--color-accent)]" @endif {{ $bind }}="{{ $key }}.{{ $n }}"> {{ $text }}</label>
                    @endforeach
                </div>
            </fieldset>
        @else
        <label for="{{ $fid }}" @unless ($admin) class="hs-label" @endunless>{{ $q->label }} @if ($q->is_required && ! $admin)*@elseif (! $admin)<span class="font-normal text-stone-500">({{ __('Optional') }})</span>@endif</label>
        @if (in_array($q->kind, ['choice', 'yesno'], true))
            <select id="{{ $fid }}" {{ $bind }}="{{ $key }}" class="{{ $class }}" @error($key) aria-invalid="true" aria-describedby="{{ $fid }}-error" @enderror>
                <option value="">{{ __('Please choose') }}</option>
                @foreach ($choices as $value => $text)<option value="{{ $value }}">{{ $text }}</option>@endforeach
            </select>
        @elseif ($q->kind === 'long')
            <textarea id="{{ $fid }}" rows="2" maxlength="500" wire:model="{{ $key }}" class="{{ $class }}" @unless ($admin) style="height:auto" @endunless @error($key) aria-invalid="true" aria-describedby="{{ $fid }}-error" @enderror></textarea>
        @else
            <input id="{{ $fid }}" type="{{ $q->kind === 'date' ? 'date' : 'text' }}" @if ($q->kind === 'text') maxlength="120" @endif wire:model="{{ $key }}" class="{{ $class }}" @error($key) aria-invalid="true" aria-describedby="{{ $fid }}-error" @enderror>
        @endif
        @endif
        @if ($q->help)<p class="{{ $admin ? 'help' : 'mt-1 text-[13px] text-stone-500' }}">{{ $q->help }}</p>@endif
        @error($key)<p id="{{ $fid }}-error" class="{{ $admin ? 'err' : 'hs-error' }}">{{ $message }}</p>@enderror
    </div>
@endforeach
