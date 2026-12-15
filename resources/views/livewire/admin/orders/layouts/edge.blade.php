{{-- Layout "Risk colour edge": a thin coloured edge per order (green safe, orange check, red risky); otherwise a calm row. --}}
<div class="ol-list">
    @include('livewire.admin.orders.row.select-bar')
    @forelse ($rows as $r)
        <article class="ol-card ol-e edge-{{ $r['edge'] }}" wire:key="order-{{ $r['id'] }}" title="{{ ['good' => 'Looks safe', 'warn' => 'Check before confirming', 'bad' => 'Risky: call first'][$r['edge']] }}">
            @include('livewire.admin.orders.row.check')
            <span class="ol-c">
                <span class="ol-line"><b class="v">{{ $r['name'] }}</b>@include('livewire.admin.orders.row.source', ['src' => $r['source'], 'srcSize' => 18, 'srcLabel' => false])</span>
                <span class="sub sm">@include('livewire.admin.orders.row.contact', ['contactSize' => 'xs'])</span>
                <span class="sub xs"><a href="{{ $r['url'] }}" wire:navigate class="ol-oid link">#{{ $r['number'] }}</a> · <span title="{{ $r['placed'] }}">{{ $r['time'] }}, {{ $r['ago'] }}</span></span>
                @include('livewire.admin.orders.row.meta')
            </span>
            <span>@include('livewire.admin.orders.row.stack', ['stkSize' => 42, 'stkMax' => 3])</span>
            <span class="ol-c c4">@include('livewire.admin.orders.row.place', ['addrClamp' => true, 'zoneShort' => false])</span>
            <span class="ol-c c5">
                <span><b class="v">{{ $r['total'] }}</b> <span class="sub xs">({{ $r['charge'] }} delivery)</span></span>
                <span class="sub sm">{{ $r['payText'] }} · {{ $r['collect'] }}</span>
                @include('livewire.admin.orders.row.trust', ['ringSize' => 30, 'trustMode' => 'pair'])
            </span>
            <span class="ol-ends">
                <span class="{{ $r['status']['class'] }}" title="{{ $r['status']['hint'] }} {{ $r['status']['line'] }}">{{ $r['status']['label'] }}</span>
                <span class="ol-acts">@include('livewire.admin.orders.row.actions', ['actMode' => 'buttons'])</span>
            </span>
        </article>
    @empty
        <div class="card">@include('livewire.admin.orders.row.empty')</div>
    @endforelse
</div>
