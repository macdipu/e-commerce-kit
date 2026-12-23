@props(['age'])
@if ($age)
    <div {{ $attributes }}>
        <label class="flex cursor-pointer items-start gap-2.5 px-1 text-[14px] text-[#444]">
            <input id="ageConfirmed" type="checkbox" wire:model="ageConfirmed" class="mt-0.5 size-[18px] shrink-0 accent-[var(--accent)]" @error('ageConfirmed') aria-invalid="true" @enderror>
            <span>{{ __('I am at least :age years old.', ['age' => $age]) }}</span>
        </label>
        @error('ageConfirmed')<p class="hs-error">{{ __('Please confirm that you are at least :age years old.', ['age' => $age]) }}</p>@enderror
    </div>
@endif
