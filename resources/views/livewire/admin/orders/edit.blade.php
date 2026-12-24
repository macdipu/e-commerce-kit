@php
    use App\Domain\Support\Money;
    use Illuminate\Support\Str;

    $chev = '<svg class="i i-sm" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path d="m9 6 6 6-6 6"></path></svg>';
    $trash = '<svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6h18"></path><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"></path><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg>';
    $warn = '<svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3"></path><path d="M12 9v4M12 17h.01"></path></svg>';
    $method = strtolower((string) $order->payment_method) === 'cod' ? 'Cash on delivery' : $order->methodName();
@endphp
<div style="display:flex;flex-direction:column;gap:20px">
    @unless ($inline)
        <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end"><div style="display:flex;flex-direction:column;gap:4px"><h1 class="h1">Edit order #{{ $order->order_number }}</h1></div><div style="display:flex;gap:12px;flex-wrap:wrap"></div></div>
        <nav class="crumb" aria-label="Breadcrumb"><a href="{{ route('admin.orders.index') }}" wire:navigate>Orders</a>{!! $chev !!}<b>Edit order #{{ $order->order_number }}</b></nav>
    @endunless

    @if (! $editable)
        <div class="banner-note warn" role="status">{!! $warn !!}<span>This order is already with the courier or closed, so it cannot be edited. Change its status from the order page instead.</span></div>
    @elseif (! $order->status->needsConfirmation())
        <div class="banner-note" role="status">{!! $warn !!}<span>This order is already {{ mb_strtolower($order->status->label()) }}. Changing items will recalculate the total and add a note to the activity log.</span></div>
    @endif
    @if ($error)<div class="banner-note bad" role="alert">{!! $warn !!}<span>{{ $error }}</span></div>@endif

    <form wire:submit="save" class="oc-form">
        <div class="oc-col">
            <section class="card"><div class="card-h">Products</div>
                <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
                    <livewire:admin.orders.product-picker />
                    @error('items')<p class="err">{{ $message }}</p>@enderror
                    <div class="scroll-x"><table class="tbl" style="min-width:560px">
                        <thead><tr><th scope="col" style="width:46%">Product</th><th scope="col">Price ({{ \App\Domain\Support\Money::symbol() }})</th><th scope="col">Qty</th><th scope="col">Total</th><th scope="col">Remove</th></tr></thead>
                        <tbody>
                            @forelse ($items as $i => $item)
                                @php $prod = $products[$item['product_id']] ?? null; $own = $variants[$item['variant_id'] ?? 0] ?? null; $img = $own?->image ?? $prod?->primaryImage; $sku = $own?->sku ?: $prod?->sku; @endphp
                                <tr wire:key="eitem-{{ $item['item_id'] ?? 'new-'.$i.'-'.$item['product_id'].'-'.($item['variant_id'] ?? 0) }}">
                                    <td><span style="display:flex;gap:10px;align-items:center"><span class="thumb">@if ($img)<img src="{{ $img->url('thumb') }}" alt="">@else{{ mb_strtoupper(mb_substr($item['name'], 0, 1)) }}@endif</span><span><span class="v">{{ $item['name'] }}</span> @if ($item['item_id'] === null)<span class="chip c-info no-dot">new</span>@endif<br><span class="k">{{ $sku }}</span></span></span></td>
                                    <td>@if ($canChangePrice)<input class="input" style="width:96px" inputmode="decimal" wire:model.live.debounce.400ms="items.{{ $i }}.price" aria-label="Price of {{ $item['name'] }}" title="Change the price for this order only. The product's price in the shop stays the same.">@if ($priceOf($item) !== (int) $item['unit_price'])<span class="k" style="display:block;margin-top:4px">Was {{ Money::format((int) $item['unit_price']) }}</span>@endif
                                        @else<input class="input" style="width:96px" value="{{ $item['price'] }}" aria-label="Price" readonly title="You may not change prices. Products already in the order keep the price they were sold at.">@endif</td>
                                    <td><input class="input" style="width:72px" type="number" min="1" max="50" inputmode="numeric" wire:model.live.debounce.400ms="items.{{ $i }}.quantity" aria-label="Quantity"></td>
                                    <td class="v">{{ Money::format(($priceOf($item) + $extraOf($item)) * max(1, (int) $item['quantity'])) }}@if ($extraOf($item) > 0)<span class="k" style="display:block">with add-ons</span>@endif</td>
                                    <td><button type="button" class="btn btn-ghost btn-sm" wire:click="removeItem({{ $i }})" aria-label="Remove {{ $item['name'] }}">{!! $trash !!}</button></td>
                                </tr>
                                @if ($item['asked'] ?? [])
                                    <tr wire:key="eitem-q-{{ $item['item_id'] }}"><td colspan="5"><div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px">@foreach ($item['asked'] as $n => $asked)<label class="field"><span>{{ $asked }}</span><input class="input" type="text" maxlength="500" wire:model="items.{{ $i }}.answers.{{ $n }}"></label>@endforeach</div></td></tr>
                                @elseif ($item['item_id'] === null && $prod && ($asks = $questions->forProduct($prod))->isNotEmpty())
                                    <tr wire:key="eitem-q-new-{{ $i }}"><td colspan="5"><div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px"><x-question-fields admin :questions="$asks" :model="'items.'.$i.'.answers'" :id="'iq-'.$i" /></div></td></tr>
                                @endif
                            @empty
                                <tr><td colspan="5" class="muted" style="text-align:center;padding:24px">No products. Add at least one.</td></tr>
                            @endforelse
                        </tbody>
                    </table></div>
                    @error('items.*.quantity')<p class="err">{{ $message }}</p>@enderror
                    @error('items.*.price')<p class="err">{{ $message }}</p>@enderror
                    @if ($canChangePrice)<p class="help">You can change a product's price for this order only. Use the Discount box on the right for money off the whole order.</p>@endif
                </div>
            </section>

            <section class="card"><div class="card-h">Customer</div>
                <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
                        <label class="field"><span>Phone number</span>
                            @if ($canSeePhone)
                                <input class="input" type="text" inputmode="tel" wire:model="phone" placeholder="01XXXXXXXXX" @error('phone') aria-invalid="true" @enderror>
                            @else
                                {{-- No "view full phone numbers" permission: only the masked number is shown. --}}
                                <input class="input" type="text" inputmode="tel" wire:model="phone" placeholder="Type a new number to change it" autocomplete="off" @error('phone') aria-invalid="true" @enderror>
                                <span class="help">Saved number: {{ $maskedPhone }}. Leave empty to keep it.</span>
                            @endif
                            @error('phone')<span class="err">{{ $message }}</span>@enderror</label>
                        <label class="field"><span>Full name</span><input class="input" type="text" wire:model="name" @error('name') aria-invalid="true" @enderror>@error('name')<span class="err">{{ $message }}</span>@enderror</label>
                        <label class="field"><span>Email (optional)</span><input class="input" type="email" value="{{ $order->customer_email }}" readonly title="The email given with the order. It cannot be changed here."></label>
                        <div class="field"><span>Customer type</span><p class="input" style="display:flex;align-items:center">{{ $existingCustomer && $existingCustomer->orders_count > 1 ? 'Existing customer: '.$existingCustomer->orders_count.' orders' : 'New customer' }}</p></div>
                    </div>
                </div>
            </section>

            <section class="card"><div class="card-h">{{ $handover === 'delivery' ? 'Delivery address' : 'Handing over' }}</div>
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
                    <label class="field"><span>Address</span><input class="input" type="text" wire:model="address" @error('address') aria-invalid="true" @enderror>@error('address')<span class="err">{{ $message }}</span>@enderror</label>
                    @endif
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">
                        @if ($handover === 'delivery' && $districts->isNotEmpty())
                        <label class="field"><span>District</span><select class="input" wire:model.live="districtId"><option value="">Select…</option>@foreach ($districts as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</select>@error('districtId')<span class="err">{{ $message }}</span>@enderror</label>
                        <label class="field"><span>Delivery area</span><select class="input" wire:model="thanaId" @disabled(! $districtId)><option value="">—</option>@foreach ($thanas as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach</select>@error('thanaId')<span class="err">{{ $message }}</span>@enderror</label>
                        @endif
                        @if ($handover === 'delivery')
                        <label class="field"><span>Courier</span><select class="input" disabled title="Coming soon: pick the courier here. For now book it from the order page."><option>Decide later</option></select></label>
                        @endif
                    </div>
                    @if ($order->answers)
                        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px">@foreach ($order->answers as $n => $a)<label class="field" wire:key="oa-{{ $n }}"><span>{{ $a['question'] }}</span><input class="input" type="text" maxlength="500" wire:model="orderAnswers.{{ $n }}"></label>@endforeach</div>
                    @endif
                    @if ($order->is_gift || \App\Domain\Checkout\GiftWrap::enabled())
                        <label style="display:flex;gap:10px;align-items:center"><input type="checkbox" class="cb" wire:model.live="gift"><span>Gift wrap ({{ Money::format($giftPrice) }})</span></label>
                        @if ($gift)<label class="field"><span>Gift message</span><textarea class="input" rows="2" maxlength="300" wire:model="giftMessage" placeholder="Printed on the gift slip"></textarea>@error('giftMessage')<span class="err">{{ $message }}</span>@enderror</label>@endif
                    @endif
                    <label class="field"><span>Order note</span><textarea class="input" rows="2" wire:model="note"></textarea>@error('note')<span class="err">{{ $message }}</span>@enderror</label>
                </div>
            </section>
        </div>

        <div class="oc-col">
            <section class="card"><div class="card-h">Summary</div>
                <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
                    <div style="display:flex;flex-direction:column;gap:10px;font-size:14px">
                        <div style="display:flex;justify-content:space-between"><span class="sub">Subtotal</span><b>{{ Money::format($subtotal) }}</b></div>
                        <div style="display:flex;justify-content:space-between;align-items:center;gap:12px"><span class="sub">Delivery <button type="button" wire:click="autoDelivery" class="link" style="font-size:12.5px">Use area rate</button></span><input class="input" style="width:96px;text-align:right" inputmode="decimal" wire:model.live.debounce.400ms="deliveryCharge" aria-label="Delivery charge"></div>
                        @error('deliveryCharge')<p class="err">{{ $message }}</p>@enderror
                        @if ($giftCharge)<div style="display:flex;justify-content:space-between"><span class="sub">Gift wrap</span><b>{{ Money::format($giftCharge) }}</b></div>@endif
                        <div style="display:flex;justify-content:space-between;align-items:center;gap:12px"><span class="sub">Discount @if ($order->staff_discount > 0)<span class="tag tag-warn" title="Given by staff">Staff {{ Money::format($order->staff_discount) }}</span>@endif</span><input class="input" style="width:96px;text-align:right" inputmode="decimal" wire:model.live.debounce.400ms="discount" aria-label="Discount" @if (! $canDiscount) readonly title="You may not change the discount" @endif></div>
                        @if ($canDiscount)<p class="help">A discount above the offer or coupon is saved as a staff discount, with your name.</p>@endif
                        @error('discount')<p class="err">{{ $message }}</p>@enderror
                        <div class="sep"></div>
                        <div style="display:flex;justify-content:space-between;font-size:17px"><b>Total</b><b>{{ Money::format($subtotal - $discountAmount + $delivery + $giftCharge) }}</b></div>
                        @if ($order->paid_amount > 0)
                            <div style="display:flex;justify-content:space-between"><span class="sub">Already paid</span><b>{{ Money::format($order->paid_amount) }}</b></div>
                        @endif
                    </div>
                    <label class="field"><span>Payment</span><select class="input" disabled title="The payment method cannot be changed after the order is placed"><option>{{ $method }}</option></select></label>
                    <label class="field"><span>Status</span><select class="input" disabled title="Change the status on the order page, so stock and messages follow the normal steps"><option>{{ $order->status->label() }}</option></select></label>
                    <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="save" @disabled(! $editable)><span wire:loading.remove wire:target="save">Save order</span><span wire:loading wire:target="save">Saving…</span></button>
                    @if ($inline)
                        <button type="button" wire:click="$dispatch('order-edit-closed')" class="btn btn-ghost">Cancel</button>
                    @else
                        <a href="{{ route('admin.orders.show', $order) }}" wire:navigate class="btn btn-ghost">Cancel</a>
                    @endif
                </div>
            </section>

            @if ($canCheck)
                <section class="card"><div class="card-h">Fraud check</div>
                    <div style="padding:20px;display:flex;flex-direction:column;gap:16px">
                        @if ($courierSummary && $courierSummary['total'])
                            @php $p = $courierSummary['percent']; @endphp
                            <div style="display:flex;gap:12px;align-items:center;flex-wrap:wrap"><span class="risk {{ $p === null ? 'none' : ($p < 50 ? 'high' : ($p < 70 ? 'med' : '')) }}">{{ $p === null ? 'Unknown' : ($p < 50 ? 'High risk' : ($p < 70 ? 'Medium risk' : 'Low risk')) }}</span><span class="sub">Delivered {{ $courierSummary['delivered'] }} of {{ $courierSummary['total'] }} parcels</span></div>
                        @else
                            <p class="sub">No saved courier record for this number yet.</p>
                        @endif
                        @if ($canSeePhone)
                            <a href="{{ route('admin.customers.check', ['phone' => $order->shipping_phone]) }}" target="_blank" class="btn btn-outline btn-sm"><svg class="i" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"></path><path d="m9 12 2 2 4-4"></path></svg> Open full check</a>
                        @endif
                    </div>
                </section>
            @endif
        </div>
    </form>
</div>
