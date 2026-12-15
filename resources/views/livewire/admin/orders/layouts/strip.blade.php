{{-- Layout "Labelled strip": a small grey label above every value, all columns in one straight strip. --}}
<div class="ol-list">
    @include('livewire.admin.orders.row.select-bar')
    @forelse ($rows as $r)
        <article class="ol-card" wire:key="order-{{ $r['id'] }}">
            <div class="ol-st-h">
                @include('livewire.admin.orders.row.check')
                <a href="{{ $r['url'] }}" wire:navigate class="ol-oid link">#{{ $r['number'] }}</a>
                @include('livewire.admin.orders.row.source', ['src' => $r['source'], 'srcSize' => 18, 'srcLabel' => 'kind'])
                <span class="muted" title="{{ $r['placed'] }}">{{ $r['time'] }} · {{ $r['ago'] }}</span>
                @include('livewire.admin.orders.row.meta')
                <span class="ol-sp">
                    <span class="{{ $r['status']['class'] }}" title="{{ $r['status']['hint'] }}">{{ $r['status']['label'] }}</span>
                    @include('livewire.admin.orders.row.open')
                </span>
            </div>
            <div class="ol-st">
                <div class="ol-cell c-cust"><span class="k">Customer</span><b class="v">{{ $r['name'] }}</b><span class="sub sm">@include('livewire.admin.orders.row.contact', ['contactSize' => 'xs'])</span></div>
                <div class="ol-cell c-items"><span class="k">Items</span>@include('livewire.admin.orders.row.stack', ['stkSize' => 38, 'stkMax' => 4])<span class="sub xs">{{ $r['itemsText'] }}</span></div>
                <div class="ol-cell"><span class="k">Address</span>@include('livewire.admin.orders.row.place', ['addrClamp' => true, 'zoneShort' => false])</div>
                <div class="ol-cell"><span class="k">Total</span><b class="v">{{ $r['total'] }}</b><span class="sub xs">Delivery {{ $r['charge'] }}</span></div>
                <div class="ol-cell"><span class="k">Payment</span><span class="chip {{ $r['pay'][0] }}">{{ $r['pay'][1] }}</span><span class="sub xs">{{ $r['payText'] }} · {{ $r['collect'] }}</span></div>
                <div class="ol-cell c-tr"><span class="k">Delivery success</span>@include('livewire.admin.orders.row.trust', ['ringSize' => 34, 'trustMode' => 'pair'])</div>
                <div class="ol-cell c-act"><span class="k">Action</span><span class="ol-acts">@include('livewire.admin.orders.row.actions', ['actMode' => 'buttons'])</span><span class="sub xs">{{ $r['status']['line'] }}</span></div>
            </div>
        </article>
    @empty
        <div class="card">@include('livewire.admin.orders.row.empty')</div>
    @endforelse
</div>
