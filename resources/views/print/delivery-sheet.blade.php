{{-- Delivery sheet (A4): the parcels handed to the courier, with the cash to collect, for the rider to sign. --}}
<article class="pd-doc">
    <h1>Delivery sheet</h1>
    <p class="meta">{{ $shop['shop'] }} · {{ now()->format('d M Y, h:i A') }} · {{ $dsOrders->count() }} parcel(s)</p>
    <table>
        <thead><tr><th class="c" style="width:5%">#</th><th style="width:17%">Order</th><th>Customer</th><th style="width:19%">Courier</th><th class="r" style="width:13%">Collect</th><th class="c" style="width:7%">✓</th></tr></thead>
        <tbody>
        @foreach ($dsOrders as $dsN => $dsO)
            <tr><td class="c">{{ $dsN + 1 }}</td><td><b>{{ $dsO->number }}</b><div style="color:var(--mute);font-size:10px">{{ $dsO->pcs() }} item(s)</div></td><td><b>{{ $dsO->name }}</b> · {{ $dsO->phone }}<div style="color:var(--mute);font-size:10px">{{ $dsO->area !== '' ? $dsO->area : $dsO->address }}</div></td><td>{{ $dsO->courier ?? 'Not booked' }}<div style="font-family:ui-monospace,Consolas,monospace;font-size:10px">{{ $dsO->consignment }}</div></td><td class="r"><b>{{ $k->money($dsO->due) }}</b></td><td class="c"><span class="tick"></span></td></tr>
        @endforeach
        </tbody>
        <tfoot><tr><td></td><td colspan="3">Total to collect</td><td class="r">{{ $k->money($dsOrders->sum(fn ($x) => $x->due)) }}</td><td></td></tr></tfoot>
    </table>
    <div class="sign"><div>Handed over by</div><div>Received by (courier)</div></div>
</article>
