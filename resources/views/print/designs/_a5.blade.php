{{-- Shared by Invoice 13 and 14 (A5 landscape): store name and big "Invoice", delivery partner and ID, SKU and weight columns,
     ruled totals grid and a shipping-note band. Params: $a5Compare (true = crossed-out regular price above the unit price). --}}
<div class="col" style="padding:7mm 8mm 0;gap:3.5mm;font-size:9.5px;flex:1">
    <div class="row between center"><div class="row center" style="gap:2.5mm">@include('print.parts.brand', ['brSize' => 9])<div class="col"><b style="font-size:14px">{{ $shop['name'] }}</b><span class="mute">@include('print.parts.shop-lines', ['slSep' => true])</span></div></div><b style="font-size:24px">Invoice</b></div>
    <div class="row" style="gap:5mm">
        <div class="col grow" style="gap:.3mm"><span class="k">Bill to</span><b style="font-size:11px">{{ $o->name }} · {{ $o->phone }}</b><span class="clamp2">{{ $o->fullAddress() }}</span></div>
        <div class="col" style="gap:.3mm;width:48mm"><span><span class="mute">Invoice</span> <b>{{ $o->number }}</b></span><span><span class="mute">Date</span> {{ $k->date($o->date) }}</span><span><span class="mute">Payment</span> {{ $o->method }}</span></div>
        <div class="col" style="gap:.3mm;width:46mm"><span><span class="mute">Delivery partner</span> <b>{{ $o->courier ?? '—' }}</b></span><span><span class="mute">Delivery ID</span> <span class="mono">{{ $o->consignment ?? '—' }}</span></span><span><span class="mute">Weight</span> {{ $k->weight($o->weight()) }}</span></div>
    </div>
    @include('print.parts.items', ['itRows' => $items, 'itCols' => array_merge(['sl', 'img', 'sku', 'name', 'weight', 'unit', 'qty', 'total'], ! empty($a5Compare) ? ['compare'] : []), 'itCls' => 'grid', 'itFrom' => $from, 'itLabels' => ['sl' => 'SL', 'unit' => 'Unit price ('.\App\Domain\Support\Money::currency().')', 'total' => 'Amount']])
    @include('print.parts.continued')
    <div style="flex:1"></div>
    @if ($last)
        <div class="row between end" style="gap:8mm">
            <div class="col grow" style="gap:1mm">@if ($o->note)<p class="clamp2"><b>Note:</b> {{ $o->note }}</p>@endif @include('print.parts.foot')</div>
            <div class="tot grid" style="width:66mm">
                <div><span>Sub total</span><span>{{ $k->money($o->subtotal) }}</span></div>
                @if ($o->discount)<div><span>Discount</span><span>−{{ $k->money($o->discount) }}</span></div>@endif
                <div><span>Delivery fee</span><span>{{ $k->money($o->delivery) }}</span></div>@if ($o->gift)<div><span>Gift wrap</span><span>{{ $k->money($o->gift) }}</span></div>@endif
                @if ($o->vat)<div><span>VAT included</span><span>{{ $k->money($o->vat) }}</span></div>@endif
                <div class="b"><span>Grand total</span><span>{{ $k->money($o->total) }}</span></div>
                @if ($o->paid)<div><span>Paid</span><span>−{{ $k->money($o->paid) }}</span></div>@endif
                <div class="due"><span>{{ $o->owed > 0 ? 'To pay later' : 'Due amount' }}</span><span>{{ $k->money($o->due + $o->owed) }}</span></div>
            </div>
        </div>
    @else
        @include('print.parts.foot')
    @endif
    <p class="soft" style="margin:3mm -8mm 0;padding:2.5mm 8mm;border-top:1px solid var(--line)"><b>Shipping note:</b> {{ $shop['shippingNote'] !== '' ? $shop['shippingNote'] : 'Please check the parcel in front of the delivery person.' }} <span class="page-no" style="float:right">{{ $pg }} / {{ $pages }}</span></p>
</div>
