{{-- Address (one line, full text on hover) and the delivery area check. Needs $r; optional $addrClamp (bool), $zoneShort (bool: "Check area" only). --}}
@php $addrClamp ??= true; $zoneShort ??= false; @endphp
<span @class(['ol-addr', 'ol-clamp' => $addrClamp]) title="{{ $r['address'] }}@if ($r['area']), {{ $r['area'] }}@endif"><x-admin.lucide name="map-pin" class="i i-xs" /><span>{{ $r['address'] }}@if ($r['area']), {{ $r['area'] }}@endif</span></span>
@if (! $r['zoneOk'])
    <span class="ol-zone warn" title="{{ $r['zoneWarn'] }}"><x-admin.lucide name="alert" class="i i-xs" />{{ $zoneShort ? 'Check area' : $r['zone'].' '.$r['charge'].', check address' }}</span>
@elseif ($r['zone'])
    <span class="ol-zone" title="Delivery area matches the address"><x-admin.lucide name="truck" class="i i-xs" />{{ $r['zone'] }} {{ $r['charge'] }}</span>
@endif
