@php
    $svg = 'fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"';
@endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end"><div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Telegram</h1></div><div style="display:flex;gap:12px;flex-wrap:wrap"></div></div>

    <form wire:submit="save" style="display:flex;flex-direction:column;gap:20px">
        <div style="display:flex;flex-wrap:wrap;gap:20px;align-items:flex-start">
            <div style="flex:1 1 480px;min-width:0;display:flex;flex-direction:column;gap:20px">
                <x-admin.settings-card title="Bot">
                    <x-admin.settings-field label="Bot token" for="tg-token" error="token" :help="$tokenSaved ? 'Create one with @BotFather. Saved: leave empty to keep it.' : 'Create one with @BotFather'">
                        <input id="tg-token" class="input" type="password" wire:model="token" autocomplete="off" placeholder="{{ $tokenSaved ? '•••••••••••••••• saved' : '123456789:ABCdef…' }}">
                    </x-admin.settings-field>
                    <x-admin.settings-field label="Chat ID" for="tg-chat" error="chatId">
                        @if ($chats)
                            <select id="tg-chat" class="input" wire:model="chatId">
                                <option value="">Choose…</option>
                                @foreach ($chats as $id => $name)<option value="{{ $id }}">{{ $name }} ({{ $id }})</option>@endforeach
                            </select>
                        @else
                            <input id="tg-chat" class="input" type="text" wire:model="chatId" placeholder="Press Find my group">
                        @endif
                    </x-admin.settings-field>
                    <div style="display:flex;gap:12px;align-items:center;flex-wrap:wrap">
                        @if ($enabled && $tokenSaved && $chatId !== '')<span class="chip c-active">Connected</span>@else<span class="chip c-draft">Not connected</span>@endif
                        <button type="button" wire:click="sendTest" wire:loading.attr="disabled" wire:target="sendTest" class="btn btn-outline btn-sm"><svg class="i" width="18" height="18" viewBox="0 0 24 24" {!! $svg !!}><path d="M7.9 20A9 9 0 1 0 4 16.1L2 22Z"></path></svg> Send test message</button>
                        {{-- Extra (not in the design): fills in the chat ID for you. --}}
                        <button type="button" wire:click="findChats" wire:loading.attr="disabled" wire:target="findChats" class="btn btn-ghost btn-sm">Find my group</button>
                    </div>
                    @if ($result)
                        <div @class(['banner-note', 'good' => $resultOk, 'bad' => ! $resultOk]) role="status"><span>{{ $result }}</span></div>
                    @endif
                    {{-- Extras (not in the design). --}}
                    <x-admin.settings-switch label="Send alerts to Telegram" help="Everyone in the group (owner, customer care, packing team) gets a message the moment it happens." wire:model="enabled" />
                    <p class="help">Add your bot to your team group, send any message there (e.g. “hi”), then press Find my group. Messages include the customer's name, phone, address and items, so keep the group to your own team.</p>
                </x-admin.settings-card>
            </div>

            <div style="flex:0 1 340px;min-width:0;display:flex;flex-direction:column;gap:20px">
                <x-admin.settings-card title="Notify me about" pad="16px">
                    @foreach ($allEvents as $key => $label)
                        <x-admin.settings-switch :label="$label" value="{{ $key }}" wire:model="events" wire:key="tg-ev-{{ $key }}" />
                    @endforeach
                </x-admin.settings-card>
            </div>
        </div>

        <x-admin.settings-save-bar />
    </form>
</div>
