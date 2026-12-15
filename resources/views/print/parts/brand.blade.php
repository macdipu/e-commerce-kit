{{-- Shop logo, or a letter mark with the shop name when there is no logo. Params: $brSize (mm, optional) --}}
@if ($shop['logo'])
    <img class="logo" src="{{ $shop['logo'] }}" alt="{{ $shop['name'] }}" @isset($brSize) style="max-height:{{ $brSize }}mm" @endisset>
@else
    <span class="mark" @isset($brSize) style="width:{{ $brSize }}mm;height:{{ $brSize }}mm;font-size:{{ $brSize / 2 }}mm" @endisset>{{ mb_strtoupper(mb_substr($shop['name'], 0, 1)) }}</span>
@endif
