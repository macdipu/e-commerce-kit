{{-- Layout "Table" (the default): one row per order, every column lined up. Phones: each row becomes a small card. --}}
<div class="card" style="overflow:hidden">
    <div class="scroll-x">
        <table class="tbl ol-t">
            <thead>
                <tr>
                    <th class="ol-w-cb">@if ($canUpdate && $rows)@include('livewire.admin.orders.row.check-all')@endif</th>
                    <th>Order</th>
                    <th>Customer</th>
                    <th>Items</th>
                    <th class="r">Amount</th>
                    <th>Payment</th>
                    <th>Success · Reports</th>
                    <th class="r">Status · Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $r)
                    <tr wire:key="order-{{ $r['id'] }}">
                        <td class="c-cb">@include('livewire.admin.orders.row.check')</td>
                        <td class="c-ord">
                            <span class="ol-c">
                                <a href="{{ $r['url'] }}" wire:navigate class="ol-oid link" title="Open order">#{{ $r['number'] }}</a>
                                <span class="sub xs" title="{{ $r['placed'] }}">{{ $r['time'] }}, {{ $r['day'] }}</span>
                                @include('livewire.admin.orders.row.source', ['src' => $r['source'], 'srcSize' => 18, 'srcLabel' => true])
                                @include('livewire.admin.orders.row.meta')
                            </span>
                        </td>
                        <td class="c-cust">
                            <span class="ol-c">
                                <b class="v">{{ $r['name'] }}</b>
                                <span class="sub sm">@include('livewire.admin.orders.row.contact', ['contactSize' => 'xs'])</span>
                                @include('livewire.admin.orders.row.place', ['addrClamp' => true, 'zoneShort' => false])
                            </span>
                        </td>
                        <td class="c-items">@include('livewire.admin.orders.row.stack', ['stkSize' => 34, 'stkMax' => 4])</td>
                        <td class="c-amt r"><span class="ol-c"><span class="v">{{ $r['total'] }}</span><span class="sub xs">Delivery {{ $r['charge'] }}</span></span></td>
                        <td class="c-pay"><span class="ol-c"><span class="chip {{ $r['pay'][0] }}" title="{{ $r['payText'] }}">{{ $r['pay'][1] }}</span><span class="sub xs">{{ $r['collect'] }}</span></span></td>
                        <td class="c-tr">@include('livewire.admin.orders.row.trust', ['ringSize' => 38, 'trustMode' => 'stack'])</td>
                        <td class="c-act r">
                            <span class="ol-c ol-end" style="gap:6px">
                                <span class="{{ $r['status']['class'] }}" title="{{ $r['status']['hint'] }}">{{ $r['status']['label'] }}</span>
                                <span class="sub xs ol-clamp" title="{{ $r['status']['line'] }}">{{ $r['status']['line'] }}</span>
                                <span class="ol-acts-i">@include('livewire.admin.orders.row.actions', ['actMode' => 'icons'])</span>
                            </span>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8">@include('livewire.admin.orders.row.empty')</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
