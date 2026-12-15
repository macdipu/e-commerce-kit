{{-- Shop contact lines. Params: $slSep (true = one line with dots) --}}
@php $slBits = array_filter([$shop['address'], $shop['phone'], $shop['email'], $shop['website']]); @endphp
@if (! empty($slSep))
    <span>{{ implode(' · ', $slBits) }}</span>
@else
    @foreach ($slBits as $slLine)<div>{{ $slLine }}</div>@endforeach
@endif
@if ($shop['bin'])<div>BIN: {{ $shop['bin'] }}</div>@endif
