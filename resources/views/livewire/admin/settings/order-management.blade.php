<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end"><div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Order management</h1></div><div style="display:flex;gap:12px;flex-wrap:wrap"></div></div>

    <div style="display:flex;flex-direction:column;gap:20px">
        @can(\App\Domain\Access\Permission::ManageSettings->value)
            <livewire:admin.settings.order-general />
        @endcan

        {{-- Extra (not in the design): the EcomDrive order-management connection. --}}
        <div style="display:flex;flex-wrap:wrap;gap:20px;align-items:flex-start">
            <div style="flex:1 1 520px;min-width:0;display:flex;flex-direction:column;gap:20px">
                <form wire:submit="save">
                    <x-admin.settings-card title="EcomDrive connection">
                        <x-slot:actions>
                            @if ($connected)
                                <span class="chip c-delivered">Connected</span>
                            @elseif ($enabled)
                                <span class="chip c-pending">Keys missing</span>
                            @else
                                <span class="chip c-draft">Not connected</span>
                            @endif
                        </x-slot:actions>

                        <x-admin.settings-switch label="Connect: send orders to EcomDrive and let it run them" help="The connection is tested first; it stays off if the test fails." wire:model="enabled" />

                        @if (count($providers) > 1)
                            <x-admin.settings-field label="System" for="om-provider" error="provider">
                                <select id="om-provider" wire:model="provider" class="input">
                                    @foreach ($providers as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
                                </select>
                            </x-admin.settings-field>
                        @endif

                        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
                            <x-admin.settings-field label="Business ID" for="om-business" error="businessId">
                                <input id="om-business" type="text" wire:model="businessId" class="input" autocomplete="off">
                            </x-admin.settings-field>
                            <x-admin.settings-field :label="'API key'.($keySaved ? ' · saved' : '')" for="om-key" error="apiKey">
                                <input id="om-key" type="password" wire:model="apiKey" class="input" autocomplete="off" placeholder="{{ $keySaved ? 'Leave empty to keep the saved key' : 'ecds_…' }}">
                            </x-admin.settings-field>
                        </div>

                        <x-admin.settings-field as="div" label="Webhook address (paste this into EcomDrive)">
                            <div style="display:flex;gap:8px" x-data="{ copied: false }">
                                <input type="text" readonly value="{{ $webhookUrl }}" class="input" style="flex:1;min-width:0;font-size:12.5px" x-ref="url" aria-label="Webhook address">
                                <button type="button" class="btn btn-ghost" x-on:click="navigator.clipboard.writeText($refs.url.value); copied = true; setTimeout(() => copied = false, 1500)"><svg class="i i-sm" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="8" y="8" width="14" height="14" rx="2"></rect><path d="M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2"></path></svg> <span x-text="copied ? 'Copied' : 'Copy'">Copy</span></button>
                            </div>
                        </x-admin.settings-field>
                        <x-admin.settings-field :label="'Webhook signing secret'.($secretSaved ? ' · saved' : '')" for="om-secret" error="webhookSecret"
                            :help="$secretSaved ? null : 'Without it, status changes come back once an hour instead of right away.'">
                            <input id="om-secret" type="password" wire:model="webhookSecret" class="input" autocomplete="off" placeholder="{{ $secretSaved ? 'Leave empty to keep the saved secret' : 'ecdw_…' }}">
                        </x-admin.settings-field>

                        <x-admin.settings-switch label="Also send incomplete checkouts" help="Customer typed a phone number but did not order: sent 5 minutes after they stop typing. Never sent if they finish the order." wire:model="sendIncomplete" />

                        @if ($result)
                            <div @class(['banner-note', 'good' => $resultOk, 'bad' => ! $resultOk]) role="status">{{ $result }}</div>
                        @endif
                        <div style="display:flex;flex-wrap:wrap;justify-content:flex-end;gap:12px;border-top:1px solid var(--line);padding-top:16px">
                            <button type="button" wire:click="test" wire:loading.attr="disabled" class="btn btn-outline">Test connection</button>
                            <button type="submit" wire:loading.attr="disabled" wire:target="save" class="btn btn-primary">Save connection</button>
                        </div>
                    </x-admin.settings-card>
                </form>

                @if ($connected)
                    <x-admin.settings-card title="Already have open orders?" sub="Send the orders that are still open and not yet with a courier, so your team works from one list. Orders already booked with a courier stay here.">
                        <div style="display:flex;flex-wrap:wrap;align-items:center;gap:8px">
                            <label for="om-days" style="font-size:13.5px">From the last</label>
                            <input id="om-days" type="number" min="1" max="30" wire:model="existingDays" class="input" style="width:80px">
                            <span style="font-size:13.5px">days</span>
                            <button type="button" wire:click="sendExisting" wire:confirm="Send these open orders to EcomDrive? After that they are changed in EcomDrive, not here." class="btn btn-outline">Send open orders</button>
                        </div>
                        @error('existingDays')<p class="err">{{ $message }}</p>@enderror
                    </x-admin.settings-card>
                @endif

                @if ($hasHistory)
                    <x-admin.settings-card title="Recently sent" :flush="true">
                        <x-slot:actions>
                            <span class="help">Orders: {{ $counts['sent'] ?? 0 }} sent · {{ $counts['queued'] ?? 0 }} waiting · {{ $counts['failed'] ?? 0 }} failed</span>
                        </x-slot:actions>
                        <div class="scroll-x">
                            <table class="tbl" style="min-width:520px">
                                <thead><tr><th scope="col">What</th><th scope="col">Result</th><th scope="col">EcomDrive</th><th scope="col"><span class="sr-only">Action</span></th></tr></thead>
                                <tbody>
                                    @foreach ($recent as $r)
                                        <tr wire:key="sync-{{ $r->id }}">
                                            <td>
                                                @if ($r->subject_type === 'order')
                                                    <a href="{{ route('admin.orders.show', $r->subject_id) }}" wire:navigate class="link v">Order #{{ $r->subject_id }}</a>
                                                @else
                                                    <span class="muted">Incomplete checkout</span>
                                                @endif
                                            </td>
                                            <td>
                                                <span @class(['chip', 'c-delivered' => $r->status === 'sent', 'c-pending' => $r->status === 'queued', 'c-failed' => $r->status === 'failed', 'c-draft' => $r->status === 'skipped'])>{{ ucfirst($r->status) }}</span>
                                                @if ($r->last_error)<p class="err" style="margin-top:2px">{{ $r->last_error }}</p>@endif
                                            </td>
                                            <td class="muted">{{ $r->approved_invoice ?? $r->remote_invoice ?? '—' }}@if ($r->remote_status_label) · {{ $r->remote_status_label }}@endif</td>
                                            <td class="r">
                                                @if ($r->canRetry() && $connected)
                                                    <button type="button" wire:click="retry({{ $r->id }})" class="btn btn-ghost btn-sm">Send again</button>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </x-admin.settings-card>
                @endif
            </div>

            <div style="flex:0 1 340px;min-width:0;display:flex;flex-direction:column;gap:20px">
                <x-admin.settings-card title="Run your orders in EcomDrive">
                    <p style="font-size:13.5px">Your website keeps taking orders. Each new order goes to EcomDrive's <strong>Web orders</strong> list; your team confirms, books the courier and tracks it there, and the status comes back here by itself.</p>
                    <ol style="padding-left:18px;list-style:decimal;display:flex;flex-direction:column;gap:6px;font-size:13.5px">
                        <li>In EcomDrive open <strong>Settings → Integrations → External API</strong>. Copy your <strong>business ID</strong> and create a <strong>website key</strong> (it starts with <code class="code">ecds_</code>).</li>
                        <li>Switch on <strong>Connect</strong> and press <strong>Save connection</strong>.</li>
                        <li>In EcomDrive open <strong>Settings → Integrations → Order webhooks</strong>, add the webhook address, tick <em>Web order status</em>, <em>Order approved</em> and <em>Approved order status</em>, and paste its <strong>signing secret</strong> here.</li>
                    </ol>
                    <p class="help">Product SKUs link the two systems: each product in EcomDrive needs the same SKU as here.</p>
                </x-admin.settings-card>

                @if ($enabled || $keySaved)
                    <x-admin.settings-card title="Stop using EcomDrive">
                        <p style="font-size:13.5px"><strong>Pause</strong>: switch off Connect and save (keys are kept). <strong>Disconnect</strong>: switches off and erases the keys. Either way every order unlocks at once and keeps its last status. Nothing is deleted on either side.</p>
                        <button type="button" wire:click="disconnect" wire:confirm="Disconnect from EcomDrive and erase the keys? Orders stay as they are and can be changed here again." class="btn btn-danger" style="align-self:flex-start">Disconnect</button>
                    </x-admin.settings-card>
                @endif
            </div>
        </div>
    </div>
</div>
