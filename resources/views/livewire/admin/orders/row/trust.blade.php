{{-- Delivery success: ring (couriers' saved record), orders vs cancelled, Pathao's view, fraud reports.
     Needs $r; optional $ringSize (px) and $trustMode: 'stack' (three short lines, the table) or 'pair' (two lines) or 'ring' (ring only).
     Without a saved record it offers "Check record" (asks the couriers right here). Staff without the courier permission see only the shop's own history. --}}
@php
    $ringSize ??= 38;
    $trustMode ??= 'pair';
    $t = $r['trust'];
    $c = $t['c'];
    $hasCounts = $c && $c['total'] > 0;
    $orders = $hasCounts ? $c['total'] : $t['orders'];
    $cancelled = $hasCounts ? $c['total'] - $c['delivered'] : $t['cancelled'];
    $countsTitle = $hasCounts ? $c['delivered'].' of '.$c['total'].' parcels received at couriers' : 'Orders at this shop';
    // The ring's tooltip carries the rest of the saved record: each courier's own count and the name a courier knows.
    $ringTitle = $c ? implode(' · ', array_filter([
        $hasCounts ? $countsTitle : 'Couriers did not share counts',
        ($c['pathaoCount'] ?? null) ? 'Pathao '.$c['pathaoCount'] : null,
        $c['steadfast'] ? 'Steadfast '.$c['steadfast'] : null,
        $c['name'] ? 'Name at Carrybee: '.$c['name'] : null,
    ])) : null;
    $ordersText = $orders > 0 ? $orders.' '.($orders === 1 ? 'order' : 'orders') : 'First order';
    // Pathao's line: its parcel count when this shop's Pathao account gets counts, and its rating.
    $pathaoText = $c ? implode(' · ', array_filter([$c['pathaoCount'] ?? null, $c['pathao']])) : '';
    $pathaoCls = $pathaoText !== '' ? match ($c['pathaoLevel']) { 'good' => '', 'bad' => 'high', default => $c['pathao'] ? 'med' : 'none' } : null;
    $pathaoTitle = ($c['pathaoCount'] ?? null) ? 'Pathao: received / total parcels, and its rating' : 'What Pathao says about this customer (count not available on this Pathao account)';
    $reports = $c['reports'] ?? 0;
    $chk = ($r['checkAction'] ?? 'checkCourier').'('.$r['id'].')'; // checkout rows (Incomplete tab) ask by checkout id
@endphp
<span class="ol-trust">
    @if ($t['show'] && $c)
        <x-admin.success-ring :percent="$c['percent']" :size="$ringSize" :title="$ringTitle" />
    @elseif ($t['show'])
        <button type="button" wire:click="{{ $chk }}" wire:loading.attr="disabled" wire:target="{{ $chk }}" class="ol-check" style="width:{{ $ringSize }}px;height:{{ $ringSize }}px" title="Check record: ask the couriers about this phone" aria-label="Check record for {{ $r['name'] }}">
            <x-admin.lucide name="shield-check" class="i i-sm" wire:loading.remove wire:target="{{ $chk }}" />
            <span wire:loading wire:target="{{ $chk }}" class="xs">…</span>
        </button>
    @endif
    @if ($trustMode !== 'ring')
        <span class="ol-trust-t">
            @if ($trustMode === 'stack')
                <span class="xs" title="{{ $countsTitle }}">{{ $ordersText }}</span>
                <span class="xs ol-line"><span class="{{ $cancelled ? 'bad' : 'muted' }}">{{ $cancelled }} cancelled</span>@include('livewire.admin.orders.row.reports')</span>
                @if ($pathaoCls !== null)<span class="xs muted" title="{{ $pathaoTitle }}">Pathao: {{ $pathaoText }}</span>@elseif ($t['show'] && ! $c)<span class="xs muted">Record not checked</span>@endif
            @else
                <span class="xs" title="{{ $countsTitle }}">{{ $ordersText }} · <span class="{{ $cancelled ? 'bad' : '' }}">{{ $cancelled }} cancelled</span></span>
                <span class="xs ol-line">
                    @if ($pathaoCls !== null)<span class="risk {{ $pathaoCls }}" title="{{ $pathaoTitle }}">Pathao: {{ $pathaoText }}</span>@elseif ($t['show'] && ! $c)<span class="muted">Record not checked</span>@endif
                    @include('livewire.admin.orders.row.reports')
                </span>
            @endif
            @if ($r['risk'] && $r['risk'][0] !== '')<span class="risk {{ $r['risk'][0] }} xs" title="Risk score {{ $r['order']->risk_score }} / 100">{{ $r['risk'][1] }}</span>@endif
        </span>
    @endif
</span>
@if ($t['show'] && ! $c && ($courierErrors[$r['id']] ?? null))<span class="xs" style="color:var(--warn-ink)" role="status">{{ $courierErrors[$r['id']] }}</span>@endif
