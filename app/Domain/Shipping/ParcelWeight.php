<?php

namespace App\Domain\Shipping;

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderItem;

/** The weight of an order's parcel, from the weights typed on the products. */
class ParcelWeight
{
    /** Used for a product without a weight. */
    public const DEFAULT_GRAMS = 500;

    public static function grams(Order $order): int
    {
        $order->loadMissing(['items.product', 'items.variant']);

        return (int) $order->items->sum(fn (OrderItem $item) => $item->quantity * self::unit($item));
    }

    private static function unit(OrderItem $item): int
    {
        // A bundle without its own weight weighs as much as the products inside it.
        return ($item->variant?->weight_grams ?: $item->product?->weight_grams)
            ?: (self::components($item) ?: self::DEFAULT_GRAMS);
    }

    /** 0 when this is not a bundle, or when any product inside has no weight. */
    private static function components(OrderItem $item): int
    {
        $parts = $item->bundle_components ?? [];
        $weights = Product::withTrashed()->whereKey(array_column($parts, 'product_id'))->pluck('weight_grams', 'id');
        $own = ProductVariant::query()->whereKey(array_filter(array_column($parts, 'variant_id')))->pluck('weight_grams', 'id');
        $total = 0;
        foreach ($parts as $part) {
            $grams = (int) (($own[$part['variant_id'] ?? 0] ?? 0) ?: ($weights[$part['product_id']] ?? 0));
            if ($grams === 0) {
                return 0;
            }
            $total += $grams * $part['quantity'];
        }

        return $total;
    }
}
