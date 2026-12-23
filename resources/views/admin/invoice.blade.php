@php
    use App\Domain\Support\Money;
    use App\Domain\Support\Phone;
    use Illuminate\Support\Str;

    $single = $orders->count() === 1 ? $orders->first() : null;
    $title = $label
        ? ($single ? 'Label '.$single->order_number : $orders->count().' labels')
        : ($single ? 'Invoice '.$single->order_number : $orders->count().' invoices');
    $method = fn ($o) => strtolower((string) $o->payment_method) === 'cod' ? 'Cash on delivery' : $o->methodName();
    $area = fn ($o) => collect([$o->thana_name, $o->district_name])->filter()->implode(', ');
    $phoneOf = fn ($o) => $showPhone ? $o->shipping_phone : Phone::mask($o->shipping_phone);
    // Always "Powered by HelloSquare" (NOTICE, AGPL-3.0 section 7(b)).
    $footer = trim(($business['footer'] !== '' ? $business['footer'] : 'Thank you for shopping with '.$business['shop'].'.').' Powered by HelloSquare.');
@endphp
<x-layouts::admin :title="$title">
    <nav class="crumb no-print" aria-label="Breadcrumb"><a href="{{ route('admin.orders.index') }}">Orders</a><x-admin.lucide name="chevron-right" class="i i-sm" width="16" height="16" />@if ($single)<a href="{{ route('admin.orders.show', $single) }}">{{ $single->order_number }}</a><x-admin.lucide name="chevron-right" class="i i-sm" width="16" height="16" />@endif<b>{{ $label ? 'Label' : 'Invoice' }}</b></nav>
    <div class="no-print" data-page-head style="display:flex;gap:12px;flex-wrap:wrap;justify-content:space-between;align-items:center"><h1 class="h1">{{ $title }}</h1><div style="display:flex;gap:12px;flex-wrap:wrap">@if ($single)<a href="{{ route('admin.orders.invoices', ['ids' => $single->id] + ($label ? [] : ['type' => 'label'])) }}" class="btn btn-ghost">{{ $label ? 'Invoice' : 'Print label' }}</a>@endif<button type="button" class="btn btn-outline" onclick="window.print()" title="Your browser's print window can save the page as a PDF file: choose “Save as PDF”"><x-admin.lucide name="download" /> Download PDF</button><button type="button" class="btn btn-primary" onclick="window.print()"><x-admin.lucide name="printer" /> Print</button></div></div>

    @if ($label)
        {{-- Parcel labels (about 100 × 150 mm each) --}}
        <div class="hs-labels">
            @foreach ($orders as $order)
                @php $parcel = $order->shipments->first(); @endphp
                <article class="paper hs-label">
                    <header class="flex items-start justify-between gap-3" style="border-bottom:2px solid #02061D;padding-bottom:8px">
                        <div>
                            <p style="font-size:12px;color:#636B7D">From</p>
                            <p style="font-weight:600">{{ $business['shop'] }}</p>
                            @if ($business['phone'])<p style="font-size:12px">{{ $business['phone'] }}</p>@endif
                        </div>
                        <div style="text-align:right">
                            <p style="font-size:20px;font-weight:700;letter-spacing:.02em">{{ $order->order_number }}</p>
                            <p style="font-size:12px;color:#636B7D">{{ $order->placed_at->format('d M Y') }}</p>
                        </div>
                    </header>
                    <section style="padding:10px 0;border-bottom:1px dashed #9BA2AE">
                        <p style="font-size:12px;color:#636B7D">To</p>
                        <p style="font-size:18px;font-weight:600">{{ $order->shipping_name }}</p>
                        <p style="font-size:16px;font-weight:600;letter-spacing:.03em">{{ $phoneOf($order) }}</p>
                        <p>{{ $order->isDelivery() ? $order->shipping_address : $order->handoverText() }}</p>
                        @if ($area($order))<p style="font-weight:600">{{ $area($order) }}</p>@endif
                    </section>
                    <section class="flex items-end justify-between gap-3" style="padding-top:10px">
                        <div>
                            <p style="font-size:12px;color:#636B7D">Courier</p>
                            <p style="font-weight:600">{{ $parcel ? Str::headline($parcel->courier) : ($order->isDelivery() ? 'Not booked yet' : 'Not needed') }}</p>
                            @if ($parcel)<p style="font-family:ui-monospace,Consolas,monospace;font-size:14px">{{ $parcel->consignment_id }}</p>@endif
                            <p style="font-size:12px;margin-top:4px">{{ (int) $order->items->sum('quantity') }} item(s)</p>
                        </div>
                        <div style="text-align:right">
                            <p style="font-size:12px;color:#636B7D">{{ $order->amountDue() > 0 ? 'Collect (COD)' : ($order->owed() > 0 ? 'On account: '.Money::format($order->owed()) : 'Paid') }}</p>
                            <p style="font-size:24px;font-weight:700">{{ Money::format($order->amountDue()) }}</p>
                        </div>
                    </section>
                    <x-answers :list="$order->answers" style="margin-top:8px;font-size:12px" />
                    @if ($order->customer_note)<p style="margin-top:8px;font-size:12px"><b>Note:</b> {{ Str::limit($order->customer_note, 120) }}</p>@endif
                </article>
            @endforeach
        </div>
    @else
        @foreach ($orders as $order)
            @php $parcel = $order->shipments->first(); @endphp
            <article class="paper hs-invoice" style="max-width:820px;width:100%;padding:36px;margin:0 auto;display:flex;flex-direction:column;gap:28px">
                <div style="display:flex;justify-content:space-between;gap:16px;flex-wrap:wrap"><div><p style="font-size:22px;font-weight:600;color:var(--brand)">{{ $business['name'] }}</p><p style="color:#5B6275;font-size:13px">@if ($business['address']){{ $business['address'] }}<br>@endif{{ collect([$business['phone'], $business['email']])->filter()->implode(' · ') }}@if ($business['bin'])<br>BIN: {{ $business['bin'] }}@endif</p></div><div style="text-align:right"><p style="font-size:26px;font-weight:600;letter-spacing:.04em">INVOICE</p><p style="color:#5B6275;font-size:13px">{{ $order->order_number }}<br>{{ $order->placed_at->format('j M Y') }}</p></div></div>
                <div style="display:flex;justify-content:space-between;gap:16px;flex-wrap:wrap;font-size:14px"><div><p style="color:#5B6275;font-size:12px">BILL TO</p><p style="font-weight:600">{{ $order->shipping_name }}</p><p>{{ $phoneOf($order) }}<br>{{ $order->isDelivery() ? $order->shipping_address : $order->handoverText() }}@if ($area($order)), {{ $area($order) }}@endif</p></div><div><p style="color:#5B6275;font-size:12px">PAYMENT</p><p style="font-weight:600">{{ $method($order) }}</p>@if ($parcel)<p>Courier: {{ Str::headline($parcel->courier) }}<br>Tracking: {{ $parcel->consignment_id }}</p>@endif</div></div>
                <div class="scroll-x"><table style="width:100%;border-collapse:collapse;font-size:14px;min-width:420px"><thead><tr style="text-align:left;color:#5B6275;font-size:12px"><th style="padding:8px 0;border-bottom:2px solid #02061D">ITEM</th><th style="padding:8px 0;border-bottom:2px solid #02061D;text-align:center">QTY</th><th style="padding:8px 0;border-bottom:2px solid #02061D;text-align:right">PRICE</th><th style="padding:8px 0;border-bottom:2px solid #02061D;text-align:right">TOTAL</th></tr></thead><tbody>
                    @foreach ($order->items as $item)
                        <tr><td style="padding:10px 0;border-bottom:1px solid #E5E7EB">{{ $item->name }}@if ($item->variant_title) ({{ $item->variant_title }})@endif @if ($item->bundle_components)<div style="color:#5B6275;font-size:12px">{{ collect($item->bundle_components)->map(fn ($c) => $c['quantity'].'× '.$c['name'])->implode(', ') }}</div>@endif<x-answers :list="$item->answers" style="color:#5B6275;font-size:12px" /></td><td style="padding:10px 0;border-bottom:1px solid #E5E7EB;text-align:center">{{ $item->quantity }}</td><td style="padding:10px 0;border-bottom:1px solid #E5E7EB;text-align:right">{{ Money::format($item->unit_price) }}</td><td style="padding:10px 0;border-bottom:1px solid #E5E7EB;text-align:right">{{ Money::format($item->line_total) }}</td></tr>
                    @endforeach
                </tbody></table></div>
                <div style="margin-left:auto;width:100%;max-width:300px;display:flex;flex-direction:column;gap:8px;font-size:14px">
                    <div style="display:flex;justify-content:space-between"><span>Subtotal</span><span>{{ Money::format($order->subtotal) }}</span></div>
                    @if ($order->discount_amount)<div style="display:flex;justify-content:space-between"><span>Discount @if ($order->coupon_code)({{ $order->coupon_code }})@endif</span><span>-{{ Money::format($order->discount_amount) }}</span></div>@endif
                    <div style="display:flex;justify-content:space-between"><span>Delivery</span><span>{{ Money::format($order->delivery_charge) }}</span></div>
                    @if ($vat = \App\Domain\Finance\Vat::of($order))<div style="display:flex;justify-content:space-between"><span>VAT included</span><span>{{ Money::format($vat) }}</span></div>@endif
                    @if ($order->paid_amount)
                        <div style="display:flex;justify-content:space-between"><span>Total</span><span>{{ Money::format($order->total) }}</span></div>
                        <div style="display:flex;justify-content:space-between"><span>Paid</span><span>-{{ Money::format($order->paid_amount) }}</span></div>
                    @endif
                    <div style="display:flex;justify-content:space-between;font-weight:600;font-size:17px;border-top:2px solid #02061D;padding-top:8px"><span>Amount due</span><span>{{ Money::format($order->amountDue()) }}</span></div>
                </div>
                <x-answers :list="$order->answers" style="font-size:13px" />
                @if ($order->customer_note)<p style="font-size:13px"><b>Note:</b> {{ $order->customer_note }}</p>@endif
                <p style="color:#5B6275;font-size:12.5px;border-top:1px solid #E5E7EB;padding-top:14px">{{ $footer }}</p>
            </article>
        @endforeach
    @endif

    <style>
        /* The paper stays white with dark ink in both themes (it is what gets printed). */
        .hs .hs-invoice { font-size: 14px; }
        .hs .hs-labels { display: grid; grid-template-columns: repeat(auto-fill, minmax(340px, 1fr)); gap: 16px; }
        .hs .hs-label { padding: 16px; font-size: 13.5px; line-height: 1.4; }
        @media (max-width: 699px) { .hs .hs-invoice { padding: 20px !important; } }
        @media print {
            @page { size: {{ $label ? '100mm 150mm' : 'A4' }}; margin: {{ $label ? '4mm' : '12mm' }}; }
            .hs .paper { box-shadow: none; border-radius: 0; max-width: none !important; margin: 0 !important; break-after: page; }
            .hs .paper:last-child { break-after: auto; }
            .hs .hs-labels { display: block; }
            .hs .banner-note { display: none; }
        }
    </style>
</x-layouts::admin>
