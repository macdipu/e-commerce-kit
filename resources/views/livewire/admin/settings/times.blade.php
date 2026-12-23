@php use App\Domain\Handover\Models\TimeSlot; use App\Domain\Handover\OpeningHours; @endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end">
        <div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Opening &amp; times</h1></div>
        @if ($hours)
            <div style="display:flex;gap:12px;align-items:center;flex-wrap:wrap">
                <span class="chip {{ $open ? 'c-paid' : 'c-cancelled' }}">{{ $paused ? 'Not taking orders' : ($open ? 'Open now' : 'Closed now') }}</span>
                <button type="button" wire:click="togglePause" class="btn {{ $paused ? 'btn-primary' : 'btn-danger' }}" @unless ($paused) wire:confirm="Stop taking orders on the website? It opens again by itself tomorrow morning." @endunless>{{ $paused ? 'Take orders again' : 'Stop taking orders' }}</button>
            </div>
        @endif
    </div>
    <form wire:submit="save" style="display:flex;flex-direction:column;gap:20px">
        @if ($hours)
            <x-admin.settings-card title="Opening hours">
                <p class="help">Outside these hours the website shows when you open again and takes no orders, except for a later time if you offer times. Staff can always add an order. Closing after midnight is fine: 18:00 to 02:00.</p>
                @error('week')<p class="err">{{ $message }}</p>@enderror
                @foreach (OpeningHours::DAYS as $day => $name)
                    <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:center" wire:key="day-{{ $day }}">
                        <label style="display:flex;gap:10px;align-items:center;width:130px"><input type="checkbox" class="cb" wire:model.live="week.{{ $day }}.open"><span class="v">{{ $name }}</span></label>
                        @if ($week[$day]['open'])
                            <div style="display:flex;gap:10px;align-items:center;flex:0 1 330px;min-width:290px">
                                <input type="time" class="input" style="flex:1;min-width:0;padding-inline:10px" wire:model="week.{{ $day }}.from" aria-label="{{ $name }} opens"> <span class="help">to</span>
                                <input type="time" class="input" style="flex:1;min-width:0;padding-inline:10px" wire:model="week.{{ $day }}.until" aria-label="{{ $name }} closes">
                            </div>
                            @error("week.$day.from")<p class="err">{{ $message }}</p>@enderror @error("week.$day.until")<p class="err">{{ $message }}</p>@enderror
                        @else
                            <span class="help">Closed</span>
                        @endif
                    </div>
                @endforeach
            </x-admin.settings-card>
        @endif
        @if ($times)
            <x-admin.settings-card title="Times customers can choose">
                <x-slot:actions><button type="button" wire:click="addSlot" class="btn btn-outline btn-sm">Add time</button></x-slot:actions>
                @forelse ($ranges as $i => $range)
                    <div class="ocard" style="padding:14px;display:flex;flex-direction:column;gap:12px" wire:key="slot-{{ $range['id'] ?? 'new-'.$i }}">
                        <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end">
                            <label class="field" style="width:138px"><span>From</span><input type="time" class="input" style="padding-inline:10px" wire:model="ranges.{{ $i }}.starts">@error("ranges.$i.starts")<span class="err">{{ $message }}</span>@enderror</label>
                            <label class="field" style="width:138px"><span>To</span><input type="time" class="input" style="padding-inline:10px" wire:model="ranges.{{ $i }}.ends">@error("ranges.$i.ends")<span class="err">{{ $message }}</span>@enderror</label>
                            <label class="field" style="width:220px"><span>For</span><select class="input" wire:model="ranges.{{ $i }}.for">@foreach (TimeSlot::FOR as $key => $name)<option value="{{ $key }}">{{ $name }}</option>@endforeach</select></label>
                            <label class="field" style="width:130px"><span>Most orders</span><input type="text" inputmode="numeric" class="input" wire:model="ranges.{{ $i }}.max" placeholder="No limit">@error("ranges.$i.max")<span class="err">{{ $message }}</span>@enderror</label>
                            <button type="button" wire:click="removeSlot({{ $i }})" class="btn btn-ghost btn-sm">Remove</button>
                        </div>
                        <div style="display:flex;flex-wrap:wrap;gap:14px">@foreach (OpeningHours::DAYS as $day => $name)<label style="display:flex;gap:6px;align-items:center"><input type="checkbox" class="cb" value="{{ $day }}" wire:model="ranges.{{ $i }}.days"><span>{{ substr($name, 0, 3) }}</span></label>@endforeach</div>
                        @error("ranges.$i.days")<p class="err">{{ $message }}</p>@enderror
                    </div>
                @empty
                    <p class="help">No times yet, so customers are not asked. Add one, such as 4 pm to 6 pm.</p>
                @endforelse
                <x-admin.settings-switch label="Allow “as soon as possible”" help="Off: every customer must choose a time." wire:model="asap" />
                <div style="display:flex;flex-wrap:wrap;gap:16px">
                    <x-admin.settings-field label="Days ahead" for="daysAhead" error="daysAhead" help="0 = today only."><input id="daysAhead" class="input" type="text" inputmode="numeric" wire:model="daysAhead"></x-admin.settings-field>
                    <x-admin.settings-field label="Minutes you need before a time starts" for="leadMinutes" error="leadMinutes"><input id="leadMinutes" class="input" type="text" inputmode="numeric" wire:model="leadMinutes"></x-admin.settings-field>
                </div>
            </x-admin.settings-card>
        @endif
        <x-admin.settings-save-bar />
    </form>
</div>
