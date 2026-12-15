{{-- Layout "Action rail": the decisions are big buttons stacked on the right edge of every order. --}}
<div class="ol-list">
    @include('livewire.admin.orders.row.select-bar')
    @forelse ($rows as $r)
        <article class="ol-card ol-rl" wire:key="order-{{ $r['id'] }}">
            <div class="ol-rl-body">
                <div class="ol-rl-top">
                    @include('livewire.admin.orders.row.check')
                    @include('livewire.admin.orders.row.source', ['src' => $r['source'], 'srcSize' => 18, 'srcLabel' => 'kind'])
                    <span title="{{ $r['placed'] }}">{{ $r['time'] }} · {{ $r['ago'] }}</span>
                    @include('livewire.admin.orders.row.meta')
                    <span class="ol-sp">
                        <span class="{{ $r['status']['class'] }}" title="{{ $r['status']['hint'] }}">{{ $r['status']['label'] }}</span>
                        <a href="{{ $r['url'] }}" wire:navigate class="ol-oid link">#{{ $r['number'] }}</a>
                        @include('livewire.admin.orders.row.open')
                    </span>
                </div>
                <span class="ol-c">
                    <b class="v">{{ $r['name'] }}</b>
                    <span class="sub sm">@include('livewire.admin.orders.row.contact', ['contactSize' => 'xs'])</span>
                    @include('livewire.admin.orders.row.place', ['addrClamp' => true, 'zoneShort' => false])
                </span>
                <span class="ol-c">
                    <span>@include('livewire.admin.orders.row.stack', ['stkSize' => 42, 'stkMax' => 4])</span>
                    <span class="sub sm">{{ $r['total'] }} total · {{ $r['charge'] }} delivery</span>
                    <span class="sub sm">{{ $r['payText'] }} · {{ $r['collect'] }}</span>
                </span>
                <span class="ol-c ol-rl-3">
                    @include('livewire.admin.orders.row.trust', ['ringSize' => 40, 'trustMode' => 'pair'])
                    <span class="sub xs">{{ $r['status']['line'] }}</span>
                </span>
            </div>
            <div class="ol-rl-rail">@include('livewire.admin.orders.row.actions', ['actMode' => 'rail'])</div>
        </article>
    @empty
        <div class="card">@include('livewire.admin.orders.row.empty')</div>
    @endforelse
</div>
