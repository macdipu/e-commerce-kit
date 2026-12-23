{{-- Sticker 7 · 50 × 75 mm courier label: customer beside the order barcode, full-width courier barcode below. --}}
<div class="col" style="padding:2mm;gap:1.2mm;flex:1;font-size:8px">
    <div class="row between center" style="border-bottom:1px solid #000;padding-bottom:.8mm"><b class="clip" style="font-size:9.5px">{{ $shop['name'] }}</b><b>{{ $o->courier ?? '' }}</b></div>
    <div class="row" style="gap:1.5mm">
        <div class="col grow" style="gap:.2mm;min-width:0"><b style="font-size:9.5px" class="clamp2">{{ $o->name }}</b><b style="font-size:10px">{{ $o->phone }}</b></div>
        <div style="width:24mm;flex:none">{{ $k->bc($o->number, 'bc') }}<div class="c mono" style="font-size:6.5px">{{ $o->number }}</div></div>
    </div>
    <span class="clamp3">{{ $o->fullAddress() }}</span>
    <div class="clamp2"><b>Items:</b> {{ $o->itemsLine() }}</div>
    <div class="row between center inv" style="padding:.8mm 1.5mm"><b>{{ $o->isCod() ? 'COD' : $o->paidWord('PAID') }}</b><b style="font-size:11px">{{ $k->money($o->due) }}</b></div>
    <div style="flex:1"></div>
    <div><div class="tiny b">Consignment {{ $o->consignment ?? 'not booked yet' }}</div>{{ $k->bc($o->parcelId()) }}</div>
</div>
