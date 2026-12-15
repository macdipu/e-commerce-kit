{{-- Overlapping product photos, each still visible, with its quantity. Needs $r and optional $stkSize (px), $stkMax. --}}
@php
    $stkSize ??= 40;
    $stkMax ??= 4;
    $shown = array_slice($r['items'], 0, $stkMax);
    $rest = count($r['items']) - count($shown);
@endphp
<span class="ol-stk" style="--s:{{ $stkSize }}px" title="{{ $r['itemsTitle'] }}">
    @foreach ($shown as $n => $item)
        <span class="ol-ph" style="z-index:{{ 10 - $n }}">
            @if ($item['img'])<img src="{{ $item['img'] }}" alt="{{ $item['name'] }}" loading="lazy">@else<span class="ol-ini" aria-label="{{ $item['name'] }}">{{ $item['initial'] }}</span>@endif
            <b class="ol-q">×{{ $item['qty'] }}</b>
        </span>
    @endforeach
    @if ($rest > 0)<span class="ol-ph ol-more">+{{ $rest }}</span>@endif
</span>
