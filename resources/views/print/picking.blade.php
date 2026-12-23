{{-- Picking list (A4): every product across the chosen orders, added up, so one person can pick the whole batch. --}}
@php
    $pkRows = [];
    foreach ($pkOrders as $pkO) {
        foreach ($pkO->items as $pkI) {
            $pkKey = ($pkI['sku'] ?? '').'|'.$pkI['name'].'|'.($pkI['variant'] ?? '');
            $pkRows[$pkKey] ??= ['sku' => $pkI['sku'], 'name' => $pkI['name'], 'variant' => $pkI['variant'], 'qty' => 0, 'orders' => []];
            $pkRows[$pkKey]['qty'] += $pkI['qty'];
            $pkRows[$pkKey]['orders'][$pkO->number] = true;
        }
    }
    uasort($pkRows, fn ($a, $b) => [$a['sku'] ?? $a['name'], $a['name']] <=> [$b['sku'] ?? $b['name'], $b['name']]);
@endphp
<article class="pd-doc">
    <div style="display:flex;justify-content:space-between;align-items:flex-end;gap:16px"><div><h1>Picking list</h1><p class="meta">{{ $shop['shop'] }} · {{ now()->format('d M Y, h:i A') }} · {{ $pkOrders->count() }} order(s) · {{ array_sum(array_column($pkRows, 'qty')) }} unit(s)</p></div></div>
    <table>
        <thead><tr><th class="c" style="width:6%">✓</th><th style="width:18%">SKU</th><th>Product</th><th class="c" style="width:9%">Qty</th><th style="width:30%">Orders</th></tr></thead>
        <tbody>
        @forelse ($pkRows as $pkR)
            <tr><td class="c"><span class="tick"></span></td><td style="font-family:ui-monospace,Consolas,monospace">{{ $pkR['sku'] ?? '—' }}</td><td><b>{{ $pkR['name'] }}</b>@if ($pkR['variant'])<span style="color:var(--mute)"> · {{ $pkR['variant'] }}</span>@endif</td><td class="c"><b style="font-size:14px">{{ $pkR['qty'] }}</b></td><td style="color:var(--mute);font-size:10.5px">{{ implode(', ', array_keys($pkR['orders'])) }}</td></tr>
        @empty
            <tr><td colspan="5">No products in these orders.</td></tr>
        @endforelse
        </tbody>
        <tfoot><tr><td></td><td></td><td>Total</td><td class="c">{{ array_sum(array_column($pkRows, 'qty')) }}</td><td></td></tr></tfoot>
    </table>
    @if (($pkGifts = $pkOrders->filter(fn ($pkO) => $pkO->isGift)->pluck('number'))->isNotEmpty())<p style="margin-top:6mm"><b>Gift wrap, no invoice inside:</b> {{ $pkGifts->implode(', ') }}</p>@endif
    <div class="sign"><div>Picked by</div><div>Checked by</div></div>
</article>
