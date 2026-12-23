{{-- Sticker 2 · 3 × 4 in: shop and order, full address, ruled product table, totals, barcode. --}}
<div class="col" style="padding:2.5mm;gap:1.6mm;flex:1;font-size:9px">
    <div class="row between center" style="border-bottom:1.5px solid #000;padding-bottom:1.2mm"><div class="row center" style="gap:1.5mm;min-width:0">@include('print.parts.brand')<div class="col" style="min-width:0"><b class="clip" style="font-size:11px">{{ $shop['name'] }}</b><span class="clip">{{ $shop['phone'] }}</span></div></div><div class="col r"><b class="mono">{{ $o->number }}</b><span class="tiny">{{ $k->date($o->date) }}</span></div></div>
    <div class="col" style="gap:.3mm"><span class="k">Deliver to</span><b style="font-size:12px">{{ $o->name }}</b><b style="font-size:12px">{{ $o->phone }}</b><span class="clamp3">{{ $o->fullAddress() }}</span></div>
    @if ($o->courier)<div class="row between"><span><b>{{ $o->courier }}</b></span><span class="mono b">{{ $o->consignment }}</span></div>@endif
    @include('print.parts.sitems', ['siRows' => $items, 'siPrice' => true, 'siCls' => 'grid'])
    @include('print.parts.continued')
    @if ($last)
        <div class="tot" style="gap:.4mm">
            <div><span>Subtotal</span><span>{{ $k->money($o->subtotal) }}</span></div>
            @if ($o->discount)<div><span>Discount</span><span>−{{ $k->money($o->discount) }}</span></div>@endif
            <div><span>Delivery</span><span>{{ $k->money($o->delivery) }}</span></div>@if ($o->gift)<div><span>Gift wrap</span><span>{{ $k->money($o->gift) }}</span></div>@endif
            <div class="due" style="font-size:1.25em"><span>{{ $o->isCod() ? 'COD' : $o->paidWord('Paid') }}</span><span>{{ $k->money($o->due) }}</span></div>
        </div>
    @endif
    <div style="flex:1"></div>
    <div>{{ $k->bc($o->parcelId()) }}<div class="c mono tiny">{{ $o->parcelId() }}</div></div>
</div>
