{{-- What happens when the limits are reached (HasSendingLimits). Extra, not in the design; built from its fields. --}}
@props(['kept', 'what', 'whenFull'])
<x-admin.settings-card title="When the limits are reached" pad="16px">
    {{ $slot }}
    <x-admin.settings-field :label="$what.' then'" for="whenFull" error="whenFull">
        <select id="whenFull" class="input" wire:model.live="whenFull">
            <option value="skip">are skipped</option>
            <option value="wait">wait and are sent later</option>
        </select>
    </x-admin.settings-field>
    @if ($whenFull === 'wait')
        <x-admin.settings-field label="Wait at most (hours)" for="waitHours" error="waitHours" help="Older ones are skipped.">
            <input id="waitHours" class="input" type="number" min="1" max="168" wire:model="waitHours">
        </x-admin.settings-field>
    @endif
    <x-admin.settings-field :label="'Keep for '.$kept.' (%)'" for="reserve" error="reserve" help="This part of every limit is not used for other messages.">
        <input id="reserve" class="input" type="number" min="0" max="90" wire:model="reserve">
    </x-admin.settings-field>
    <x-admin.settings-field label="Warn me at (%)" for="warnAt" error="warnAt" help="In the bell at the top, and on Telegram if you use it. Again when it is full.">
        <input id="warnAt" class="input" type="number" min="1" max="100" wire:model="warnAt">
    </x-admin.settings-field>
    <x-admin.settings-field label="The week starts on" for="weekStart" error="weekStart">
        <select id="weekStart" class="input" wire:model="weekStart">
            @foreach (\App\Domain\Messaging\SendingLimits::WEEK_STARTS as $day => $name)<option value="{{ $day }}">{{ $name }}</option>@endforeach
        </select>
    </x-admin.settings-field>
</x-admin.settings-card>
