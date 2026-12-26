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
                {{-- Extra (not in the design): several providers, tried from top to bottom. --}}
                <x-admin.settings-card title="SMS providers" sub="Add any SMS company that has a web API, local or global. The shop sends through the first one that is on.">
                    <x-admin.account-list :rows="$providers" :editing="$editing" noun="provider">
                        <p class="help">A provider that does not answer is tried last for 5 minutes. If a provider sent the SMS but its answer got lost, the customer may get it twice.</p>
                    </x-admin.account-list>
                    @if ($demo)<x-admin.settings-switch label="Demo: only write messages to the log" help="Nothing is sent while this is on." wire:model="onlyLog" />@endif
                </x-admin.settings-card>

                <x-admin.settings-card :title="$editing === '' ? 'New SMS provider' : 'Edit: '.$name" wire:key="form-{{ $editing }}">
                    <x-admin.company-steps :companies="$companies" :chosen="$company" error-box="customUrl" last="Press Save. Then use Send test below and check that the phone got the SMS." />
                    @if ($company !== '')
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
                        <x-admin.settings-field label="Name" for="name" error="name">
                            <input id="name" class="input" type="text" wire:model="name" maxlength="60" placeholder="Your own name for it">
                        </x-admin.settings-field>
                        @if (($chosen['sender'] ?? 'required') !== 'none')
                        <x-admin.settings-field :label="($chosen['sender'] ?? '') === 'optional' ? 'Sender ID (if you have one)' : 'Sender ID'" for="senderId" error="senderId">
                            <input id="senderId" class="input" type="text" wire:model="senderId" placeholder="Number or brand, if they gave you one">
                        </x-admin.settings-field>
                        @endif
                        <x-admin.settings-field :label="$chosen['key'] ?? 'API key, token or username'" for="apiKey" error="apiKey">
                            <input id="apiKey" class="input" type="password" wire:model="apiKey" autocomplete="new-password" placeholder="{{ $apiKeySaved ? '•••••••• saved — type to replace' : '' }}">
                        </x-admin.settings-field>
                        @if (! $chosen || $chosen['secret'])
                        <x-admin.settings-field :label="$chosen['secret'] ?? 'Second secret or password (if any)'" for="apiSecret" error="apiSecret">
                            <input id="apiSecret" class="input" type="password" wire:model="apiSecret" autocomplete="new-password" placeholder="{{ $apiSecretSaved ? '•••••••• saved — type to replace' : '' }}">
                        </x-admin.settings-field>
                        @endif
                    </div>
                    <x-admin.technical-details :custom="! $chosen" :boxes="['customUrl', 'customMethod', 'customFields', 'customHeaders', 'customSuccess']">
                    {{-- Extra (not in the design): any provider with a web API, copied from its API page. --}}
                    <x-admin.settings-field label="API address" for="customUrl" error="customUrl" help="The address for sending one SMS, from the provider's API page.">
                        <input id="customUrl" class="input" type="url" wire:model="customUrl" placeholder="https://api.example.com/send">
                    </x-admin.settings-field>
                    <x-admin.settings-field label="How it is sent" for="customMethod" error="customMethod">
                        <select id="customMethod" class="input" wire:model="customMethod">
                            @foreach ($methods as $key => $label)<option value="{{ $key }}" wire:key="meth-{{ $key }}">{{ $label }}</option>@endforeach
                        </select>
                    </x-admin.settings-field>
                    <x-admin.settings-field label="Fields" for="customFields" error="customFields" help="One per line: the provider's name for it = what to send. Keep the API key out of here: write {api_key}.">
                        <textarea id="customFields" class="input" rows="5" wire:model="customFields" spellcheck="false" style="font-family:ui-monospace,Consolas,monospace;font-size:13px"></textarea>
                    </x-admin.settings-field>
                    <p class="help">Tags: <span class="code">{phone}</span> 01XXXXXXXXX, <span class="code">{phone88}</span> 8801XXXXXXXXX, <span class="code">{phoneplus}</span> +8801XXXXXXXXX, <span class="code">{message}</span>, <span class="code">{type}</span> text or unicode, <span class="code">{sender}</span>, <span class="code">{api_key}</span>, <span class="code">{api_secret}</span>, <span class="code">{basic_auth}</span> both keys together for "Basic" sign-in</p>
                    <x-admin.settings-field label="Headers (only if the provider asks for them)" for="customHeaders" error="customHeaders">
                        <textarea id="customHeaders" class="input" rows="2" wire:model="customHeaders" spellcheck="false" placeholder="Authorization = Bearer {api_key}" style="font-family:ui-monospace,Consolas,monospace;font-size:13px"></textarea>
                    </x-admin.settings-field>
                    <x-admin.settings-field label="Text in the answer when it worked" for="customSuccess" error="customSuccess" help="Choose words that are only in a good answer. Without them the message counts as not sent. Several are possible: queued | accepted">
                        <input id="customSuccess" class="input" type="text" wire:model="customSuccess" placeholder="&quot;status&quot;:&quot;success&quot;">
                    </x-admin.settings-field>
                    </x-admin.technical-details>
                    <x-admin.account-limits unit="SMS" :plan="$chosen['plan'] ?? null" price />
                    <p class="help">Long messages count as 2 or more SMS, as the companies charge them.</p>
                    @unless ($chosen)<p class="help">Save, then use Send test below. Step by step: docs/guides/SMS.md. If they have an IP whitelist, add this server's IP to it.</p>@endunless
                    @endif
                </x-admin.settings-card>

                <x-admin.settings-card title="Template: order confirmed">
                    {{-- Extras (not in the design). --}}
                    <x-admin.settings-field label="Message language" for="language" error="language" help="Bangla SMS hold up to 70 characters per part; English 160.">
                        <select id="language" class="input" wire:model.live="language">
                            <option value="bn">বাংলা (Bangla)</option>
                            <option value="en">English</option>
                        </select>
                    </x-admin.settings-field>
                    <x-admin.settings-field label="Message" for="t-main" error="templates.{{ $tplKey }}" help="Tags in curly brackets are filled in automatically. Charged as about {{ $parts[$tplKey] ?? 1 }} SMS.">
                        <textarea id="t-main" class="input" rows="3" wire:model.live.debounce.800ms="templates.{{ $tplKey }}" maxlength="480" wire:key="tpl-{{ $tplKey }}"></textarea>
                    </x-admin.settings-field>
                    <div style="display:flex;gap:12px;flex-wrap:wrap">
                        <label class="field" style="flex:1 1 200px" for="testPhone"><span>Send a test{{ $editing !== '' ? ' through '.$name : '' }} to</span><input id="testPhone" class="input" type="text" inputmode="tel" wire:model="testPhone" wire:keydown.enter.prevent="sendTest" placeholder="01XXXXXXXXX"></label>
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
                                            <textarea id="t-{{ $event }}-{{ $loc }}" class="input" rows="3" wire:model.live.debounce.800ms="templates.{{ $event }}_{{ $loc }}" style="font-size:13px" maxlength="480"></textarea>
                                            <span class="help">Charged as about {{ $parts[$event.'_'.$loc] ?? 1 }} SMS</span>
                                        </x-admin.settings-field>
                                    @endforeach
                                </div></div>
                            </div>
                        @endforeach
                    </div>
                </x-admin.settings-card>
            </div>

            <div style="flex:0 1 340px;min-width:0;display:flex;flex-direction:column;gap:20px">
                <x-admin.settings-card title="Spend less" pad="16px" sub="English messages, only for shipped and cancelled orders. You see every change before you save.">
                    <div><button type="button" class="btn btn-outline btn-sm" wire:click="suggestSavings">Suggested savings</button></div>
                    @if ($savings !== [])
                        <div class="banner-note" role="status"><div>@foreach ($savings as $line)<p>{{ $line }}</p>@endforeach<p class="help">Not saved yet. Press Save to keep this, or reload the page to undo it.</p></div></div>
                    @endif
                </x-admin.settings-card>

                <x-admin.sending-limits what="Order SMS" kept="verification codes" :when-full="$whenFull">
                    <x-admin.settings-field :label="'Budget for all SMS a month ('.\App\Domain\Support\Money::symbol().')'" for="budget" error="budget">
                        <input id="budget" class="input" type="text" inputmode="decimal" wire:model="budget" placeholder="No budget">
                    </x-admin.settings-field>
                    @if ($budgetNow)<p class="help">Used {{ \App\Domain\Support\Money::format($budgetNow['used']) }} of {{ \App\Domain\Support\Money::format($budgetNow['max']) }}. Starts again on {{ $budgetNow['ends']->format('j M') }}.</p>@endif
                    @if ($budgetNow && $noPrice !== [])<div class="banner-note bad" role="status"><span>The budget cannot count {{ implode(', ', $noPrice) }}: enter the price of one SMS there.</span></div>@endif
                    <x-admin.settings-field label="Budget starts on day" for="budgetDay" error="budgetDay">
                        <input id="budgetDay" class="input" type="number" min="1" max="28" wire:model="budgetDay">
                    </x-admin.settings-field>
                </x-admin.sending-limits>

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
                                <span @class(['chip', 'c-delivered' => $m->status === 'sent', 'c-failed' => $m->status === 'failed', 'c-draft' => ! in_array($m->status, ['sent', 'failed'])])>{{ ['limited' => 'limit reached', 'waiting' => 'waiting for room'][$m->status] ?? $m->status }}</span>
                                @if ($m->status === 'sent')<div class="help">{{ \App\Domain\Messaging\SmsProviders::label($m->provider) }}@if ($before = array_keys($m->provider_response['failed_before'] ?? [])), after {{ implode(', ', array_map(\App\Domain\Messaging\SmsProviders::label(...), $before)) }} failed @endif</div>@endif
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
