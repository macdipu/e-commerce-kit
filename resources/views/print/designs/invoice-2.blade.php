{{-- Invoice 2 · A4: bold black and white, solid INVOICE chip, black table head and footer bar. --}}
<div class="col" style="padding:12mm 14mm 0;gap:6mm;font-size:11.5px;flex:1">
    <div class="row between" style="align-items:flex-start">
        <div class="col" style="gap:1mm">@include('print.parts.brand', ['brSize' => 13])<b style="font-size:18px;margin-top:2mm">{{ $shop['name'] }}</b><div class="mute">@include('print.parts.shop-lines')</div></div>
        <div class="col r" style="gap:2mm;align-items:flex-end"><span class="chip ink" style="font-size:18px;padding:1.5mm 6mm;border-radius:1.5mm">INVOICE</span><span><span class="mute">No.</span> <b>{{ $o->number }}</b></span><span><span class="mute">Date</span> <b>{{ $k->date($o->date) }}</b></span></div>
    </div>
    @if ($shop['header'])<p class="b">{{ $shop['header'] }}</p>@endif
    <div class="row" style="gap:10mm;border-top:2px solid var(--ink);border-bottom:2px solid var(--ink);padding:3.5mm 0">
        <div class="col grow" style="gap:.6mm"><span class="k" style="color:var(--ink)">Invoice to</span><b style="font-size:14px">{{ $o->name }}</b><span>{{ $o->phone }}</span><span>{{ $o->fullAddress() }}</span></div>
        <div class="col" style="gap:.6mm;min-width:55mm"><span class="k" style="color:var(--ink)">Payment</span><b>{{ $o->method }}</b>@if ($o->courier)<span>Courier: {{ $o->courier }}</span>@endif @if ($o->consignment)<span>Tracking: {{ $o->consignment }}</span>@endif</div>
    </div>
    @include('print.parts.items', ['itRows' => $items, 'itCols' => ['sl', 'name', 'unit', 'qty', 'total'], 'itCls' => 'dark', 'itFrom' => $from])
    @include('print.parts.continued')
    @if ($last)
        <div class="row" style="gap:10mm;align-items:flex-start">
            <div class="col grow" style="gap:2mm">@if ($o->note)<p><b>Note:</b> {{ $o->note }}</p>@endif<p class="sb">Thank you for your order!</p></div>
            <div class="col" style="width:72mm;gap:2mm">@include('print.parts.totals', ['totDue' => 'Total'])
                <div class="row between inv" style="padding:3mm 4mm;margin-top:3mm;font-size:14px"><b>{{ $o->isCod() ? 'Payable' : $o->paidWord('Paid') }}</b><b>{{ $k->money($o->due) }}</b></div>
            </div>
        </div>
    @endif
    <div style="flex:1"></div>
    @include('print.parts.foot')
    <div class="row between center inv" style="margin:0 -14mm;padding:4mm 14mm;gap:6mm;font-size:11px">
        <span>{{ implode('  ·  ', array_filter([$shop['phone'], $shop['facebook'], $shop['website']])) }}</span><span>Page {{ $pg }} of {{ $pages }}</span>
    </div>
</div>
