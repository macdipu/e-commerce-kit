@php
    $svg = 'fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"';
    $designLabels = ['order_placed' => 'Order placed', 'order_confirmed' => 'Order confirmed', 'order_ready' => 'Ready to collect from the shop', 'order_shipped' => 'Shipped with tracking ID', 'order_delivered' => 'Delivered', 'order_cancelled' => 'Cancelled'];
    $tplKey = 'order_confirmed_'.($language === 'en' ? 'en' : 'bn');
@endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end"><div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">SMS</h1></div><div style="display:flex;gap:12px;flex-wrap:wrap"></div></div>

    <form wire:submit="save" style="display:flex;flex-direction:column;gap:20px">
        <div style="display:flex;flex-wrap:wrap;gap:20px;align-items:flex-start">
            <div style="flex:1 1 480px;min-width:0;display:flex;flex-direction:column;gap:20px">
                <x-admin.settings-card title="SMS provider">
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
                        <x-admin.settings-field label="Provider" for="driver" error="driver">
                            <select id="driver" class="input" wire:model.live="driver">
                                <option value="bulksmsbd">BulkSMSBD</option>
                                @if ($demo)<option value="log">Demo: write messages to the log only</option>@endif
                            </select>
                        </x-admin.settings-field>
                        <x-admin.settings-field label="Sender ID" for="senderId" error="senderId">
                            <input id="senderId" class="input" type="text" wire:model="senderId" placeholder="e.g. 8809617xxxxxx or your brand">
                        </x-admin.settings-field>
                    </div>
                    <x-admin.settings-field label="API key" for="apiKey" error="apiKey">
                        @if ($apiKeyEnv)
                            <input class="input" type="text" value="Set in the .env file" disabled>
                        @else
                            <input id="apiKey" class="input" type="password" wire:model="apiKey" autocomplete="off" placeholder="{{ $apiKeySaved ? '•••••••• saved — type to replace' : '' }}">
                        @endif
                    </x-admin.settings-field>
                    <div style="display:flex;gap:12px;align-items:center;flex-wrap:wrap">
                        @if ($available)<span class="chip c-active">Connected</span>@else<span class="chip c-draft">Not connected</span>@endif
                        @if ($balance)
                            <span class="sub">Balance: <b>{{ $balance }}</b></span>
                        @else
                            <button type="button" wire:click="checkBalance" class="btn btn-ghost btn-sm">Check balance</button>
                        @endif
                    </div>
                    {{-- Extras (not in the design). --}}
                    <x-admin.settings-field label="Message language" for="language" error="language" help="Bangla SMS hold up to 70 characters per part; English 160.">
                        <select id="language" class="input" wire:model.live="language">
                            <option value="bn">বাংলা (Bangla)</option>
                            <option value="en">English</option>
                        </select>
                    </x-admin.settings-field>
                    <p class="help">E-Commerce Kit sends SMS through <a href="https://bulksmsbd.net/" target="_blank" rel="noopener noreferrer" class="link">Bulk SMS BD</a>. Get your API key and sender ID from their dashboard, and add this server's IP to their IP whitelist. We are not sponsored by them: it is the provider we have tested end to end. Other providers need a developer to add a driver (see docs/guides/SMS.md).</p>
                </x-admin.settings-card>

                <x-admin.settings-card title="Template: order confirmed">
                    <x-admin.settings-field label="Message" for="t-main" error="templates.{{ $tplKey }}" help="Tags in curly brackets are filled in automatically.">
                        <textarea id="t-main" class="input" rows="3" wire:model="templates.{{ $tplKey }}" maxlength="480" wire:key="tpl-{{ $tplKey }}"></textarea>
                    </x-admin.settings-field>
                    <div style="display:flex;gap:12px;flex-wrap:wrap">
                        <label class="field" style="flex:1 1 200px" for="testPhone"><span>Send a test to</span><input id="testPhone" class="input" type="text" inputmode="tel" wire:model="testPhone" wire:keydown.enter.prevent="sendTest" placeholder="01XXXXXXXXX"></label>
                        <div style="align-self:flex-end"><button type="button" wire:click="sendTest" wire:loading.attr="disabled" wire:target="sendTest" class="btn btn-outline"><svg class="i" width="18" height="18" viewBox="0 0 24 24" {!! $svg !!}><path d="M7.9 20A9 9 0 1 0 4 16.1L2 22Z"></path></svg> Send test</button></div>
                    </div>
                    @error('testPhone')<p class="err">{{ $message }}</p>@enderror
                    @if ($testResult)<div class="banner-note" role="status"><span>{{ $testResult }}</span></div>@endif
                </x-admin.settings-card>

                {{-- Extras (not in the design): every message text in both languages. --}}
                <x-admin.settings-card title="All message texts" sub="Edit each message in Bangla and English. Verification codes are always sent.">
                    <p class="help">Tags: <span class="code">{name}</span> <span class="code">{order}</span> <span class="code">{total}</span> <span class="code">{due}</span> <span class="code">{courier}</span> <span class="code">{tracking}</span> <span class="code">{shop}</span> <span class="code">{phone}</span>; for back-in-stock, pre-order and question texts: <span class="code">{product}</span> <span class="code">{link}</span>.</p>
                    <div>
                        @foreach ($events as $event => $def)
                            <div class="row" style="flex-direction:column;align-items:stretch;gap:10px" wire:key="ev-{{ $event }}" x-data="{ open: {{ $errors->has('templates.'.$event.'_bn') || $errors->has('templates.'.$event.'_en') ? 'true' : 'false' }} }">
                                <button type="button" class="v" style="display:flex;align-items:center;gap:6px;text-align:left" x-on:click="open = ! open" :aria-expanded="open">
                                    {{ $def['label'] }} <svg class="i i-sm" width="16" height="16" viewBox="0 0 24 24" {!! $svg !!}><path d="m6 9 6 6 6-6"></path></svg>
                                </button>
                                <div x-show="open" x-cloak><div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:12px">
                                    @foreach (['bn' => 'বাংলা', 'en' => 'English'] as $loc => $locLabel)
                                        <x-admin.settings-field :label="$locLabel" for="t-{{ $event }}-{{ $loc }}" error="templates.{{ $event }}_{{ $loc }}">
                                            <textarea id="t-{{ $event }}-{{ $loc }}" class="input" rows="3" wire:model="templates.{{ $event }}_{{ $loc }}" style="font-size:13px" maxlength="480"></textarea>
                                        </x-admin.settings-field>
                                    @endforeach
                                </div></div>
                            </div>
                        @endforeach
                    </div>
                </x-admin.settings-card>
            </div>

            <div style="flex:0 1 340px;min-width:0;display:flex;flex-direction:column;gap:20px">
                <x-admin.settings-card title="Send SMS when" pad="16px">
                    @foreach ($events as $event => $def)
                        <x-admin.settings-switch :label="$designLabels[$event] ?? $def['label']" wire:model="toggles.{{ $event }}" wire:key="tg-{{ $event }}" />
                    @endforeach
                </x-admin.settings-card>
            </div>
        </div>

        <x-admin.settings-save-bar />
    </form>

    {{-- Extra (not in the design): the message log, with retry for failed ones. --}}
    <section class="card" style="overflow:hidden;">
        <div class="card-h">Recent messages</div>
        <div class="scroll-x">
            <table class="tbl" style="min-width:640px">
                <thead><tr><th scope="col">When</th><th scope="col">To</th><th scope="col">Type</th><th scope="col">Message</th><th scope="col">Status</th><th scope="col"><span class="sr-only">Action</span></th></tr></thead>
                <tbody>
                    @forelse ($messages as $m)
                        <tr wire:key="sms-{{ $m->id }}">
                            <td style="white-space:nowrap" class="muted">{{ $m->created_at->diffForHumans() }}</td>
                            <td style="font-size:12.5px;white-space:nowrap">{{ \App\Domain\Support\Phone::mask($m->phone) }}</td>
                            <td style="font-size:12.5px">{{ $m->event }}</td>
                            <td class="muted" style="font-size:12.5px;max-width:360px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">{{ $m->event === 'otp' ? '•••••• (verification code)' : $m->body }}</td>
                            <td>
                                <span @class(['chip', 'c-delivered' => $m->status === 'sent', 'c-failed' => $m->status === 'failed', 'c-draft' => ! in_array($m->status, ['sent', 'failed'])])>{{ $m->status }}</span>
                                @if ($m->error)<div class="err" style="margin-top:2px">{{ $m->error }}</div>@endif
                            </td>
                            <td class="r">@if ($m->status === 'failed')<button type="button" wire:click="retry({{ $m->id }})" class="btn btn-ghost btn-xs">Retry</button>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><div class="empty">No messages yet.</div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($messages->hasPages())<div style="padding:14px 20px;border-top:1px solid var(--line)"><x-admin.list-pager :paginator="$messages" noun="messages" one="message" /></div>@endif
    </section>
</div>
