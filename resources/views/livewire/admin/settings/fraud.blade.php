@php
    $svg = 'fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"';
    $advanceForHighRisk = (int) $noCodBelow > 0 || collect($bands)->contains(fn ($b) => \App\Domain\Fraud\RiskDecision::tryFrom($b['action'] ?? '')?->needsPayment() ?? false);
@endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end"><div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Fraud rules</h1></div><div style="display:flex;gap:12px;flex-wrap:wrap"></div></div>

    <form wire:submit="save" style="display:flex;flex-direction:column;gap:20px">
        <div style="display:flex;flex-wrap:wrap;gap:20px;align-items:flex-start">
            <div style="flex:1 1 480px;min-width:0;display:flex;flex-direction:column;gap:20px">
                <x-admin.settings-card title="Risk rules">
                    <x-admin.settings-switch label="Check courier history of every new order" help="Uses the success ratio of the phone number" wire:model="enabled" />
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
                        <x-admin.settings-field label="No cash on delivery below (%)" for="fr-nocod" error="noCodBelow" help="Delivery success of the number (your records or a courier's). 0 = off.">
                            <input id="fr-nocod" class="input" type="text" inputmode="numeric" wire:model.live.blur="noCodBelow" placeholder="e.g. 50">
                        </x-admin.settings-field>
                        <x-admin.settings-field label="Below it, the customer pays first" for="fr-nocod-action" error="noCodAction">
                            <select id="fr-nocod-action" class="input" wire:model="noCodAction" @disabled((int) $noCodBelow === 0)>
                                <option value="advance_delivery">The delivery charge (rest on delivery)</option>
                                <option value="partial_payment">{{ (int) \App\Domain\Fraud\RiskEngine::setting('partial_payment_percent') }}% of the total (rest on delivery)</option>
                                <option value="full_payment">The full amount</option>
                            </select>
                        </x-admin.settings-field>
                    </div>
                    @if ((int) $noCodBelow > 0 && ! $onlinePayment)
                        <p class="help" style="color:var(--warn, #b45309)">No online payment is switched on yet, so these customers get an SMS code instead. Switch on bKash in <a href="{{ route('admin.settings.payments') }}" wire:navigate class="link">Payments</a>.</p>
                    @elseif ((int) $noCodBelow > 0)
                        <p class="help">Checkout greys out Cash on delivery for these numbers, so the order is placed only with an online payment. No Purchase is sent to Meta until the payment is confirmed.</p>
                    @endif
                    <div class="row" title="On when the rule above or a score band below asks for an advance payment.">
                        <div style="min-width:0"><p class="v">Require advance payment for high-risk orders</p></div>
                        <label class="swl"><input type="checkbox" aria-label="Require advance payment for high-risk orders" @checked($advanceForHighRisk) disabled><span class="sw"></span></label>
                    </div>
                    <x-admin.settings-switch label="Block numbers that returned {{ max(3, (int) $autoBlockReturns) }}+ parcels" wire:model.live="autoBlockOn" />
                </x-admin.settings-card>

                {{-- Extras (not in the design): the real score bands, points per signal and the auto-block / high-value numbers. --}}
                <x-admin.settings-card title="What to do at each score" sub="Every checkout gets a risk score from 0 to 100, from the customer's history with you, courier records, how fast orders come in, and order value. Customers are never rejected just because courier data is missing.">
                    <div style="display:flex;flex-direction:column;gap:8px">
                        @foreach ($bands as $i => $band)
                            <div style="display:flex;flex-wrap:wrap;align-items:center;gap:8px;font-size:13.5px" wire:key="band-{{ $i }}">
                                <span class="muted">Score from</span>
                                <input type="text" inputmode="numeric" wire:model="bands.{{ $i }}.min" class="input" style="width:76px" aria-label="Minimum score">
                                <span class="muted">→</span>
                                <select wire:model.live="bands.{{ $i }}.action" class="input" style="width:auto;min-width:220px;flex:1 1 220px" aria-label="Action">
                                    @foreach ($actions as $a)<option value="{{ $a->value }}">{{ $a->label() }}</option>@endforeach
                                </select>
                                <button type="button" wire:click="removeBand({{ $i }})" class="btn btn-ghost btn-sm" aria-label="Remove band"><svg class="i" width="18" height="18" viewBox="0 0 24 24" {!! $svg !!}><path d="M3 6h18"></path><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"></path><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg></button>
                            </div>
                        @endforeach
                    </div>
                    @error('bands')<p class="err">{{ $message }}</p>@enderror
                    @error('bands.*.min')<p class="err">{{ $message }}</p>@enderror
                    <div><button type="button" wire:click="addBand" class="btn btn-outline btn-sm"><svg class="i" width="18" height="18" viewBox="0 0 24 24" {!! $svg !!}><path d="M12 5v14M5 12h14"></path></svg> Add band</button></div>
                    <p class="help">“Confirmation call” and “Manual review” still create the order, but put it on hold for your team.</p>
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
                        <x-admin.settings-field label="Block numbers with this many returned orders" for="fr-autoblock" error="autoBlockReturns" help="0 = off. When an order is marked Returned and the number reaches this, it is added to the blocklist; its next orders wait for review.">
                            <input id="fr-autoblock" type="text" inputmode="numeric" wire:model.blur="autoBlockReturns" class="input">
                        </x-admin.settings-field>
                        <x-admin.settings-field label="High-value order starts at ({{ \App\Domain\Support\Money::symbol() }})" for="fr-high" error="highValue">
                            <input id="fr-high" type="text" inputmode="decimal" wire:model="highValue" class="input">
                        </x-admin.settings-field>
                    </div>
                </x-admin.settings-card>

                <x-admin.settings-card title="Points for each signal" sub="Added to the score when the signal is found (bonuses are subtracted).">
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));column-gap:24px">
                        @foreach ($labels as $key => $label)
                            <label class="row" wire:key="score-{{ $key }}">
                                <span style="font-size:13.5px">{{ $label }}</span>
                                <input type="text" inputmode="numeric" wire:model="scores.{{ $key }}" class="input" style="width:76px">
                            </label>
                        @endforeach
                    </div>
                    @error('scores.*')<p class="err">{{ $message }}</p>@enderror
                </x-admin.settings-card>
            </div>

            <div style="flex:0 1 340px;min-width:0;display:flex;flex-direction:column;gap:20px">
                <x-admin.settings-card title="Blocked numbers">
                    @if ($blocklist->isNotEmpty())
                        <div style="display:flex;gap:8px;flex-wrap:wrap">
                            @foreach ($blocklist as $b)
                                <span class="tag" wire:key="bl-{{ $b->id }}" title="{{ $b->reason }}">{{ $b->value }} <button type="button" wire:click="removeBlock({{ $b->id }})" wire:confirm="Remove {{ $b->value }} from the blocklist?" aria-label="Remove {{ $b->value }}" style="display:inline-flex"><svg class="i i-sm" width="16" height="16" viewBox="0 0 24 24" {!! $svg !!}><path d="M18 6 6 18M6 6l12 12"></path></svg></button></span>
                            @endforeach
                        </div>
                    @else
                        <p class="help">Nothing blocked yet.</p>
                    @endif
                    <label class="field" for="fr-block"><span>Add a {{ $blockType === 'phone' ? 'number' : 'IP address' }}</span><input id="fr-block" class="input" type="text" wire:model="blockValue" wire:keydown.enter.prevent="addBlock" placeholder="{{ $blockType === 'phone' ? '01XXXXXXXXX' : '203.0.113.5' }}" inputmode="{{ $blockType === 'phone' ? 'tel' : 'text' }}">
                        @error('blockValue')<span class="err">{{ $message }}</span>@enderror
                    </label>
                    {{-- Extras: block an IP address instead, and an optional reason. --}}
                    <div style="display:grid;grid-template-columns:110px 1fr;gap:8px">
                        <select wire:model.live="blockType" class="input" aria-label="Type"><option value="phone">Phone</option><option value="ip">IP address</option></select>
                        <input type="text" wire:model="blockReason" wire:keydown.enter.prevent="addBlock" placeholder="Reason (optional)" class="input" aria-label="Reason">
                    </div>
                    @error('blockReason')<p class="err">{{ $message }}</p>@enderror
                    <div><button type="button" wire:click="addBlock" class="btn btn-outline btn-sm"><svg class="i" width="18" height="18" viewBox="0 0 24 24" {!! $svg !!}><path d="M12 5v14M5 12h14"></path></svg> Block {{ $blockType === 'phone' ? 'number' : 'IP address' }}</button></div>
                    <p class="help">Orders from blocked numbers or addresses are kept but put on hold for manual review.</p>
                </x-admin.settings-card>

                <x-admin.settings-card title="Block by">
                    <div class="row" title="Always on"><div style="min-width:0"><p class="v">Same phone number</p></div><label class="swl"><input type="checkbox" checked disabled aria-label="Same phone number"><span class="sw"></span></label></div>
                    <div class="row" title="Coming soon"><div style="min-width:0"><p class="v">Same device</p></div><label class="swl"><input type="checkbox" disabled aria-label="Same device"><span class="sw"></span></label></div>
                    <div class="row" title="Always on: choose “IP address” in Blocked numbers to block one."><div style="min-width:0"><p class="v">Same IP address</p></div><label class="swl"><input type="checkbox" checked disabled aria-label="Same IP address"><span class="sw"></span></label></div>
                </x-admin.settings-card>

                {{-- Extras (not in the design). --}}
                <x-admin.settings-card title="Test a phone number">
                    <div style="display:flex;gap:8px">
                        <label for="testPhone" class="sr-only">Phone number</label>
                        <input id="testPhone" type="tel" wire:model="testPhone" wire:keydown.enter.prevent="testNumber" placeholder="01XXXXXXXXX" class="input" style="flex:1;min-width:0">
                        <button type="button" wire:click="testNumber" class="btn btn-ghost">Check</button>
                    </div>
                    @error('testPhone')<p class="err">{{ $message }}</p>@enderror
                    @if ($demo)<p class="help">Demo mode: the mock courier answers by last digit: 0 = courier API down, 1–2 = poor record, 3–4 = no history, 5–9 = good record.</p>@endif
                    @if ($testResult)
                        <div class="banner-note" style="flex-direction:column;font-size:13.5px">
                            <p>Score <strong style="font-size:18px">{{ $testResult['score'] }}</strong> → <span class="hs-badge {{ $testResult['class'] }}">{{ $testResult['decision'] }}</span></p>
                            <ul style="list-style:disc;padding-left:20px">@foreach ($testResult['reasons'] as $r)<li>{{ $r }}</li>@endforeach</ul>
                        </div>
                    @endif
                </x-admin.settings-card>

                <x-admin.settings-card title="What the checks use">
                    <div>
                        <div class="row"><span style="font-size:13.5px">SMS codes</span><span @class(['chip', 'c-delivered' => $smsAvailable, 'c-failed' => ! $smsAvailable])>{{ $smsAvailable ? 'Ready' : 'Not set up' }}</span></div>
                        <div class="row"><span style="font-size:13.5px">Online payment (advance)</span><span @class(['chip', 'c-delivered' => $onlinePayment, 'c-pending' => ! $onlinePayment])>{{ $onlinePayment ? 'Ready' : 'Not set up' }}</span></div>
                        <div class="row"><span style="font-size:13.5px">Courier records</span><a href="{{ route('admin.settings.courier-records') }}" wire:navigate class="link" style="font-size:13.5px">{{ $courierSources === [] ? 'None switched on' : implode(', ', $courierSources) }}</a></div>
                    </div>
                    <p class="help">Without SMS, codes fall back to a confirmation call; without online payment, advance payment falls back to an SMS code.</p>
                </x-admin.settings-card>
            </div>
        </div>

        <x-admin.settings-save-bar />
    </form>
</div>
