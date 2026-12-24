@php
    $x = '<svg class="i i-sm" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"></path></svg>';
    $soon = 'Coming soon';
@endphp
{{-- The design's blocks of Settings → Order management. The order-number prefix, labels, cancel reasons, cancels and returns work;
     the other controls are shown disabled ("Coming soon") so the page matches the design without faking anything. --}}
<form wire:submit="save" style="display:flex;flex-direction:column;gap:20px">
    <div style="display:flex;flex-wrap:wrap;gap:20px;align-items:flex-start">
        <div style="flex:1 1 520px;min-width:0;display:flex;flex-direction:column;gap:20px">
            <x-admin.settings-card title="Order numbers">
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
                    <x-admin.settings-field label="Prefix" for="om-prefix" error="orderPrefix">
                        <input id="om-prefix" class="input" type="text" wire:model.live.debounce.400ms="orderPrefix" maxlength="4" autocomplete="off" style="text-transform:uppercase" title="1–4 English letters. New orders get a number like {{ strtoupper($orderPrefix ?: 'BZ') }}-7K3M9Q2X; old orders keep theirs.">
                    </x-admin.settings-field>
                    <x-admin.settings-field label="Start from" for="om-start">
                        <input id="om-start" class="input" type="text" inputmode="numeric" value="" placeholder="Random" disabled title="Order numbers are random so nobody can guess other orders. A starting number is not used.">
                    </x-admin.settings-field>
                </div>
            </x-admin.settings-card>

            <x-admin.settings-card title="Workflow">
                <x-admin.settings-switch label="Confirm new orders automatically" help="Skip the Pending step for paid or low-risk orders" disabled :title="$soon" />
                <x-admin.settings-switch label="Hold high-risk orders" help="Put orders with 70%+ fraud score on hold" disabled :title="$soon" />
                <x-admin.settings-switch label="Reduce stock when order is confirmed" help="Otherwise when shipped" disabled :title="$soon" />
                <x-admin.settings-switch label="Send SMS when status changes" disabled :title="$soon" />
            </x-admin.settings-card>

            @foreach ([
                ['labels', 'newLabel', 'Order labels', 'Your own notes on an order, such as "Gift packed". Staff tick them on the order. They do not change its status, stock or money.', 'Add a label', $labels],
                ['reasons', 'newReason', 'Cancellation reasons', 'Staff can pick one when they cancel an order. It is saved in the order history.', 'Add a reason', $reasons],
            ] as [$list, $typed, $title, $about, $adder, $texts])
                <x-admin.settings-card :title="$title" :sub="$about" wire:key="words-{{ $list }}">
                    @if ($texts)
                        <div style="display:flex;gap:8px;flex-wrap:wrap">
                            @foreach ($texts as $i => $text)
                                <span class="tag" wire:key="{{ $list }}-{{ md5((string) $text) }}">{{ $text }} <button type="button" wire:click="remove('{{ $list }}', {{ $i }})" aria-label="Remove {{ $text }}" style="display:inline-flex;vertical-align:middle">{!! $x !!}</button></span>
                            @endforeach
                        </div>
                    @endif
                    <x-admin.settings-field :label="$adder" for="om-{{ $list }}" :error="$typed">
                        <div style="display:flex;gap:8px"><input id="om-{{ $list }}" class="input" type="text" wire:model="{{ $typed }}" wire:keydown.enter.prevent="add('{{ $list }}')" maxlength="{{ \App\Domain\Orders\OrderWords::MAX_LENGTH }}" autocomplete="off"><button type="button" class="btn btn-outline" wire:click="add('{{ $list }}')">Add</button></div>
                    </x-admin.settings-field>
                </x-admin.settings-card>
            @endforeach
        </div>

        <div style="flex:0 1 340px;min-width:0;display:flex;flex-direction:column;gap:20px">
            <x-admin.settings-card title="Cancels and returns" sub="Customers ask on the Track order page. You answer in Customer requests.">
                <x-admin.settings-switch label="Allow customers to cancel" help="At once before you confirm the order. After that, until it is sent, they ask you." wire:model="customerCancel" />
                <x-admin.settings-switch label="Allow customers to request returns" help="Returns and exchanges, with photos" wire:model="customerReturns" />
                <x-admin.settings-field label="Return window (days)" for="om-return" error="returnDays" help="Counted from the day of delivery">
                    <input id="om-return" class="input" type="text" inputmode="numeric" wire:model="returnDays" maxlength="3">
                </x-admin.settings-field>
            </x-admin.settings-card>

            <x-admin.settings-card title="Invoice">
                <x-admin.settings-switch label="Show prices on packing slip" disabled :title="$soon" />
                <x-admin.settings-switch label="Print QR code to track order" disabled :title="$soon" />
            </x-admin.settings-card>
        </div>
    </div>

    <x-admin.settings-save-bar />
</form>
