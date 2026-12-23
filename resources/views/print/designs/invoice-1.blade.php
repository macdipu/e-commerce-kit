{{-- Invoice 1 · A4: product photos, brand-tinted bands, payable band and a signature line. --}}
<div class="col" style="padding:12mm 14mm 10mm;gap:5mm;font-size:11.5px;flex:1">
    <div class="row between" style="align-items:flex-start;gap:8mm">
        <div class="row center" style="gap:3mm">@include('print.parts.brand', ['brSize' => 14])<div class="col"><b style="font-size:17px">{{ $shop['name'] }}</b>@if ($shop['tagline'])<span class="mute">{{ $shop['tagline'] }}</span>@endif</div></div>
        <div class="col r"><b class="pa up" style="font-size:24px;letter-spacing:.1em">Invoice</b><span class="sb">{{ $o->number }}</span><span class="mute">{{ $k->date($o->date) }}</span></div>
    </div>
    @if ($shop['header'])<p class="pa-soft" style="padding:2mm 3mm;border-radius:1.5mm">{{ $shop['header'] }}</p>@endif
    <div class="row pa-soft" style="padding:4mm 5mm;border-radius:2mm;gap:8mm">
        <div class="col grow" style="gap:.6mm"><span class="k">Bill to</span><b style="font-size:13px">{{ $o->name }}</b><span>{{ $o->phone }}</span><span>{{ $o->fullAddress() }}</span></div>
        <div class="col grow" style="gap:.6mm"><span class="k">From</span><b>{{ $shop['shop'] }}</b>@include('print.parts.shop-lines')</div>
        <div class="col" style="gap:.6mm;min-width:40mm"><span class="k">Payment</span><b>{{ $o->method }}</b>@if ($o->courier)<span>{{ $o->courier }}{{ $o->consignment ? ' · '.$o->consignment : '' }}</span>@endif</div>
    </div>
    @include('print.parts.items', ['itRows' => $items, 'itCols' => ['sl', 'img', 'name', 'unit', 'qty', 'total'], 'itCls' => 'brand', 'itFrom' => $from])
    @include('print.parts.continued')
    @if ($last)
        <div class="row" style="gap:10mm;align-items:flex-start">
            <div class="col grow" style="gap:2mm">@if ($o->note)<div class="box"><span class="k">Order note</span><p>{{ $o->note }}</p></div>@endif @if ($shop['shippingNote'])<div class="box"><span class="k">Shipping note</span><p>{{ $shop['shippingNote'] }}</p></div>@endif</div>
            <div style="width:72mm">@include('print.parts.totals', ['totDue' => 'Total'])</div>
        </div>
        <div class="row between center pa-bg" style="padding:3.5mm 5mm;border-radius:2mm;font-size:14px"><b>{{ $o->isCod() ? 'Payable amount' : $o->paidWord('Paid in full') }}</b><b style="font-size:18px">{{ $k->money($o->due) }}</b></div>
    @endif
    <div style="flex:1"></div>
    <div class="row between" style="gap:20mm;padding-top:8mm"><span class="grow hr mute" style="padding-top:1.5mm">Customer signature</span><span class="grow hr mute r" style="padding-top:1.5mm">Authorised signature</span></div>
    <div class="row between end">@include('print.parts.foot')<span class="page-no">Page {{ $pg }} of {{ $pages }}</span></div>
</div>
