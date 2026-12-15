{{-- Invoice 5 · 200 × 148 mm: three columns (customer, shop, invoice + barcode), dark table head, note left and totals right. --}}
<div class="col" style="padding:7mm 8mm 6mm;gap:4mm;font-size:10px;flex:1">
    <div class="row between center"><div class="row center" style="gap:2.5mm">@include('print.parts.brand', ['brSize' => 9])<b style="font-size:14px">{{ $shop['name'] }}</b></div><span class="chip">INVOICE</span></div>
    @if ($shop['header'])<p class="mute">{{ $shop['header'] }}</p>@endif
    <div class="row" style="gap:5mm;align-items:stretch">
        <div class="col grow" style="gap:.4mm"><span class="k">Billing to</span><b style="font-size:11.5px">{{ $o->name }}</b><b>{{ $o->phone }}</b><span class="clamp3">{{ $o->fullAddress() }}</span></div>
        <div class="col grow" style="gap:.4mm;border-left:1px solid var(--line);padding-left:5mm"><span class="k">Contact us</span><b>{{ $shop['shop'] }}</b><div class="mute">@include('print.parts.shop-lines')</div></div>
        <div class="col" style="gap:.4mm;width:56mm;border-left:1px solid var(--line);padding-left:5mm"><span><span class="mute">Invoice</span> <b>{{ $o->number }}</b></span><span><span class="mute">Date</span> {{ $k->date($o->date) }}</span><span><span class="mute">Payment</span> {{ $o->method }}</span>@if ($o->courier)<span><span class="mute">Courier</span> {{ $o->courier }}{{ $o->consignment ? ' · '.$o->consignment : '' }}</span>@endif<div style="margin-top:1mm">{{ $k->bc($o->number, 'bc') }}</div></div>
    </div>
    @include('print.parts.items', ['itRows' => $items, 'itCols' => ['sl', 'name', 'unit', 'qty', 'total'], 'itCls' => 'dark', 'itFrom' => $from])
    @include('print.parts.continued')
    <div style="flex:1"></div>
    @if ($last)
        <div class="row between end" style="gap:8mm">
            <div class="col grow" style="gap:1mm">@if ($o->note)<p class="clamp2"><b>Note:</b> {{ $o->note }}</p>@endif @if ($shop['shippingNote'])<p class="clamp2 mute">{{ $shop['shippingNote'] }}</p>@endif</div>
            <div style="width:64mm">@include('print.parts.totals')</div>
        </div>
    @endif
    <div class="row between end hr" style="padding-top:2mm">@include('print.parts.foot')<span class="page-no nw">{{ $pg }} / {{ $pages }}</span></div>
</div>
