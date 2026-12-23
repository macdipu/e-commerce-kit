@php
    use App\Domain\Finance\Models\Expense;
    use App\Domain\Orders\Enums\OrderStatus;
    use App\Domain\Support\Money;
    use App\Livewire\Admin\Finance\Profit;
    $taka = fn (int $n) => ($n < 0 ? '−' : '').Money::format(abs($n));
    $minus = fn (int $n) => $n === 0 ? Money::format(0) : $taka(-$n);
    $bad = fn (int $n) => $n < 0 ? 'color:var(--bad-ink)' : '';
@endphp
<div style="display:flex;flex-direction:column;gap:20px">
    <div data-page-head style="display:flex;flex-wrap:wrap;gap:16px;justify-content:space-between;align-items:flex-end">
        <h1 class="h1">Profit</h1>
        <div style="display:flex;gap:12px;flex-wrap:wrap;align-items:center">
            <label style="display:inline-flex;gap:8px;align-items:center"><span class="sub">Month</span><input id="pr-month" type="month" class="input input-sm" style="width:180px" value="{{ $chosen->format('Y-m') }}" max="{{ now()->format('Y-m') }}" wire:model.live="month"></label>
            <button type="button" class="btn btn-ghost" wire:click="export">Download CSV</button>
            @if ($canExpenses)<a href="{{ route('admin.expenses', ['month' => $chosen->format('Y-m')]) }}" wire:navigate class="btn btn-ghost">Expenses</a>@endif
        </div>
    </div>

    @if ($noCost || $noCourier || $partly)
        <section class="card" role="note" style="padding:14px 20px;display:flex;flex-direction:column;gap:6px">
            <p class="v">These figures are not complete</p>
            @if ($noCost)<p class="help">{{ number_format($noCost) }} {{ $noCost === 1 ? 'order has' : 'orders have' }} goods without a cost price, so profit looks higher than it is. Fill in the cost price of your products: it counts for orders from then on.</p>@endif
            @if ($noCourier)<p class="help">{{ number_format($noCourier) }} sent {{ $noCourier === 1 ? 'order has' : 'orders have' }} no courier charge yet, so profit looks higher than it is. Match the courier's payout in Courier cash to add it.</p>@endif
            @if ($partly)<p class="help">{{ number_format($partly) }} {{ $partly === 1 ? 'order was' : 'orders were' }} partly delivered: counted with the money received so far and the cost of all goods. Record what came back on the order's page to make this right.</p>@endif
        </section>
    @endif

    <div style="display:flex;flex-wrap:wrap;gap:20px;align-items:flex-start">
        <section class="card" style="flex:1 1 340px;min-width:0">
            <div class="card-h"><h2 class="h2">{{ $chosen->format('F Y') }}</h2></div>
            <table class="tbl">
                <tbody>
                    <tr><td>Sales<span class="help" style="display:block">{{ number_format($figures['orders']) }} {{ $figures['orders'] === 1 ? 'order' : 'orders' }} ended this month, delivery charges included</span></td><td class="v" style="text-align:right">{{ $taka($figures['sales']) }}</td></tr>
                    @if ($vat->isNotEmpty())<tr><td>VAT in these sales</td><td class="v" style="text-align:right">{{ $minus($figures['vat']) }}</td></tr>@endif
                    <tr><td>Cost of the goods sold</td><td class="v" style="text-align:right">{{ $minus($figures['goods']) }}</td></tr>
                    <tr><td>Courier charges</td><td class="v" style="text-align:right">{{ $minus($figures['courier']) }}</td></tr>
                    <tr><td>Goods damaged or missing</td><td class="v" style="text-align:right">{{ $minus($figures['lost']) }}</td></tr>
                    @foreach ($expenses as $kind => $amount)
                        <tr wire:key="kind-{{ $kind }}"><td>{{ Expense::KINDS[$kind] ?? $kind }}</td><td class="v" style="text-align:right">{{ $minus($amount) }}</td></tr>
                    @endforeach
                    @if ($expenses->isEmpty())<tr><td>Expenses<span class="help" style="display:block">None added for this month</span></td><td class="v" style="text-align:right">{{ Money::format(0) }}</td></tr>@endif
                    <tr><td class="v">{{ $figures['profit'] < 0 ? 'Loss' : 'Profit' }}{{ $noCost || $noCourier ? ($figures['profit'] < 0 ? ', at least' : ', at most') : '' }}<span class="help" style="display:block">{{ $vat->isNotEmpty() ? 'Before tax on profit' : 'Before VAT and tax' }}</span></td><td class="num" style="text-align:right;{{ $bad($figures['profit']) }}">{{ $taka($figures['profit']) }}</td></tr>
                </tbody>
            </table>
        </section>
        <section class="card" style="flex:2 1 460px;min-width:0">
            <div class="card-h"><h2 class="h2">Last 6 months</h2></div>
            <div class="scroll-x"><table class="tbl" style="min-width:460px">
                <thead><tr><th scope="col">Month</th><th scope="col">Sales</th><th scope="col">Goods, couriers, losses{{ $vat->isNotEmpty() ? ', VAT' : '' }}</th><th scope="col">Expenses</th><th scope="col">Profit</th></tr></thead>
                <tbody>
                    @foreach ($months as $key => $m)
                        <tr wire:key="month-{{ $key }}"><td style="white-space:nowrap">{{ \Carbon\CarbonImmutable::parse($key.'-01')->format('M Y') }}</td><td>{{ $taka($m['sales']) }}</td><td>{{ $taka($m['goods'] + $m['courier'] + $m['lost'] + $m['vat']) }}</td><td>{{ $taka($m['expenses']) }}</td><td class="v" style="{{ $bad($m['profit']) }}">{{ $taka($m['profit']) }}</td></tr>
                    @endforeach
                </tbody>
            </table></div>
        </section>
    </div>

    @if ($vat->isNotEmpty())
        <section class="card"><div class="card-h"><h2 class="h2">VAT in the sales of {{ $chosen->format('F Y') }}</h2></div>
            <div class="scroll-x"><table class="tbl" style="min-width:360px"><thead><tr><th scope="col">Rate</th><th scope="col">Sales, VAT included</th><th scope="col">VAT</th></tr></thead>
                <tbody>@foreach ($vat as $r)<tr wire:key="vat-{{ $r->rate }}"><td class="v">{{ \App\Domain\Finance\Vat::text($r->rate) }}%</td><td>{{ $taka($r->sales) }}</td><td>{{ $taka($r->vat) }}</td></tr>@endforeach</tbody></table></div>
            <p class="help" style="padding:12px 20px">Worked out with the rates you entered, for orders that ended this month. VAT you paid when buying goods is not taken off. Check it with your accountant before you use it for a VAT return, and do not also add VAT payments as an expense.</p>
        </section>
    @endif

    <div class="seg-tabs" role="group" aria-label="Show">
        @foreach (Profit::TABS as $key => $label)<button type="button" wire:click="setTab('{{ $key }}')" aria-pressed="{{ $tab === $key ? 'true' : 'false' }}">{{ $label }}</button>@endforeach
    </div>
    <section class="card" style="overflow:hidden">
        @if ($rows->isEmpty())
            <div class="empty"><p>No {{ $tab === 'orders' ? 'orders ended' : 'goods were delivered' }} in {{ $chosen->format('F Y') }}.</p></div>
        @elseif ($tab === 'orders')
            <div class="scroll-x"><table class="tbl" style="min-width:680px">
                <thead><tr><th scope="col">Order</th><th scope="col">Result</th><th scope="col">Sales</th><th scope="col">Goods</th><th scope="col">Courier</th><th scope="col">Damaged</th><th scope="col">Left over</th></tr></thead>
                <tbody>
                    @foreach ($rows as $o)
                        <tr wire:key="order-{{ $o['id'] }}">
                            <td>@if ($canOrders)<a class="link v" href="{{ route('admin.orders.show', $o['number']) }}" wire:navigate>#{{ $o['number'] }}</a>@else<span class="v">#{{ $o['number'] }}</span>@endif</td>
                            <td>{{ OrderStatus::from($o['status'])->label() }}<span class="help" style="display:block">{{ \Carbon\CarbonImmutable::parse($o['ended'])->format('d M') }}</span></td>
                            <td>{{ $taka($o['sales']) }}</td>
                            <td>{{ $o['no_cost'] ? 'Not known' : $taka($o['goods']) }}</td>
                            <td>{{ $o['no_courier'] ? 'Not known' : $taka($o['courier']) }}</td>
                            <td>{{ $taka($o['lost']) }}</td>
                            <td class="v" style="{{ $bad($o['profit']) }}">{{ $taka($o['profit']) }}@if ($o['no_cost'] || $o['no_courier'])<span class="help" style="display:block">at most</span>@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
        @else
            <div class="scroll-x"><table class="tbl" style="min-width:560px">
                <thead><tr><th scope="col">Product</th><th scope="col">Units</th><th scope="col">Sales</th><th scope="col">Cost</th><th scope="col">Left over</th></tr></thead>
                <tbody>
                    @foreach ($rows as $p)
                        <tr wire:key="product-{{ $p->product_id ?? 'x'.$loop->index }}">
                            <td class="v">{{ $p->name }}</td><td>{{ number_format($p->units) }}</td><td>{{ $taka($p->sales) }}</td>
                            <td>{{ $p->goods === null ? 'Not known' : $taka($p->goods) }}</td>
                            <td class="v" style="{{ $bad((int) $p->profit) }}">{{ $p->profit === null ? '—' : $taka($p->profit) }}@if ($p->profit !== null && $p->sales > 0)<span class="help" style="display:block">{{ round($p->profit / $p->sales * 100) }}% of sales</span>@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
            <p class="help" style="padding:12px 20px">Delivered goods after order discounts, before delivery, courier charges and expenses.</p>
        @endif
        @if ($rows->hasPages())<div style="padding:14px 20px;border-top:1px solid var(--line)"><x-admin.list-pager :paginator="$rows" :noun="$tab" :one="rtrim($tab, 's')" /></div>@endif
    </section>
</div>
