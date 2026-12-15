@php
    $rows = [
        'per_phone_day' => ['Codes for one mobile number, per day', 'A real shopper rarely needs more than 2. Allows a typo and one "Send again".'],
        'per_ip_hour' => ['Codes from one internet connection, per hour', 'Stops one person trying many numbers. A family or office on the same Wi-Fi still fits.'],
        'signin_day' => ['Sign-in codes for the whole shop, per day', 'Signing in, new accounts and password resets. When it is used up, shoppers can still sign in with a password or order without signing in.'],
        'all_day' => ['All codes for the whole shop, per day', 'Includes checkout codes for risky orders. When it is used up, risky orders are held for a confirmation call instead, so you never lose an order.'],
    ];
@endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end"><div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Customer sign-in</h1></div><div style="display:flex;gap:12px;flex-wrap:wrap"></div></div>

    <form wire:submit="save" style="display:flex;flex-direction:column;gap:20px">
        <div style="display:flex;flex-wrap:wrap;gap:20px;align-items:flex-start">
            <div style="flex:1 1 480px;min-width:0;display:flex;flex-direction:column;gap:20px">
                <x-admin.settings-card title="Sign-in options">
                    <x-admin.settings-switch label="Phone number with OTP" help="Customers get a 6-digit code by SMS" wire:model="smsCode" />
                    <x-admin.settings-switch label="Email and password" wire:model="password" />
                    <x-admin.settings-switch label="Google sign-in" wire:model.live="google" />
                    <x-admin.settings-switch label="Allow guest checkout" checked disabled title="Always on: customers never need an account to order." />
                    @error('smsCode')<p class="err">{{ $message }}</p>@enderror
                    {{-- Extras: SMS warning and a link to the shop's sign-in page. --}}
                    @if (! $smsReady)
                        <div class="banner-note warn">SMS is not set up yet (Settings → SMS). Until it is, OTP sign-in, new password accounts and password resets are hidden, because they confirm the mobile number by code.</div>
                    @endif
                    <div><a href="{{ route('account') }}" target="_blank" class="btn btn-ghost btn-sm"><svg class="i" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 3h6v6"></path><path d="M10 14 21 3"></path><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path></svg> View sign-in page</a></div>
                </x-admin.settings-card>

                <x-admin.settings-card title="Google sign-in">
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
                        <x-admin.settings-field label="Client ID" for="gid" error="googleClientId">
                            <input id="gid" class="input" type="text" wire:model="googleClientId" placeholder="1234567890-abc.apps.googleusercontent.com" autocomplete="off">
                        </x-admin.settings-field>
                        <x-admin.settings-field label="Client secret" for="gsecret" error="googleClientSecret">
                            <input id="gsecret" class="input" type="password" wire:model="googleClientSecret" autocomplete="off" placeholder="{{ $secretSaved ? '•••••••• saved — type to replace' : 'GOCSPX-…' }}">
                        </x-admin.settings-field>
                    </div>
                    {{-- Extra: how to get the keys. --}}
                    <details>
                        <summary class="link" style="cursor:pointer;font-size:13.5px">How to get these keys</summary>
                        <ol style="margin-top:10px;padding-left:18px;list-style:decimal;display:flex;flex-direction:column;gap:6px;font-size:13.5px">
                            <li>Open <a href="https://console.cloud.google.com/apis/credentials" target="_blank" rel="noopener noreferrer" class="link">Google Cloud → Credentials</a> and sign in (create a project if asked).</li>
                            <li>If asked, set up the <strong>OAuth consent screen</strong>: app name = your shop name, type = External.</li>
                            <li><strong>Create credentials → OAuth client ID → Web application.</strong></li>
                            <li>Under <strong>Authorised JavaScript origins</strong> add <span class="code">{{ $origin }}</span></li>
                            <li>Under <strong>Authorised redirect URIs</strong> add <span class="code" style="word-break:break-all">{{ $callbackUrl }}</span></li>
                            <li>Copy the <strong>Client ID</strong> and <strong>Client secret</strong> here and save.</li>
                        </ol>
                        <p class="help" style="margin-top:8px">Your shop address must be your real domain with HTTPS (Settings → Website &amp; domain), or Google will refuse the sign-in.</p>
                    </details>
                </x-admin.settings-card>
            </div>

            <div style="flex:0 1 340px;min-width:0;display:flex;flex-direction:column;gap:20px">
                <x-admin.settings-card title="Accounts" pad="16px">
                    <x-admin.settings-switch label="Customers can see order history" checked disabled title="Always on: signed-in customers see “My orders”." />
                    <x-admin.settings-switch label="Ask phone number at sign-up" checked disabled title="Always on: the mobile number is how a customer is recognised." />
                    <x-admin.settings-field label="OTP valid for (minutes)" for="otp-ttl">
                        <input id="otp-ttl" class="input" type="text" inputmode="numeric" value="{{ \App\Domain\Fraud\OtpService::TTL_MINUTES }}" disabled title="Fixed for security; a code also allows {{ \App\Domain\Fraud\OtpService::MAX_ATTEMPTS }} tries.">
                    </x-admin.settings-field>
                </x-admin.settings-card>

                {{-- Extra: limits that protect the SMS balance. --}}
                <x-admin.settings-card title="SMS code limits">
                    <x-slot:actions><button type="button" wire:click="useSuggestedLimits" class="btn btn-ghost btn-sm">Use suggested</button></x-slot:actions>
                    <p class="help">Every code is a paid SMS. These limits stop anyone wasting your SMS balance.</p>
                    <div class="banner-note"><span>Sent today: <strong>{{ $signInToday }}</strong> sign-in codes · <strong>{{ $sentToday }}</strong> codes in total (checkout included)</span></div>
                    <div>
                        @foreach ($rows as $key => [$label, $help])
                            <div class="row" style="align-items:flex-start" wire:key="lim-{{ $key }}">
                                <label for="lim-{{ $key }}" style="min-width:0">
                                    <span class="v" style="display:block">{{ $label }}</span>
                                    <span class="help" style="display:block">{{ $help }} Suggested: <strong>{{ $suggested[$key] }}</strong>.</span>
                                </label>
                                <div style="flex:none">
                                    <input id="lim-{{ $key }}" type="number" min="1" wire:model="limits.{{ $key }}" class="input" style="width:84px">
                                    @error('limits.'.$key)<p class="err">{{ $message }}</p>@enderror
                                </div>
                            </div>
                        @endforeach
                    </div>
                    <p class="help">Also built in: at most {{ \App\Domain\Fraud\OtpLimits::PER_PHONE_10_MIN }} codes to one number in 10 minutes.</p>
                </x-admin.settings-card>
            </div>
        </div>

        <x-admin.settings-save-bar />
    </form>
</div>
