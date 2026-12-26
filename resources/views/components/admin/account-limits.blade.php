{{-- Limits of the account on the page (HasSendingLimits). Extra, not in the design; built from its fields. --}}
@props(['unit', 'plan' => null, 'price' => false])
<div>
    <p class="v">Sending limits (optional)</p>
    <p class="help">Leave them empty for no limit. If you set one and it is reached, the next account is used.</p>
    @if ($plan)<p class="help">* {{ $plan }} Plans change: check your own.</p>@endif
</div>
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:16px">
    @foreach (['limitDay' => 'a day', 'limitWeek' => 'a week', 'limitMonth' => 'a month'] as $field => $label)
        <x-admin.settings-field :label="$unit.' '.$label" :for="$field" :error="$field">
            <input id="{{ $field }}" class="input" type="text" inputmode="numeric" wire:model="{{ $field }}" placeholder="No limit">
        </x-admin.settings-field>
    @endforeach
    <x-admin.settings-field label="Month starts on day" for="monthDay" error="monthDay">
        <input id="monthDay" class="input" type="number" min="1" max="28" wire:model="monthDay">
    </x-admin.settings-field>
    @if ($price)
        <x-admin.settings-field :label="'Price of one SMS ('.\App\Domain\Support\Money::symbol().')'" for="price" error="price" help="Round up: 0.305 is 0.31.">
            <input id="price" class="input" type="text" inputmode="decimal" wire:model="price" placeholder="0.36">
        </x-admin.settings-field>
    @endif
</div>
