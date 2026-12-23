{{-- Shared by Stickers 14 and 16 (picking labels): one row per unit, big phone number, continues on more labels.
     Params: $pkFont (px). --}}
<div class="col" style="padding:2.5mm;gap:1.4mm;flex:1;font-size:{{ $pkFont ?? 9 }}px">
    <div class="row between center" style="border-bottom:1.5px solid #000;padding-bottom:1mm"><b class="clip">{{ $shop['name'] }}</b><b class="mono">{{ $o->number }}</b></div>
    <div class="col" style="gap:.2mm"><b class="clip" style="font-size:1.2em">{{ $o->name }}</b><b class="huge" style="font-size:2em">{{ $o->phone }}</b></div>
    <table class="it grid" style="font-size:1em"><thead><tr><th class="c" style="width:9%">#</th><th>Product (one row per unit)</th><th class="c" style="width:10%">✓</th></tr></thead>
        <tbody>@foreach ($items as $n => $i)<tr><td class="c">{{ $from + $n + 1 }}</td><td class="clip">{{ $i['sku'] ? $i['sku'].' · ' : '' }}{{ $i['name'] }}{{ $i['variant'] ? ' · '.$i['variant'] : '' }}</td><td></td></tr>@endforeach</tbody>
    </table>
    @include('print.parts.continued')
    <div style="flex:1"></div>
    <div class="row between center"><b>{{ $o->pcs() }} unit(s) · {{ $pg }}/{{ $pages }}</b><b style="font-size:1.3em">{{ $o->isCod() ? 'COD '.$k->money($o->due) : $o->paidWord('PAID') }}</b></div>
    {{ $k->bc($o->number) }}
</div>
