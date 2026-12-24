@php
    use App\Domain\Support\Money;

    $chev = '<svg class="i i-sm" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path d="m9 6 6 6-6 6"></path></svg>';
    $trash = '<svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6h18"></path><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"></path><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg>';
@endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end"><div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Create order</h1></div><div style="display:flex;gap:12px;flex-wrap:wrap"></div></div>
    <nav class="crumb" aria-label="Breadcrumb"><a href="{{ route('admin.orders.index') }}" wire:navigate>Orders</a>{!! $chev !!}<b>Create order</b></nav>

    @if ($error)<div class="banner-note bad" role="alert"><span>{{ $error }}</span></div>@endif
    @if ($fromCheckout)
        <div class="banner-note" role="status">
            <span>Filled in from an incomplete checkout.
                @if ($checkoutMissing)
                    Still needed: <b>{{ implode(', ', $checkoutMissing) }}</b>. Ask the customer and fill these in, then save.
                @else
                    Check the details with the customer, then save.
                @endif
            </span>
        </div>
    @endif

    <form wire:submit="save" class="oc-form">
        <div class="oc-col">
            <section class="card"><div class="card-h">Products</div>
                <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
                    <livewire:admin.orders.product-picker />
                    @error('items')<p class="err">{{ $message }}</p>@enderror
                    @if ($lines->isNotEmpty())
                        <div class="scroll-x"><table class="tbl" style="min-width:560px">
                            <thead><tr><th scope="col" style="width:46%">Product</th><th scope="col">Price ({{ \App\Domain\Support\Money::symbol() }})</th><th scope="col">Qty</th><th scope="col">Total</th><th scope="col">Remove</th></tr></thead>
                            <tbody>
                                @foreach ($lines as $row)
                                    @php $line = $row['line']; $i = $row['index']; $img = $line->photo(); $sku = $line->variant?->sku ?: $line->product->sku; @endphp
                                    <tr wire:key="item-{{ $i }}">
                                        <td><span style="display:flex;gap:10px;align-items:center"><span class="thumb">@if ($img)<img src="{{ $img->url('thumb') }}" alt="">@else{{ mb_strtoupper(mb_substr($line->name(), 0, 1)) }}@endif</span><span><span class="v">{{ $line->name() }}@if ($line->variantTitle()) ({{ $line->variantTitle() }})@endif</span><br><span class="k">{{ $sku }}@if ($line->available !== null)@if ($sku) · @endif{{ $line->available }} in stock @endif</span>@if (! $line->purchasable)<br><span class="k bad">Not available (hidden or inactive)</span>@endif</span></span></td>
                                        <td><input class="input" style="width:96px" value="{{ number_format($line->unitPrice / 100, $line->unitPrice % 100 ? 2 : 0) }}" aria-label="Price" readonly title="The price comes from the catalog and is checked again when the order is saved"></td>
                                        <td><input class="input" style="width:72px" type="number" min="1" max="50" inputmode="numeric" wire:model.live.debounce.400ms="items.{{ $i }}.quantity" aria-label="Quantity"></td>
                                        <td class="v">{{ Money::format($line->total()) }}</td>
                                        <td><button type="button" class="btn btn-ghost btn-sm" wire:click="removeItem({{ $i }})" aria-label="Remove {{ $line->name() }}">{!! $trash !!}</button></td>
                                    </tr>
                                    @if ($line->product->isBooking())
                                        <tr wire:key="item-b-{{ $i }}"><td colspan="5"><label class="field" style="max-width:320px"><span>Time <span class="help">(can be set later under Bookings)</span></span><x-booking-select :choices="\App\Domain\Bookings\Bookings::choices($line->product, staff: true)" :model="'items.'.$i.'.answers.booking'" :id="'ib-'.$i" class="input" /></label></td></tr>
                                    @endif
                                    @if (($asks = $questions->forProduct($line->product))->isNotEmpty())
                                        <tr wire:key="item-q-{{ $i }}"><td colspan="5"><div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px"><x-question-fields admin :questions="$asks" :model="'items.'.$i.'.answers'" :id="'iq-'.$i" /></div></td></tr>
                                    @endif
                                @endforeach
                            </tbody>
                        </table></div>
                    @else
                        <p class="help">Search above or browse, then pick a product to add it.</p>
                    @endif
                    @error('items.*.quantity')<p class="err">{{ $message }}</p>@enderror
                </div>
            </section>

            <section class="card"><div class="card-h">Customer</div>
                <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
                        <label class="field"><span>Phone number</span><input class="input" type="text" inputmode="tel" wire:model.live.debounce.500ms="phone" placeholder="01XXXXXXXXX" @error('phone') aria-invalid="true" @enderror>
                            @if ($maskedPrefillPhone)<span class="help">Number from the checkout: {{ $maskedPrefillPhone }}. Leave empty to use it, or type another number.</span>@endif
                            @error('phone')<span class="err">{{ $message }}</span>@enderror</label>
                        @include('livewire.admin.orders.partials.fraud-check-field')
                        <label class="field"><span>Full name</span><input class="input" type="text" wire:model="name" @error('name') aria-invalid="true" @enderror>@error('name')<span class="err">{{ $message }}</span>@enderror</label>
                        <label class="field"><span>Email (optional)</span><input class="input" type="email" wire:model="email">@error('email')<span class="err">{{ $message }}</span>@enderror</label>
                    </div>
                </div>
            </section>

            @if ($fixed)<section class="card" style="padding:16px 20px"><p class="v">{{ \App\Domain\Handover\Handover::label($fixed) }}</p><p class="help">Nothing to send, so no address is needed.</p></section>@endif
            <section class="card" @if ($fixed) hidden @endif><div class="card-h">{{ $handover === 'delivery' ? 'Delivery address' : 'Handing over' }}</div>
                <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
                    @if (count($handovers) > 1)
                        <label class="field"><span>How does the customer get it?</span><select class="input" wire:model.live="handover">@foreach ($handovers as $k => $name)<option value="{{ $k }}">{{ $name }}</option>@endforeach</select>@error('handover')<span class="err">{{ $message }}</span>@enderror</label>
                    @endif
                    @if ($handover === 'table')
                        <label class="field"><span>Table</span><select class="input" wire:model="tableId"><option value="">Select…</option>@foreach ($tables as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>@error('tableId')<span class="err">{{ $message }}</span>@enderror</label>
                    @endif
                    @if ($times || $wanted)
                        <label class="field"><span>Time</span><select class="input" wire:model="timeKey"><option value="">As soon as possible</option>@if ($wanted)<option value="keep">{{ $wanted }}</option>@endif @foreach ($times as $day => $options)<optgroup label="{{ $day }}">@foreach ($options as $key => $time)<option value="{{ $key }}" @disabled($time['full'])>{{ $time['label'] }}@if ($time['full']) (full)@endif</option>@endforeach</optgroup>@endforeach</select>@error('timeKey')<span class="err">{{ $message }}</span>@enderror</label>
                    @endif
                    @if ($handover === 'delivery')
                    <label class="field"><span>Address</span><input class="input" type="text" wire:model="address" placeholder="House, road, area" @error('address') aria-invalid="true" @enderror>@error('address')<span class="err">{{ $message }}</span>@enderror</label>
                    @endif
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
                        @if ($handover === 'delivery' && $districts->isNotEmpty())
                        <label class="field"><span>District</span><select class="input" wire:model.live="districtId"><option value="">Select…</option>@foreach ($districts as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</select>@error('districtId')<span class="err">{{ $message }}</span>@enderror</label>
                        <label class="field"><span>Delivery area</span><select class="input" wire:model.live="thanaId" @disabled(! $districtId)><option value="">—</option>@foreach ($thanas as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach</select>@if ($zone)<span class="help">Rate: {{ $zone->name }}</span>@endif</label>
                        @endif
                        @if ($handover === 'delivery')
                        <label class="field"><span>Courier</span><select class="input" disabled title="Coming soon: pick the courier here. For now book it from the order page after saving."><option>Decide later</option></select></label>
                        @endif
                        <label class="field"><span>Order came from</span><select class="input" wire:model="source"><option value="phone">Phone / WhatsApp / Messenger</option><option value="admin">Other</option></select></label>
                        @if ($handover === 'delivery')
                        <label class="field"><span>Delivery charge ({{ \App\Domain\Support\Money::symbol() }})</span><input class="input" type="text" inputmode="decimal" wire:model.live.debounce.400ms="deliveryChargeOverride" placeholder="Auto: {{ $zone ? Money::format($delivery) : 'choose district' }}"><span class="help">Leave empty to use the area rate.</span>@error('deliveryChargeOverride')<span class="err">{{ $message }}</span>@enderror</label>
                        @endif
                    </div>
                    @if (($asks = $questions->forOrder())->isNotEmpty())
                        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px"><x-question-fields admin :questions="$asks" model="orderAnswers" id="oq" /></div>
                    @endif
                    @if (\App\Domain\Checkout\GiftWrap::enabled())
                        <label style="display:flex;gap:10px;align-items:center"><input type="checkbox" class="cb" wire:model.live="gift"><span>Gift wrap ({{ Money::format(\App\Domain\Checkout\GiftWrap::price()) }})</span></label>
                        @if ($gift)<label class="field"><span>Gift message</span><textarea class="input" rows="2" maxlength="300" wire:model="giftMessage" placeholder="Printed on the gift slip"></textarea>@error('giftMessage')<span class="err">{{ $message }}</span>@enderror</label>@endif
                    @endif
                    <label class="field"><span>Order note</span><textarea class="input" rows="2" wire:model="note" placeholder="e.g. Call before delivery"></textarea>@error('note')<span class="err">{{ $message }}</span>@enderror</label>
                </div>
            </section>
        </div>

        <div class="oc-col">
            <section class="card"><div class="card-h">Summary</div>
                <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
                    <div style="display:flex;flex-direction:column;gap:10px;font-size:14px">
                        <div style="display:flex;justify-content:space-between"><span class="sub">Subtotal</span><b>{{ Money::format($subtotal) }}</b></div>
                        <div style="display:flex;justify-content:space-between"><span class="sub">Delivery</span><b>{{ Money::format($delivery) }}</b></div>
                        @if ($giftCharge)<div style="display:flex;justify-content:space-between"><span class="sub">Gift wrap</span><b>{{ Money::format($giftCharge) }}</b></div>@endif
                        <div style="display:flex;justify-content:space-between;align-items:center;gap:12px"><span class="sub">Discount @if ($discount)<b style="color:var(--good-ink)">-{{ Money::format($discount) }}</b>@endif</span><input class="input" style="width:120px;text-align:right;text-transform:uppercase" wire:model.live.debounce.500ms="couponCode" placeholder="Coupon" aria-label="Coupon code" autocomplete="off"></div>
                        @if ($couponError)<p class="err">{{ $couponError }}</p>@endif
                        @error('couponCode')<p class="err">{{ $message }}</p>@enderror
                        @if ($canDiscount)
                            <div style="display:flex;justify-content:space-between;align-items:center;gap:12px"><span class="sub">Staff discount @if ($staffDiscountAmount)<b style="color:var(--good-ink)">-{{ Money::format($staffDiscountAmount) }}</b>@endif</span><input class="input" style="width:120px;text-align:right" inputmode="decimal" wire:model.live.debounce.500ms="staffDiscount" placeholder="{{ \App\Domain\Support\Money::symbol() }} 0" aria-label="Staff discount" autocomplete="off"></div>
                            @error('staffDiscount')<p class="err">{{ $message }}</p>@enderror
                        @endif
                        <div class="sep"></div>
                        <div style="display:flex;justify-content:space-between;font-size:17px"><b>Total</b><b>{{ Money::format(max(0, $subtotal - $discount - $staffDiscountAmount) + $delivery + $giftCharge) }}</b></div>
                    </div>
                    <label class="field"><span>Payment</span><select id="paymentMethod" class="input" wire:model="paymentMethod"><option value="cod">Cash on delivery</option>@if ($accountLeft !== null)<option value="account">On account ({{ Money::format($accountLeft) }} left)</option>@endif</select>@if ($group)<span class="help">{{ $group->name }}: their wholesale prices are used.</span>@endif</label>
                    @if ($canConfirm)
                        <label style="display:flex;gap:10px;align-items:center"><input type="checkbox" class="cb" wire:model="markConfirmed"><span>Mark as confirmed</span></label>
                    @endif
                    <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="save"><span wire:loading.remove wire:target="save">Create order</span><span wire:loading wire:target="save">Creating…</span></button>
                    <a href="{{ route('admin.orders.index') }}" wire:navigate class="btn btn-ghost">Cancel</a>
                </div>
            </section>

        </div>
    </form>
</div>
