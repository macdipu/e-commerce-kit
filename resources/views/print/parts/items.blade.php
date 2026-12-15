{{-- Product rows. Params: $itRows (items), $itCols (columns, in order: sl img sku name weight unit qty total;
     add "skuUnder" to show the SKU under the name, "compare" to strike the regular price above the unit price),
     $itCls (extra classes: dark|brand|light|stripe|grid), $itFrom (row number offset), $itLabels (header overrides). --}}
@php
    $itLabels = ($itLabels ?? []) + ['sl' => '#', 'img' => 'Image', 'sku' => 'SKU', 'name' => 'Product', 'weight' => 'Weight', 'unit' => 'Price', 'qty' => 'Qty', 'total' => 'Total'];
    $itShow = array_values(array_intersect($itCols, ['sl', 'img', 'sku', 'name', 'weight', 'unit', 'qty', 'total']));
    $itAlign = ['sl' => 'c', 'img' => '', 'sku' => '', 'name' => '', 'weight' => 'r', 'unit' => 'r', 'qty' => 'c', 'total' => 'r'];
    $itWidth = ['sl' => '7%', 'img' => '13mm', 'sku' => '16%', 'weight' => '11%', 'unit' => '15%', 'qty' => '8%', 'total' => '15%'];
@endphp
<table class="it {{ $itCls ?? '' }}">
    <thead><tr>@foreach ($itShow as $c)<th class="{{ $itAlign[$c] }}" @isset($itWidth[$c]) style="width:{{ $itWidth[$c] }}" @endisset>{{ $itLabels[$c] }}</th>@endforeach</tr></thead>
    <tbody>
    @forelse ($itRows as $n => $i)
        <tr>
            @foreach ($itShow as $c)
                @switch($c)
                    @case('sl')<td class="c">{{ ($itFrom ?? 0) + $n + 1 }}</td>@break
                    @case('img')<td>@if ($i['img'])<img class="thumb" src="{{ $i['img'] }}" alt="">@else<span class="thumb-ph">{{ mb_strtoupper(mb_substr($i['name'], 0, 1)) }}</span>@endif</td>@break
                    @case('sku')<td class="mono">{{ $i['sku'] ?? '—' }}</td>@break
                    @case('name')<td><span class="sb">{{ $i['name'] }}</span>@if ($i['variant'])<span class="v"> · {{ $i['variant'] }}</span>@endif @if (in_array('skuUnder', $itCols, true) && $i['sku'])<div class="v mono">SKU: {{ $i['sku'] }}</div>@endif @if ($i['parts'])<div class="v">{{ $i['parts'] }}</div>@endif</td>@break
                    @case('weight')<td class="r">{{ $k->weight($i['weight'] === null ? null : $i['weight'] * $i['qty']) }}</td>@break
                    @case('unit')<td class="r nw">@if (in_array('compare', $itCols, true) && $i['compare'])<span class="old">{{ $k->amount($i['compare']) }}</span>@endif{{ $k->amount($i['unit']) }}</td>@break
                    @case('qty')<td class="c">{{ $i['qty'] }}</td>@break
                    @case('total')<td class="r nw sb">{{ $k->amount($i['total']) }}</td>@break
                @endswitch
            @endforeach
        </tr>
    @empty
        <tr><td colspan="{{ count($itShow) }}" class="mute">No products.</td></tr>
    @endforelse
    </tbody>
</table>
