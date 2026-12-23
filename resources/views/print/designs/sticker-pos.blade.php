{{-- POS receipt · 80 mm roll (length follows the order): issued-to block, ruled items, black total bar, seller, barcode. --}}
<div class="col" style="padding:4mm 4mm 6mm;gap:2mm;font-size:10px">
    <div class="col center c" style="gap:.6mm">@include('print.parts.brand')<b style="font-size:13px">{{ $shop['name'] }}</b><span>{{ $shop['address'] }}</span><span>{{ $shop['phone'] }}</span>@if ($shop['bin'])<span>BIN: {{ $shop['bin'] }}</span>@endif</div>
    <div class="dash"></div>
    <div class="row between"><span>Receipt <b>{{ $o->number }}</b></span><span>{{ $k->date($o->date, true) }}</span></div>
    <div class="col" style="gap:.2mm"><span class="k">Issued to</span><b>{{ $o->name }}</b><span>{{ $o->phone }}</span><span>{{ $o->fullAddress() }}</span></div>
    <div class="dash"></div>
    <table class="it" style="font-size:1em">
        <thead><tr><th>Item</th><th class="c" style="width:10%">Qty</th><th class="r" style="width:24%">Amount</th></tr></thead>
        <tbody>@foreach ($items as $i)<tr><td>{{ $i['name'] }}{{ $i['variant'] ? ' · '.$i['variant'] : '' }}<div class="tiny">@ {{ $k->amount($i['unit']) }}</div></td><td class="c">{{ $i['qty'] }}</td><td class="r">{{ $k->amount($i['total']) }}</td></tr>@endforeach</tbody>
    </table>
    <div class="tot" style="gap:.6mm">
        <div><span>Subtotal</span><span>{{ $k->money($o->subtotal) }}</span></div>
        @if ($o->discount)<div><span>Discount</span><span>−{{ $k->money($o->discount) }}</span></div>@endif
        <div><span>Delivery</span><span>{{ $k->money($o->delivery) }}</span></div>@if ($o->gift)<div><span>Gift wrap</span><span>{{ $k->money($o->gift) }}</span></div>@endif
        @if ($o->paid)<div><span>Paid</span><span>−{{ $k->money($o->paid) }}</span></div>@endif
    </div>
    <div class="row between inv" style="padding:1.8mm 2mm;font-size:13px"><b>{{ $o->isCod() ? 'TOTAL DUE' : $o->paidWord('PAID') }}</b><b>{{ $k->money($o->due) }}</b></div>
    <span class="c">{{ $o->method }}{{ $o->courier ? ' · '.$o->courier : '' }}</span>
    @if ($o->note)<p><b>Note:</b> {{ $o->note }}</p>@endif
    <div>{{ $k->bc($o->number) }}<div class="c mono tiny">{{ $o->number }}</div></div>
    <p class="c">Seller: {{ $shop['shop'] }}<br>{{ $shop['footer'] !== '' ? $shop['footer'] : 'Thank you!' }}</p>
</div>
