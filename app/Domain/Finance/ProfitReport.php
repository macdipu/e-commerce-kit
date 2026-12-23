<?php

namespace App\Domain\Finance;

use App\Domain\Finance\Models\Expense;
use App\Domain\Handover\Handover;
use App\Domain\Orders\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What the shop earned in a month: sales − VAT inside them (Vat) − goods − couriers − goods lost − expenses.
 *
 * An order counts in the month it ended:
 *  - delivered: its total, less money given back; goods at the cost saved when they were sold, less those brought back;
 *  - partly delivered: only the money received, with the cost of the goods kept (of all goods until staff record which came back);
 *  - returned, or cancelled after it was sent: money the shop kept (an advance), the courier's charge, and the
 *    goods when they came back damaged.
 * Goods of a sent order that came back item by item (App\Domain\Returns) cost nothing when good and are lost when damaged.
 * The courier's charge is the one in a confirmed payout, else the one given when the parcel was booked.
 * What is not known (no cost price, no courier charge) is counted as 0 and reported, so the page can say so.
 */
class ProfitReport
{
    private const ENDED = "case orders.status when 'delivered' then orders.delivered_at when 'cancelled' then orders.cancelled_at
        else (select max(h.created_at) from order_status_histories h where h.order_id = orders.id and h.to_status = orders.status) end";

    /**
     * One row per month, oldest first.
     *
     * @return array<string, array{sales: int, vat: int, goods: int, courier: int, lost: int, expenses: int, profit: int, orders: int}> "2027-01" => figures
     */
    public function months(CarbonImmutable $last, int $count): array
    {
        $from = $last->startOfMonth()->subMonths($count - 1);
        $to = $last->endOfMonth();
        /** @var array<string, array{sales: int, vat: int, goods: int, courier: int, lost: int, expenses: int, orders: int}> $months */
        $months = [];
        for ($m = $from; $m <= $to; $m = $m->addMonth()) {
            $months[$m->format('Y-m')] = ['sales' => 0, 'vat' => 0, 'goods' => 0, 'courier' => 0, 'lost' => 0, 'expenses' => 0, 'orders' => 0];
        }
        foreach ($this->orderQuery($from, $to)->cursor() as $row) {
            $order = self::order($row);
            $key = substr($order['ended'], 0, 7);
            foreach (['sales', 'vat', 'goods', 'courier', 'lost'] as $part) {
                $months[$key][$part] += $order[$part];
            }
            $months[$key]['orders']++;
        }
        foreach ($this->stockLost($from, $to) as $key => $amount) {
            $months[$key]['lost'] += $amount;
        }
        $spent = Expense::query()->toBase()->whereBetween('spent_on', [$from->toDateString(), $to->toDateString()])
            ->selectRaw("date_format(spent_on, '%Y-%m') as m, sum(amount) as t")->groupBy('m')->pluck('t', 'm');
        foreach ($spent as $key => $amount) {
            $months[$key]['expenses'] += (int) $amount;
        }

        $out = [];
        foreach ($months as $key => $m) {
            ['sales' => $sales, 'vat' => $vat, 'goods' => $goods, 'courier' => $courier, 'lost' => $lost, 'expenses' => $expenses, 'orders' => $orders] = $m;
            $out[(string) $key] = compact('sales', 'vat', 'goods', 'courier', 'lost', 'expenses', 'orders') + ['profit' => $sales - $vat - $goods - $courier - $lost - $expenses];
        }

        return $out;
    }

    /**
     * Every order that ended in the month.
     *
     * @return Collection<int, array{id: int, branch: int|null, number: string, status: string, ended: string, sales: int, vat: int, goods: int, courier: int, lost: int, profit: int, partly: bool, no_cost: bool, no_courier: bool}>
     */
    public function orders(CarbonImmutable $month): Collection
    {
        return $this->orderQuery($month->startOfMonth(), $month->endOfMonth())->get()->map(fn (object $row) => self::order($row));
    }

    /**
     * Delivered goods of the month: what each product sold for (after order discounts, without delivery) and cost.
     * Partly delivered orders are left out until staff record which items came back. After an exchange the sale stays
     * with the product sold first; only its cost goes, because the other goods are an order of their own.
     *
     * @return Collection<int, object{product_id: int|null, name: string, units: int, sales: int, vat: int, goods: int|null, profit: int|null}&\stdClass>
     */
    public function products(CarbonImmutable $month): Collection
    {
        // units: no longer sold; home: back with the shop, so it cost nothing.
        $back = DB::query()->fromSub(DB::table('counter_return_items')->selectRaw('order_item_id, quantity as units, quantity as home')
            ->unionAll(DB::table('order_return_items as ri')->join('order_returns as r', 'r.id', '=', 'ri.order_return_id')
                ->selectRaw('ri.order_item_id, if(r.is_exchange, 0, ri.quantity) as units, ri.quantity as home')), 'x')
            ->selectRaw('order_item_id, sum(units) as units, sum(home) as home')->groupBy('order_item_id');

        $sold = 'if(orders.subtotal = 0 or i.quantity = 0, 0, i.line_total * ((i.quantity - coalesce(b.units, 0)) / i.quantity)
                    * ((cast(orders.total as signed) - cast(orders.delivery_charge as signed) - cast(orders.gift_charge as signed)) / orders.subtotal))';

        return DB::table('order_items as i')->join('orders', 'orders.id', '=', 'i.order_id')->leftJoinSub($back, 'b', 'b.order_item_id', '=', 'i.id')
            ->where(fn ($q) => $q->where('orders.status', 'delivered')
                ->orWhere(fn ($q) => $q->where('orders.status', 'partial_delivered')->whereRaw('exists (select 1 from order_returns r where r.order_id = orders.id)')))
            ->whereRaw('('.self::ENDED.') between ? and ?', [$month->startOfMonth()->toDateTimeString(), $month->endOfMonth()->toDateTimeString()])
            ->groupBy('i.product_id', DB::raw('if(i.product_id is null, i.name, null)'))
            ->selectRaw("i.product_id, max(i.name) as name, sum(i.quantity - coalesce(b.units, 0)) as units,
                sum($sold) as sales, sum($sold * coalesce(i.vat_rate, 0) / (10000 + coalesce(i.vat_rate, 0))) as vat,
                sum((i.quantity - coalesce(b.home, 0)) * i.cost_price) as goods,
                sum(i.cost_price is null and i.quantity > coalesce(b.home, 0)) as no_cost")
            ->havingRaw('units > 0')->get()
            ->map(function (object $r) {
                $goods = $r->no_cost > 0 ? null : (int) $r->goods;
                $sales = (int) round((float) $r->sales);
                $vat = (int) round((float) $r->vat);

                return (object) ['product_id' => $r->product_id === null ? null : (int) $r->product_id, 'name' => (string) $r->name, 'units' => (int) $r->units, 'sales' => $sales, 'vat' => $vat, 'goods' => $goods, 'profit' => $goods === null ? null : $sales - $vat - $goods];
            });
    }

    /** @return Collection<string, int> what was spent in the month, by kind, most first */
    public function expenses(CarbonImmutable $month): Collection
    {
        return Expense::query()->toBase()->whereBetween('spent_on', [$month->startOfMonth()->toDateString(), $month->endOfMonth()->toDateString()])
            ->selectRaw('kind, sum(amount) as t')->groupBy('kind')->orderByDesc('t')->pluck('t', 'kind')->map(fn ($t) => (int) $t);
    }

    private function orderQuery(CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        $items = fn (string $what) => "(select $what from order_items i where i.order_id = orders.id)";

        return DB::table('orders')
            ->where(fn ($q) => $q->whereIn('orders.status', ['delivered', 'partial_delivered', 'returned'])
                ->orWhere(fn ($q) => $q->where('orders.status', 'cancelled')->whereNotNull('orders.shipped_at')))
            ->whereRaw('('.self::ENDED.') between ? and ?', [$from->toDateTimeString(), $to->toDateTimeString()])
            ->select(['orders.id', 'orders.order_number', 'orders.status', 'orders.total', 'orders.paid_amount', 'orders.payment_method', 'orders.owed_off', 'orders.return_condition', 'orders.source', 'orders.handover', 'orders.rider_id', 'orders.branch_id', 'orders.shipped_at', 'orders.subtotal', 'orders.delivery_charge', 'orders.gift_charge', 'orders.charges_vat_rate'])
            ->selectRaw($items('coalesce(sum(i.line_total * coalesce(i.vat_rate, 0) / (10000 + coalesce(i.vat_rate, 0))), 0)').' as goods_vat')
            ->selectRaw('('.self::ENDED.') as ended')
            ->selectRaw($items('coalesce(sum(i.quantity * i.cost_price), 0)').' as goods')
            ->selectRaw($items('coalesce(sum(i.cost_price is null), 0)').' as no_cost')
            ->selectRaw('(select coalesce(sum(r.quantity * i.cost_price), 0) from counter_return_items r join order_items i on i.id = r.order_item_id where i.order_id = orders.id)
                + (select coalesce(sum(r.quantity * i.cost_price), 0) from order_return_items r join order_items i on i.id = r.order_item_id where i.order_id = orders.id) as goods_back')
            ->selectRaw('(select coalesce(sum(r.damaged * i.cost_price), 0) from order_return_items r join order_items i on i.id = r.order_item_id where i.order_id = orders.id) as goods_damaged')
            ->selectRaw('(select count(*) from order_returns r where r.order_id = orders.id) as returns')
            // Given back by hand without a payment record to take it from.
            ->selectRaw('(select coalesce(sum(r.amount), 0) from order_returns r where r.order_id = orders.id and r.refund_id is null) as by_hand')
            ->selectRaw("(select coalesce(sum(p.amount), 0) from payments p where p.order_id = orders.id and p.status in ('paid', 'refunded')) as paid_in")
            ->selectRaw("(select coalesce(sum(f.amount), 0) from refunds f join payments p on p.id = f.payment_id where p.order_id = orders.id and f.status in ('refunded', 'manual')) as paid_back")
            ->selectRaw("(select coalesce(sum(coalesce((select sum(l.fee) from courier_payout_lines l where l.shipment_id = s.id and l.posted = 1), if(s.status = 'cancelled', 0, s.courier_fee))), 0)
                from shipments s where s.order_id = orders.id) as courier")
            // A sent order needs a parcel whose charge is known.
            ->selectRaw("(select count(*) from shipments s where s.order_id = orders.id and s.status <> 'cancelled' and (s.courier_fee is not null
                or exists (select 1 from courier_payout_lines l where l.shipment_id = s.id and l.posted = 1))) as charged_parcels")
            ->orderBy('orders.id');
    }

    /** @return array{id: int, branch: int|null, number: string, status: string, ended: string, sales: int, vat: int, goods: int, courier: int, lost: int, profit: int, partly: bool, no_cost: bool, no_courier: bool} */
    private static function order(object $r): array
    {
        $delivered = $r->status === 'delivered';
        $sold = $delivered || $r->status === 'partial_delivered';
        $damaged = $r->status === 'returned' && $r->return_condition === 'damaged';
        // Paying back what was paid too much is not a loss of sales.
        $givenBack = max(0, (int) $r->paid_back - max(0, (int) $r->paid_in - (int) $r->total));
        $sales = max(0, ($delivered ? (int) $r->total - $givenBack : (int) $r->paid_amount) - (int) $r->by_hand);
        if ($r->payment_method === Order::ACCOUNT && ($delivered || ($sold && $r->returns > 0))) {
            $sales = max(0, (int) $r->total - (int) $r->owed_off); // sold, also while the customer still owes it
        }
        $vat = (int) round($sales * self::perTaka($r, (float) $r->goods_vat, Vat::inside($r->delivery_charge + $r->gift_charge, (int) $r->charges_vat_rate)));
        $goods = $sold ? (int) $r->goods - (int) $r->goods_back : 0;
        $lost = (int) $r->goods_damaged + ($damaged ? (int) $r->goods - (int) $r->goods_back : 0);

        return [
            'id' => (int) $r->id, 'branch' => $r->branch_id !== null ? (int) $r->branch_id : null, 'number' => (string) $r->order_number, 'status' => (string) $r->status, 'ended' => (string) $r->ended,
            'sales' => $sales, 'vat' => $vat, 'goods' => $goods, 'courier' => (int) $r->courier, 'lost' => $lost,
            'profit' => $sales - $vat - $goods - (int) $r->courier - $lost,
            'partly' => $r->status === 'partial_delivered' && (int) $r->returns === 0,
            'no_cost' => ($sold || $damaged) && $r->no_cost > 0,
            'no_courier' => $r->source !== Order::COUNTER && $r->handover === Handover::DELIVERY && $r->rider_id === null && $r->shipped_at !== null && (int) $r->charged_parcels === 0,
        ];
    }

    /** What part of the order's money a part of its goods and of its charges is. Money given back lowers both alike. */
    private static function perTaka(object $r, float $goods, float $charges): float
    {
        $charged = (int) $r->delivery_charge + (int) $r->gift_charge;

        return $r->total > 0 ? (($r->subtotal > 0 ? $goods * max(0, (int) $r->total - $charged) / (int) $r->subtotal : 0) + $charges) / (int) $r->total : 0.0;
    }

    /**
     * The month's sales and the VAT inside them, by rate, highest first. Empty when no order has a rate.
     *
     * @return Collection<int, object{rate: int, sales: int, vat: int}&\stdClass>
     */
    public function vat(CarbonImmutable $month): Collection
    {
        $orders = $this->orders($month)->pluck('sales', 'id');
        $rows = $this->orderQuery($month->startOfMonth(), $month->endOfMonth())->get();
        $lines = collect();
        foreach ($orders->keys()->chunk(1000) as $ids) {
            $lines = $lines->concat(DB::table('order_items')->whereIn('order_id', $ids)->whereNotNull('vat_rate')
                ->groupBy('order_id', 'vat_rate')->selectRaw('order_id, vat_rate, sum(line_total) as t')->get());
        }
        $lines = $lines->groupBy('order_id');
        $sums = [];
        foreach ($rows as $r) {
            foreach ($lines[$r->id] ?? [] as $line) {
                $sums[(int) $line->vat_rate] = ($sums[(int) $line->vat_rate] ?? 0) + $orders[$r->id] * self::perTaka($r, (float) $line->t, 0);
            }
            if ($r->charges_vat_rate !== null && $r->delivery_charge + $r->gift_charge > 0) {
                $sums[(int) $r->charges_vat_rate] = ($sums[(int) $r->charges_vat_rate] ?? 0) + $orders[$r->id] * self::perTaka($r, 0, $r->delivery_charge + $r->gift_charge);
            }
        }
        krsort($sums);

        return collect($sums)->map(fn (float|int $sales, int $rate) => (object) ['rate' => $rate, 'sales' => (int) round($sales), 'vat' => (int) round(Vat::inside($sales, $rate))])->values();
    }

    /**
     * Goods missing (or found) in stock counts at the cost of that moment, and goods written off by hand as damaged
     * at today's cost.
     *
     * @return array<string, int> "2027-01" => poisha
     */
    private function stockLost(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $counts = DB::table('stock_count_items as i')->join('stock_counts as c', 'c.id', '=', 'i.stock_count_id')
            ->where('c.status', 'applied')->whereBetween('c.closed_at', [$from, $to])->whereNotNull('i.applied_change')
            ->selectRaw("date_format(c.closed_at, '%Y-%m') as m, -sum(i.applied_change * cast(i.unit_cost as signed)) as t")->groupBy('m')->pluck('t', 'm');
        $damaged = DB::table('inventory_movements as v')->join('products as p', 'p.id', '=', 'v.product_id')->leftJoin('product_variants as pv', 'pv.id', '=', 'v.product_variant_id')
            ->where('v.reason', 'damaged')->whereNull('v.reference_type')->whereBetween('v.created_at', [$from, $to])
            ->selectRaw("date_format(v.created_at, '%Y-%m') as m, -sum(v.`change` * cast(coalesce(pv.cost_price, p.cost_price) as signed)) as t")->groupBy('m')->pluck('t', 'm');
        $out = [];
        foreach ([$counts, $damaged] as $set) {
            foreach ($set as $month => $amount) {
                $out[$month] = ($out[$month] ?? 0) + (int) $amount;
            }
        }

        return $out;
    }
}
