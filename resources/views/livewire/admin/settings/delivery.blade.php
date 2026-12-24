@php $svg = 'fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"'; @endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end"><div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Delivery &amp; checkout</h1></div><div style="display:flex;gap:12px;flex-wrap:wrap"></div></div>

    <form wire:submit="save" style="display:flex;flex-direction:column;gap:20px">
        <div style="display:flex;flex-wrap:wrap;gap:20px;align-items:flex-start">
            <div style="flex:1 1 520px;min-width:0;display:flex;flex-direction:column;gap:20px">
                <x-admin.settings-card title="Delivery areas" :flush="true">
                    <x-slot:actions>
                        <button type="button" wire:click="addZone" class="btn btn-outline btn-sm"><svg class="i" width="18" height="18" viewBox="0 0 24 24" {!! $svg !!} aria-hidden="true"><path d="M12 5v14M5 12h14"></path></svg> Add area</button>
                    </x-slot:actions>
                    @error('zones')<div class="banner-note bad" style="margin:16px 20px 0">{{ $message }}</div>@enderror
                    <div class="scroll-x">
                        <table class="tbl" style="min-width:640px">
                            <thead><tr><th scope="col" style="width:26%">Area</th><th scope="col" style="width:18%">Charge</th><th scope="col" style="width:22%">Time</th><th scope="col" style="width:20%">Free over</th><th scope="col" style="width:14%"><span class="sr-only">Default and remove</span></th></tr></thead>
                            <tbody>
                                @foreach ($zones as $i => $zone)
                                    <tr wire:key="zone-{{ $zone['id'] ?? 'new-'.$i }}">
                                        <td>
                                            <input class="input" type="text" wire:model="zones.{{ $i }}.name" aria-label="Area name" placeholder="Area name" style="font-weight:600;min-width:140px">
                                            @error('zones.'.$i.'.name')<p class="err">{{ $message }}</p>@enderror
                                        </td>
                                        <td>
                                            <input class="input" style="width:90px" type="text" inputmode="decimal" wire:model="zones.{{ $i }}.charge" aria-label="Charge ({{ \App\Domain\Support\Money::symbol() }})" placeholder="{{ \App\Domain\Support\Money::symbol() }}">
                                            @error('zones.'.$i.'.charge')<p class="err">{{ $message }}</p>@enderror
                                        </td>
                                        <td><input class="input" style="width:110px" type="text" wire:model="zones.{{ $i }}.days" placeholder="1 to 2 days" aria-label="Delivery time"></td>
                                        <td>
                                            <input class="input" style="width:100px" type="text" inputmode="decimal" wire:model="zones.{{ $i }}.free_over" placeholder="—" aria-label="Free delivery over ({{ \App\Domain\Support\Money::symbol() }})">
                                            @error('zones.'.$i.'.free_over')<p class="err">{{ $message }}</p>@enderror
                                        </td>
                                        <td>
                                            <span style="display:flex;align-items:center;gap:6px">
                                                <label class="help" style="display:flex;align-items:center;gap:4px" title="Used for districts without an area"><input type="checkbox" wire:model="zones.{{ $i }}.is_default" class="cb" aria-label="Default area"> Default</label>
                                                @if (count($zones) > 1)
                                                    <button type="button" wire:click="removeZone({{ $i }})" class="btn btn-ghost btn-sm" aria-label="Remove" title="Remove (applies when you save)"><svg class="i" width="18" height="18" viewBox="0 0 24 24" {!! $svg !!} aria-hidden="true"><path d="M3 6h18"></path><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"></path><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg> </button>
                                                @endif
                                            </span>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    {{-- Extra: which area each district uses. --}}
                    <details style="border-top:1px solid var(--line);padding:16px 20px">
                        <summary class="v" style="cursor:pointer">Bangla names and which area each district uses ({{ count($districts) }} districts)</summary>
                        <div style="margin-top:12px;display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:8px">
                            @foreach ($zones as $i => $zone)
                                <label class="field" wire:key="zbn-{{ $zone['id'] ?? 'new-'.$i }}"><span class="help">{{ $zone['name'] ?: 'New area' }} in Bangla</span><input class="input input-sm" type="text" wire:model="zones.{{ $i }}.name_bn" placeholder="Optional"></label>
                            @endforeach
                        </div>
                        <div style="margin-top:12px;display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:8px">
                            @foreach ($districts as $d)
                                <label style="display:flex;align-items:center;justify-content:space-between;gap:8px;font-size:13.5px;border:1px solid var(--line);border-radius:8px;padding:6px 10px" wire:key="dz-{{ $d->id }}">
                                    <span>{{ $d->name }}</span>
                                    <select wire:model="districtZones.{{ $d->id }}" class="input input-sm" style="width:auto">
                                        <option value="">Default</option>
                                        @foreach ($zones as $z)@if ($z['id'])<option value="{{ $z['id'] }}">{{ $z['name'] }}</option>@endif @endforeach
                                    </select>
                                </label>
                            @endforeach
                        </div>
                        <p class="help" style="margin-top:8px">Customers pay their area's charge, worked out again on the server for every order. New areas appear here after saving.</p>
                    </details>
                </x-admin.settings-card>

                <x-admin.settings-card title="Checkout form">
                    <x-admin.settings-switch label="Ask for email" wire:model="showEmail" />
                    <x-admin.settings-switch label="Ask for order note" wire:model="showNote" />
                    <x-admin.settings-switch label="Ask for district and thana" help="District is required when on." wire:model="requireDistrict" />
                    <div class="row" title="Customers never need an account to order"><div style="min-width:0"><p class="v">Allow guest checkout</p><p class="help">Always on: customers never need an account to order.</p></div><label class="swl"><input type="checkbox" checked disabled aria-label="Allow guest checkout"><span class="sw"></span></label></div>
                    {{-- Extras --}}
                    <x-admin.settings-switch label="Thana / upazila is required" wire:model="requireThana" />
                    <x-admin.settings-switch label="Allow a different billing address" wire:model="showBilling" />
                    <x-admin.settings-switch label="Offer gift wrap" help="Customers can add wrapping and a message. You print a gift slip without prices." wire:model.live="giftWrap" />
                    @if ($giftWrap)
                        <x-admin.settings-field label="Gift wrap price ({{ \App\Domain\Support\Money::symbol() }})" for="giftPrice" error="giftPrice" help="Added once per order. Leave empty for free.">
                            <input id="giftPrice" class="input" type="text" inputmode="decimal" wire:model="giftPrice" placeholder="Free">
                        </x-admin.settings-field>
                    @endif
                    <x-admin.settings-field label="Text under the order button" for="termsText" error="termsText">
                        <input id="termsText" class="input" type="text" wire:model="termsText" maxlength="500" placeholder="e.g. By ordering you agree to our return policy.">
                    </x-admin.settings-field>
                </x-admin.settings-card>
            </div>

            <div style="flex:0 1 340px;min-width:0;display:flex;flex-direction:column;gap:20px">
                @if (\App\Domain\ShopTypes\Modules::on('pickup'))
                    <x-admin.settings-card title="Collect from the shop">
                        <x-admin.settings-field label="Where to collect" for="pickupAddress" error="pickupAddress" help="Leave empty to show the shop address from Settings → Business.">
                            <input id="pickupAddress" class="input" type="text" wire:model="pickupAddress" maxlength="300" placeholder="{{ settings('business.address') ?: 'House, road, area' }}">
                        </x-admin.settings-field>
                        <x-admin.settings-field label="Good to know" for="pickupNote" error="pickupNote" help="Shown to customers who collect their order.">
                            <input id="pickupNote" class="input" type="text" wire:model="pickupNote" maxlength="300" placeholder="e.g. Open 10 am to 8 pm. Bring your order number.">
                        </x-admin.settings-field>
                    </x-admin.settings-card>
                @endif
                <x-admin.settings-card title="Rules">
                    <x-admin.settings-field label="Minimum order ({{ \App\Domain\Support\Money::symbol() }})" for="minOrder" error="minOrder">
                        <input id="minOrder" class="input" type="text" inputmode="numeric" wire:model="minOrder" placeholder="No minimum">
                    </x-admin.settings-field>
                    <x-admin.settings-switch label="Free delivery above a limit" wire:model.live="freeOverEnabled" />
                    @if ($freeOverEnabled)
                        <x-admin.settings-field label="Free delivery over ({{ \App\Domain\Support\Money::symbol() }})" for="freeOver" error="freeOver" help="For every area, on the products subtotal after discounts. Areas can also have their own lower limit.">
                            <input id="freeOver" class="input" type="text" inputmode="numeric" wire:model="freeOver" placeholder="2500">
                        </x-admin.settings-field>
                    @endif
                    <div class="row" title="Set which methods are on in Settings → Payments"><div style="min-width:0"><p class="v">Allow customers to pick payment</p><p class="help">Customers choose from the methods turned on in <a href="{{ route('admin.settings.payments') }}" wire:navigate class="link">Payments</a>.</p></div><label class="swl"><input type="checkbox" checked disabled aria-label="Allow customers to pick payment"><span class="sw"></span></label></div>
                </x-admin.settings-card>
            </div>
        </div>

        <x-admin.settings-save-bar />
    </form>
</div>
