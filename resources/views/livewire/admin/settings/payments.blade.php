@php
    $titles = ['bkash' => ['bKash', 'Customers pay in the bKash app'], 'sslcommerz' => ['SSLCommerz', 'Cards and mobile banking'], 'aamarpay' => ['aamarPay', 'Cards and mobile banking']];
    // Design order: Cash on delivery, bKash, Nagad, SSLCommerz. aamarPay and manual payment follow as extras.
    $order = ['bkash', 'nagad', 'sslcommerz', 'aamarpay'];
@endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end"><div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Payments</h1></div><div style="display:flex;gap:12px;flex-wrap:wrap"></div></div>

    <form wire:submit="save" style="display:flex;flex-direction:column;gap:20px">
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:16px">
            <x-admin.settings-card>
                <x-slot:head><span style="display:flex;gap:10px;align-items:center">Cash on delivery</span></x-slot:head>
                <div style="display:flex;justify-content:space-between;gap:12px;align-items:center"><span class="sub">Pay when the parcel arrives</span><label class="swl"><input type="checkbox" wire:model="codEnabled" aria-label="Enable Cash on delivery"><span class="sw"></span></label></div>
                @error('codEnabled')<p class="err">{{ $message }}</p>@enderror
                <label class="field" title="Coming soon: a fixed advance amount. Today high-risk orders pay the delivery charge first (Fraud rules).">
                    <span>Advance for high-risk orders ({{ \App\Domain\Support\Money::symbol() }})</span>
                    <input class="input" type="text" inputmode="numeric" value="" placeholder="Delivery charge" disabled>
                    <span class="help">Ask for a bKash advance. Today this is the delivery charge, set by <a href="{{ route('admin.settings.fraud') }}" wire:navigate class="link">Fraud rules</a>; a fixed amount is coming soon.</span>
                </label>
                {{-- Extras --}}
                <x-admin.settings-field label="Cancel unpaid online orders after (hours)" for="p-unpaid" error="unpaidCancelHours">
                    <input id="p-unpaid" class="input" type="number" min="1" max="168" wire:model="unpaidCancelHours">
                </x-admin.settings-field>
                @if ($demo)
                    <x-admin.settings-switch label="Demo online payment" help="Demo mode only: a fake bank page." wire:model="enabled.mock" />
                @endif
            </x-admin.settings-card>

            @foreach ($order as $gateway)
                @if ($gateway === 'nagad')
                    <x-admin.settings-card wire:key="gw-nagad">
                        <x-slot:head><span style="display:flex;gap:10px;align-items:center">Nagad</span></x-slot:head>
                        <div style="display:flex;justify-content:space-between;gap:12px;align-items:center" title="Coming soon"><span class="sub">Nagad online payment is coming soon</span><label class="swl"><input type="checkbox" disabled aria-label="Enable Nagad (coming soon)"><span class="sw"></span></label></div>
                        <label class="field" title="Coming soon"><span>Number</span><input class="input" type="text" value="" disabled></label>
                        <p class="help">Meanwhile, customers can pay by Nagad Send Money: switch on <b>Manual payment</b> below and add your Nagad number.</p>
                    </x-admin.settings-card>
                    @continue
                @endif
                @php $fields = $groups[$gateway]; @endphp
                <x-admin.settings-card wire:key="gw-{{ $gateway }}">
                    <x-slot:head><span style="display:flex;gap:10px;align-items:center">{{ $titles[$gateway][0] }} @if ($drivers[$gateway]->isConfigured())<span class="chip c-delivered">Credentials set</span>@else<span class="chip c-draft">Not set up</span>@endif</span></x-slot:head>
                    @unless (\App\Domain\Payments\PaymentManager::takesShopCurrency($drivers[$gateway]))
                        <p class="help">Only for shops that sell in {{ implode(', ', $drivers[$gateway]->currencies()) }}. Your shop uses {{ \App\Domain\Support\Money::currency() }}, so customers do not see it.</p>
                    @endunless
                    <div style="display:flex;justify-content:space-between;gap:12px;align-items:center"><span class="sub">{{ $titles[$gateway][1] }}</span><label class="swl"><input type="checkbox" wire:model="enabled.{{ $gateway }}" aria-label="Enable {{ $titles[$gateway][0] }}"><span class="sw"></span></label></div>
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
                        @foreach ($fields as $key => $f)
                            @php $m = $meta[$key]; @endphp
                            <x-admin.settings-field :label="$m['label']" for="p-{{ $key }}" error="values.{{ $key }}" wire:key="pf-{{ $key }}">
                                @if ($m['env'])
                                    <input class="input" type="text" value="Set in the .env file" disabled>
                                @else
                                    <input id="p-{{ $key }}" class="input" type="{{ $m['secret'] ? 'password' : 'text' }}" wire:model="values.{{ $key }}" autocomplete="off" placeholder="{{ $m['secret'] && $m['saved'] ? '•••••••• saved — type to replace' : '' }}">
                                @endif
                            </x-admin.settings-field>
                        @endforeach
                    </div>
                    @if ($gateway === 'sslcommerz')
                        <x-admin.settings-switch label="Sandbox (test) mode" wire:model="sslSandbox" />
                        <p class="help" style="overflow-wrap:anywhere">IPN URL for your SSLCommerz panel: {{ $ipnUrl }}</p>
                    @elseif ($gateway === 'aamarpay')
                        <x-admin.settings-switch label="Sandbox (test) mode" wire:model="aamarSandbox" />
                        <p class="help">aamarPay has no refund API: refunds are done in their panel and recorded here.</p>
                    @else
                        <p class="help">Tokenized Checkout. The default URL is bKash's sandbox; bKash sends the live URL with your live credentials.</p>
                        <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center">
                            <button type="button" class="btn btn-outline btn-sm" wire:click="testBkash" wire:loading.attr="disabled" wire:target="testBkash">Test connection</button>
                            <button type="button" class="btn btn-sm btn-ghost" wire:click="useBkashSandbox" title="bKash's public test account: no real money moves">Fill sandbox test keys</button>
                        </div>
                        @if ($bkashTest)
                            <p class="help" role="status" style="color:{{ $bkashTest['ok'] ? 'var(--ok, #047857)' : 'var(--err, #b91c1c)' }}">{{ $bkashTest['message'] }}</p>
                        @endif
                        @if ($drivers['bkash'] instanceof \App\Domain\Payments\Gateways\BkashGateway && $drivers['bkash']->isSandbox() && $drivers['bkash']->isConfigured())
                            <p class="help">Sandbox: pay with test wallet 01770618575 (or 01929918378), code 123456, PIN 12121. For real payments, paste the live URL and keys bKash gave you.</p>
                        @endif
                    @endif
                </x-admin.settings-card>
            @endforeach

            {{-- Extra: manual Send Money payments (bKash / Nagad / Rocket personal numbers). --}}
            <x-admin.settings-card>
                <x-slot:head><span style="display:flex;gap:10px;align-items:center">Manual payment</span></x-slot:head>
                <div style="display:flex;justify-content:space-between;gap:12px;align-items:center"><span class="sub">Send Money to your number + Transaction ID</span><label class="swl"><input type="checkbox" wire:model="enabled.manual" aria-label="Enable manual payment"><span class="sw"></span></label></div>
                <x-admin.settings-field label="Name shown to customers" for="manualLabel" error="manualLabel">
                    <input id="manualLabel" class="input" type="text" wire:model="manualLabel">
                </x-admin.settings-field>
                <x-admin.settings-field label="Instructions & numbers" for="manualAccounts" error="manualAccounts" help="Your team approves each payment on the order page after checking the wallet.">
                    <textarea id="manualAccounts" class="input" rows="3" wire:model="manualAccounts" placeholder="bKash (Personal): 01XXXXXXXXX&#10;Nagad (Personal): 01XXXXXXXXX&#10;Use Send Money and write your order number in the reference."></textarea>
                </x-admin.settings-field>
            </x-admin.settings-card>
        </div>

        {{-- Extra: the "Pay with" marks in the shop footer. --}}
        <x-admin.settings-card title="“Pay with” in the shop footer" sub="Tick the ways customers can really pay you. Only ticked ones are shown; untick all to hide the row. Credentials above are stored encrypted and never shown again after saving.">
            <x-slot:actions>
                <button type="button" wire:click="matchBadgesToMethods" class="btn btn-ghost btn-sm">Match the methods switched on</button>
            </x-slot:actions>
            <div style="display:flex;flex-wrap:wrap;gap:8px">
                @foreach ($allBadges as $key => $label)
                    <label wire:key="badge-{{ $key }}" style="cursor:pointer">
                        <input type="checkbox" value="{{ $key }}" wire:model="badges" class="peer sr-only">
                        <x-payment-badge :method="$key" class="opacity-50 grayscale transition peer-checked:border-[var(--brand)] peer-checked:opacity-100 peer-checked:ring-2 peer-checked:ring-[var(--brand)]/30 peer-checked:grayscale-0 peer-focus-visible:ring-2 peer-focus-visible:ring-[var(--brand)]" />
                        <span class="sr-only">{{ $label }}</span>
                    </label>
                @endforeach
            </div>
            @error('badges.*')<p class="err">{{ $message }}</p>@enderror
        </x-admin.settings-card>

        <x-admin.settings-save-bar />
    </form>
</div>
