<?php

namespace App\Domain\Orders;

use App\Domain\Catalog\Models\Product;
use App\Domain\Orders\Models\Order;
use Illuminate\Support\Facades\DB;

/**
 * Keeps products.sold_count ("Best selling"): units sold, without orders that were
 * cancelled, returned, duplicate or fake. Must be called inside a DB transaction.
 */
class SalesCounter
{
    public function add(Order $order): void
    {
        foreach ($this->units($order) as $productId => $units) {
            Product::withTrashed()->whereKey($productId)->increment('sold_count', $units);
        }
    }

    public function remove(Order $order): void
    {
        foreach ($this->units($order) as $productId => $units) {
            // Never below zero: orders from before 2026-12-22 were counted once per line, not per unit.
            Product::withTrashed()->whereKey($productId)
                ->update(['sold_count' => DB::raw("CASE WHEN sold_count > {$units} THEN sold_count - {$units} ELSE 0 END")]);
        }
    }

    /**
     * Part of an order came back (at the counter, or from a sent order).
     *
     * @param  array<int, int>  $units  order item id => units
     */
    public function removeItems(Order $order, array $units): void
    {
        $byProduct = [];
        foreach ($order->items()->whereNotNull('product_id')->whereKey(array_keys($units))->get(['id', 'product_id']) as $item) {
            $byProduct[(int) $item->product_id] = ($byProduct[(int) $item->product_id] ?? 0) + (int) $units[$item->id];
        }
        ksort($byProduct);
        foreach ($byProduct as $productId => $n) {
            Product::withTrashed()->whereKey($productId)
                ->update(['sold_count' => DB::raw("CASE WHEN sold_count > {$n} THEN sold_count - {$n} ELSE 0 END")]);
        }
    }

    /** @return array<int, int> product id => units, in id order so rows are always locked in the same order */
    private function units(Order $order): array
    {
        $units = [];
        $back = $order->wasRecentlyCreated ? [] : ReturnedUnits::back($order); // taken off when they came back
        foreach ($order->items()->whereNotNull('product_id')->get(['id', 'product_id', 'quantity']) as $item) {
            $units[(int) $item->product_id] = ($units[(int) $item->product_id] ?? 0) + max(0, $item->quantity - ($back[$item->id] ?? 0));
        }
        ksort($units);

        return $units;
    }
}
