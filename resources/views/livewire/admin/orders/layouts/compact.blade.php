{{-- Layout "Compact list": one short line per order, icons instead of words, details on hover. For busy shops. --}}
<div class="card ol-d" style="overflow:hidden">
    <div class="ol-d-h">
        <span>@if ($canUpdate && $rows)@include('livewire.admin.orders.row.check-all')@endif</span>
        <span>Customer</span><span>Items</span><span>Area</span><span class="r">Total</span><span>Payment</span><span>Success</span><span>Reports</span><span class="r">Status · Action</span>
    </div>
    @forelse ($rows as $r)
        <div class="ol-d-r" wire:key="order-{{ $r['id'] }}">
            <span class="c-cb">@include('livewire.admin.orders.row.check')</span>
            <span class="ol-who">
                @include('livewire.admin.orders.row.source', ['src' => $r['source'], 'srcSize' => 24, 'srcLabel' => false])
                <span class="ol-c">
                    <a href="{{ $r['url'] }}" wire:navigate class="ol-nm" title="Open order #{{ $r['number'] }}">{{ $r['name'] }}</a>
                    <span class="sub xs ol-clamp" title="{{ $r['placed'] }}">{{ $r['phone'] }} · {{ $r['ago'] }} · #{{ $r['number'] }}</span>
                </span>
                @if ($r['canContact'])<x-admin.contact-buttons :phone="$r['order']->shipping_phone" :name="$r['name']" :order="$r['number']" :order-id="$r['order']->id" size="xs" style="margin-left:auto" />@endif
            </span>
            <span class="c-stk">@include('livewire.admin.orders.row.stack', ['stkSize' => 32, 'stkMax' => 3])</span>
            <span class="c-area ol-c">
                <span class="sm ol-clamp" title="{{ $r['address'] }}">{{ $r['area'] ?: $r['address'] }}</span>
                @if (! $r['zoneOk'])<span class="ol-zone warn xs" title="{{ $r['zoneWarn'] }}"><x-admin.lucide name="alert" class="i i-xs" />Check area</span>@elseif ($r['zone'])<span class="xs muted">{{ $r['zone'] }} {{ $r['charge'] }}</span>@endif
            </span>
            <span class="r ol-c"><b>{{ $r['total'] }}</b><span class="xs muted">+{{ $r['charge'] }}</span>@if ($r['order']->staff_discount > 0)<span class="ol-tag xs" title="Staff discount {{ \App\Domain\Support\Money::format($r['order']->staff_discount) }}">Staff discount</span>@endif</span>
            <span class="c-pay"><span class="chip {{ $r['pay'][0] }}" title="{{ $r['payText'] }} · {{ $r['collect'] }}">{{ $r['pay'][1] }}</span></span>
            <span class="c-tr ol-line">@include('livewire.admin.orders.row.trust', ['ringSize' => 34, 'trustMode' => 'ring'])<span class="xs muted ol-m-only">{{ $r['trust']['c'] && $r['trust']['c']['total'] ? $r['trust']['c']['total'].' orders · '.($r['trust']['c']['total'] - $r['trust']['c']['delivered']).' cancelled' : ($r['trust']['orders'] ? $r['trust']['orders'].' orders · '.$r['trust']['cancelled'].' cancelled' : 'First order') }}</span></span>
            <span class="c-rep">@include('livewire.admin.orders.row.reports')</span>
            <span class="c-act">
                <span class="{{ $r['status']['class'] }}" title="{{ $r['status']['hint'] }} {{ $r['status']['line'] }}">{{ $r['status']['label'] }}</span>
                <span class="ol-acts-i">@include('livewire.admin.orders.row.actions', ['actMode' => 'icons'])</span>
            </span>
        </div>
    @empty
        @include('livewire.admin.orders.row.empty')
    @endforelse
</div>
