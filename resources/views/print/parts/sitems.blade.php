{{-- Compact product rows for stickers. Params: $siRows, $siPrice (show line totals), $siSku (lead with the SKU), $siCls (extra table classes), $siFrom. --}}
<table class="it {{ $siCls ?? '' }}" style="font-size:1em">
    <thead><tr>@if (! empty($siSku))<th style="width:28%">SKU</th>@endif<th>Product</th><th class="c" style="width:12%">Qty</th>@if (! empty($siPrice))<th class="r" style="width:24%">Price</th>@endif</tr></thead>
    <tbody>
    @forelse ($siRows as $siN => $si)
        <tr>@if (! empty($siSku))<td class="mono b">{{ $si['sku'] ?? '—' }}</td>@endif<td><span class="clamp2">{{ $si['name'] }}{{ $si['variant'] ? ' · '.$si['variant'] : '' }}</span></td><td class="c b">{{ $si['qty'] }}</td>@if (! empty($siPrice))<td class="r nw">{{ $k->amount($si['total']) }}</td>@endif</tr>
    @empty
        <tr><td colspan="4">No products.</td></tr>
    @endforelse
    </tbody>
</table>
