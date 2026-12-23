<?php

namespace App\Domain\Orders;

use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderItem;
use Illuminate\Support\Facades\DB;

/**
 * Units of an order that already came back item by item, at the counter (Counter\CounterReturns) or from a sent
 * order (Returns\ReturnedGoods). Their stock and sold units were settled then, so they are never moved twice.
 */
final class ReturnedUnits
{
    /** @return array<int, int> order item id => units that came back */
    public static function back(Order $order): array
    {
        $rows = DB::table('counter_return_items as i')->join('counter_returns as r', 'r.id', '=', 'i.counter_return_id')
            ->where('r.order_id', $order->id)->select(['i.order_item_id', 'i.quantity'])
            ->unionAll(DB::table('order_return_items as i')->join('order_returns as r', 'r.id', '=', 'i.order_return_id')
                ->where('r.order_id', $order->id)->select(['i.order_item_id', 'i.quantity']))
            ->get();
        $back = [];
        foreach ($rows as $row) {
            $back[(int) $row->order_item_id] = ($back[(int) $row->order_item_id] ?? 0) + (int) $row->quantity;
        }

        return $back;
    }

    /** @return array<int, int> order item id => units the customer still has */
    public static function left(Order $order): array
    {
        $back = self::back($order);

        return $order->items->mapWithKeys(fn (OrderItem $i) => [$i->id => max(0, $i->quantity - ($back[$i->id] ?? 0))])->all();
    }
}
