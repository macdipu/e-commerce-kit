{{-- Fraud reports other shops filed on this phone (from the saved courier record). Needs $r. --}}
@if ($r['trust']['show'] && $r['trust']['c'])
    @php $n = $r['trust']['c']['reports']; @endphp
    <span @class(['ol-rep', 'bad' => $n > 0, 'muted' => $n === 0]) title="{{ $n ? $n.' fraud '.($n === 1 ? 'report' : 'reports').' by other shops' : 'No fraud reports' }}"><x-admin.lucide name="flag" class="i i-xs" />{{ $n }}<span class="sr-only"> fraud reports</span></span>
@endif
