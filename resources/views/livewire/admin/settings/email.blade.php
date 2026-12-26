@php
    $svg = 'fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"';
@endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end"><div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Email</h1></div><div style="display:flex;gap:12px;flex-wrap:wrap"></div></div>

    <form wire:submit="save" style="display:flex;flex-direction:column;gap:20px">
        <div style="display:flex;flex-wrap:wrap;gap:20px;align-items:flex-start">
            <div style="flex:1 1 480px;min-width:0;display:flex;flex-direction:column;gap:20px">
                <x-admin.settings-card title="Sender">
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
                        <x-admin.settings-field label="From name" for="em-name" error="fromName">
                            <input id="em-name" class="input" type="text" wire:model="fromName">
                        </x-admin.settings-field>
                        <x-admin.settings-field label="From email" for="em-from" error="fromAddress">
                            <input id="em-from" class="input" type="email" wire:model="fromAddress" placeholder="hello@myshop.com">
                        </x-admin.settings-field>
                    </div>
                    <x-admin.settings-field label="Reply-to" for="em-reply" error="replyTo">
                        <input id="em-reply" class="input" type="email" wire:model="replyTo" placeholder="{{ $fromAddress !== '' ? $fromAddress : 'Same as the from email' }}">
                    </x-admin.settings-field>
                </x-admin.settings-card>

                {{-- Extra (not in the design): several accounts, tried from top to bottom. --}}
                <x-admin.settings-card title="Email accounts" sub="Add any email service that has SMTP, local or global. The shop sends through the first one that is on.">
                    <x-admin.account-list :rows="$accounts" :editing="$editing">
                        <p class="help">For example when a free account has used up its emails for today. The "From email" must be allowed at every account.</p>
                    </x-admin.account-list>
                </x-admin.settings-card>

                <x-admin.settings-card :title="$editing === '' ? 'New SMTP account' : 'SMTP: '.$host" wire:key="form-{{ $editing }}">
                    <x-admin.company-steps :companies="$companies" :chosen="$company" error-box="host" :last="'Choose “Send with SMTP” below, press Save, then Send test email, and check that it arrived.'" />
                    @if ($company !== '')
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
                        @if (! $chosen || $chosen['username'])
                        <x-admin.settings-field :label="$chosen['username'] ?? 'Username'" for="em-user" error="username">
                            <input id="em-user" class="input" type="text" wire:model="username" autocomplete="off">
                        </x-admin.settings-field>
                        @endif
                        <x-admin.settings-field :label="$chosen['password'] ?? 'Password'" for="em-pass" error="password">
                            <input id="em-pass" class="input" type="password" wire:model="password" autocomplete="new-password" placeholder="{{ $passwordSaved ? '•••••••• saved — type to replace' : '' }}">
                        </x-admin.settings-field>
                    </div>
                    <x-admin.technical-details :custom="! $chosen" :boxes="['host', 'port', 'encryption']">
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
                        <x-admin.settings-field label="Host" for="em-host" error="host">
                            <input id="em-host" class="input" type="text" wire:model="host" placeholder="smtp.gmail.com">
                        </x-admin.settings-field>
                        <x-admin.settings-field label="Port" for="em-port" error="port">
                            <input id="em-port" class="input" type="text" inputmode="numeric" wire:model="port" placeholder="587">
                        </x-admin.settings-field>
                        <x-admin.settings-field label="Encryption" for="em-enc" error="encryption">
                            <select id="em-enc" class="input" wire:model="encryption">
                                <option value="tls">TLS</option>
                                <option value="ssl">SSL</option>
                            </select>
                        </x-admin.settings-field>
                    </div>
                    </x-admin.technical-details>
                    <x-admin.account-limits unit="Emails" :plan="$chosen['plan'] ?? null" />
                    <div><button type="button" wire:click="sendTest" wire:loading.attr="disabled" wire:target="sendTest" class="btn btn-outline" title="Sends to your own email address"><svg class="i" width="18" height="18" viewBox="0 0 24 24" {!! $svg !!}><rect x="2" y="4" width="20" height="16" rx="2"></rect><path d="m22 7-10 5L2 7"></path></svg> Send test email</button></div>
                    @endif
                    @if ($testResult)
                        <div @class(['banner-note', 'good' => $testOk, 'bad' => ! $testOk]) role="status"><span>{{ $testResult }}</span></div>
                    @endif
                </x-admin.settings-card>

                {{-- Extra (not in the design): switch real sending on or off. --}}
                <x-admin.settings-card title="Sending method" sub="Any email service works: your hosting's email account, Gmail (with an app password), Zoho, Brevo, Amazon SES…">
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:12px">
                        <label class="opt"><input type="radio" value="off" wire:model.live="mailer" class="cb"> <span><span class="v" style="display:block">Off</span><span class="help">Emails are only written to the log.</span></span></label>
                        <label class="opt"><input type="radio" value="smtp" wire:model.live="mailer" class="cb"> <span><span class="v" style="display:block">Send with SMTP</span><span class="help">Real emails through your mail server.</span></span></label>
                    </div>
                    <p class="help">Used for staff password resets and invitations, and for the customer emails you switch on.</p>
                </x-admin.settings-card>
            </div>

            <div style="flex:0 1 340px;min-width:0;display:flex;flex-direction:column;gap:20px">
                <x-admin.sending-limits what="Order emails" kept="password resets" :when-full="$whenFull">
                    @if ($waiting + $skipped > 0)<div class="banner-note" role="status"><span>{{ $waiting }} waiting for room. {{ $skipped }} skipped in the last 7 days.</span></div>@endif
                </x-admin.sending-limits>

                <x-admin.settings-card title="Customer emails" pad="16px">
                    @foreach (\App\Domain\Messaging\OrderEmails::EVENTS as $event => [$label, $when])
                        <div class="row"><div style="min-width:0"><p class="v">{{ $label }}</p><p class="help">{{ $when }}</p></div><label class="swl"><input type="checkbox" wire:model="notify.{{ $event }}" aria-label="{{ $label }}"><span class="sw"></span></label></div>
                        @if ($event !== 'request_answered')<details><summary class="help" style="cursor:pointer">{{ ($texts[$event] ?? '') !== '' ? 'Your own words are used' : 'Use your own words' }}</summary><textarea class="input" rows="3" maxlength="500" wire:model="texts.{{ $event }}" aria-label="Your own words: {{ $label }}" placeholder="Empty = our text. The order number, products and button are added for you." style="margin-top:8px"></textarea>@error('texts.'.$event)<span class="err">{{ $message }}</span>@enderror</details>@endif
                    @endforeach
                    <p class="help">Only customers who give an email address get these. They need "Send with SMTP" to be on.</p>
                    @if ($lastFailed)<div class="banner-note bad" role="status"><span>An email could not be sent on {{ $lastFailed->created_at->format('d M, g:i a') }}: {{ $lastFailed->error }}</span></div>@endif
                </x-admin.settings-card>
            </div>
        </div>

        <x-admin.settings-save-bar />
    </form>
</div>
