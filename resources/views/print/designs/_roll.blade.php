{{-- Shared by Stickers 10, 11 and 15 (label rolls; the length follows the order).
     Params: $rlNote (order | shipping) which note to print, $rlFont (px). --}}
<div class="col" style="padding:2.5mm 2.5mm 4mm;gap:1.4mm;font-size:{{ $rlFont ?? 8.5 }}px">
    <div class="col center c" style="gap:.3mm;border-bottom:1.5px solid #000;padding-bottom:1.2mm">@include('print.parts.brand')<b style="font-size:1.25em">{{ $shop['name'] }}</b>@if ($shop['phone'])<span>{{ $shop['phone'] }}</span>@endif</div>
    <div class="row between"><b class="mono">{{ $o->number }}</b><span>{{ $k->date($o->date) }}</span></div>
    <div class="col" style="gap:.2mm"><span class="k">To</span><b style="font-size:1.25em">{{ $o->name }}</b><b style="font-size:1.25em">{{ $o->phone }}</b><span>{{ $o->fullAddress() }}</span></div>
    @if ($o->courier)<div class="row between"><b>{{ $o->courier }}</b><span class="mono b">{{ $o->consignment }}</span></div>@endif
    @include('print.parts.sitems', ['siRows' => $items, 'siPrice' => true])
    <div class="tot" style="gap:.3mm"><div><span>Subtotal</span><span>{{ $k->money($o->subtotal) }}</span></div>@if ($o->discount)<div><span>Discount</span><span>−{{ $k->money($o->discount) }}</span></div>@endif<div><span>Delivery</span><span>{{ $k->money($o->delivery) }}</span></div>@if ($o->gift)<div><span>Gift wrap</span><span>{{ $k->money($o->gift) }}</span></div>@endif@if ($o->vat)<div><span>VAT included</span><span>{{ $k->money($o->vat) }}</span></div>@endif</div>
    <div class="row between inv" style="padding:1.2mm 1.5mm;font-size:1.2em"><b>{{ $o->isCod() ? 'COD' : $o->paidWord('PAID') }}</b><b>{{ $k->money($o->due) }}</b></div>
    @php $rlText = ($rlNote ?? 'shipping') === 'order' ? $o->note : ($shop['shippingNote'] !== '' ? $shop['shippingNote'] : null); @endphp
    @if ($rlText)<div class="frame" style="padding:.8mm 1.2mm"><b>{{ ($rlNote ?? 'shipping') === 'order' ? 'Order note' : 'Shipping note' }}:</b> {{ $rlText }}</div>@endif
    <div>{{ $k->bc($o->parcelId()) }}<div class="c mono tiny">{{ $o->parcelId() }}</div></div>
</div>
