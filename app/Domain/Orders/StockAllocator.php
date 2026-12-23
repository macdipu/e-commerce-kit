<?php

namespace App\Domain\Orders;

use App\Domain\Branches\Models\Branch;
use App\Domain\Catalog\Enums\ProductType;
use App\Domain\Catalog\Exceptions\InsufficientStock;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Catalog\Services\InventoryService;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderItem;

/**
 * Takes stock out for an order and puts it back when an order is cancelled
 * or returned. Fixed bundles in "components" mode move the component stock.
 * All of it in the branch the order belongs to (website orders: the main one).
 * Must be called inside a DB transaction.
 */
class StockAllocator
{
    public function __construct(private InventoryService $inventory) {}

    /**
     * Take the order's stock out.
     *
     * Stock may go below zero (units owed to the customer) only where that is meant:
     *  - $allowBelowZero: every line may (a landing page in pre-order mode, or staff
     *    re-opening / editing an existing pre-order);
     *  - $belowZeroProductIds: only the order lines of these products may (pre-order
     *    products in a new order). Every other line still needs real stock, so a pre-order
     *    product in the cart cannot be used to oversell a normal product.
     *
     * @param  list<int>  $belowZeroProductIds
     *
     * @throws InsufficientStock
     */
    public function deduct(Order $order, bool $allowBelowZero = false, array $belowZeroProductIds = []): void
    {
        foreach ($this->movements($order) as [$product, $variant, $qty, $lineProductId]) {
            $this->inventory->adjust($product, $variant, -$qty, 'order', $order,
                allowBelowZero: $allowBelowZero || in_array((int) $lineProductId, array_map('intval', $belowZeroProductIds), true), branch: $order->branch);
        }
    }

    public function restore(Order $order, string $reason): void
    {
        foreach ($this->movements($order) as [$product, $variant, $qty]) {
            $this->inventory->adjust($product, $variant, $qty, $reason, $order, branch: $order->branch);
        }
    }

    /**
     * A return that came back damaged: logged as "return" then "damaged" for
     * each item, so stock stays the same and the loss shows in stock history.
     */
    public function writeOffReturn(Order $order): void
    {
        foreach ($this->movements($order) as [$product, $variant, $qty]) {
            $this->inventory->adjust($product, $variant, $qty, 'return', $order, branch: $order->branch);
            $this->inventory->adjust($product, $variant, -$qty, 'damaged', $order, 'Returned damaged', allowBelowZero: true, branch: $order->branch);
        }
    }

    /**
     * Put part of an order back into stock (goods brought back to the counter).
     *
     * @param  array<int, int>  $units  order item id => units coming back
     * @param  Branch|null  $at  where they came in, when that is not the branch that sold them
     */
    public function restoreItems(Order $order, array $units, string $reason, ?Branch $at = null): void
    {
        foreach ($this->movements($order, $units) as [$product, $variant, $qty]) {
            $this->inventory->adjust($product, $variant, $qty, $reason, $order, branch: $at ?? $order->branch);
        }
    }

    /**
     * Part of an order came back damaged: taken out again after restoreItems, so the loss shows in stock history.
     *
     * @param  array<int, int>  $units  order item id => damaged units
     */
    public function writeOffItems(Order $order, array $units): void
    {
        foreach ($this->movements($order, $units) as [$product, $variant, $qty]) {
            $this->inventory->adjust($product, $variant, -$qty, 'damaged', $order, 'Returned damaged', allowBelowZero: true, branch: $order->branch);
        }
    }

    /**
     * Flatten order items into stock movements, sorted by product id so
     * concurrent orders always lock rows in the same order (no deadlocks).
     * The 4th value is the product of the order line the movement belongs to
     * (for a bundle, the bundle itself, not the component).
     *
     * @param  array<int, int>|null  $units  only these units of these order items (order item id => units); null = all that did not come back earlier
     * @return list<array{0: Product, 1: ProductVariant|null, 2: int, 3: int|null}>
     */
    private function movements(Order $order, ?array $units = null): array
    {
        $order->loadMissing('items');
        if ($units === null && ! $order->wasRecentlyCreated && ReturnedUnits::back($order) !== []) {
            $units = ReturnedUnits::left($order);
        }
        $moves = [];

        foreach ($order->items as $item) {
            /** @var OrderItem $item */
            if ($units !== null) {
                if (($units[$item->id] ?? 0) < 1) {
                    continue;
                }
                $item = (clone $item)->setAttribute('quantity', min($item->quantity, $units[$item->id]));
            }
            if ($item->bundle_components) {
                foreach ($item->bundle_components as $component) {
                    $moves[] = [$component['product_id'], $component['variant_id'], $component['quantity'] * $item->quantity, $item->product_id];
                }
            } elseif ($item->product_id) {
                $moves[] = [$item->product_id, $item->product_variant_id, $item->quantity, $item->product_id];
            }
        }

        usort($moves, fn ($a, $b) => [$a[0], $a[1] ?? 0] <=> [$b[0], $b[1] ?? 0]);

        $result = [];
        foreach ($moves as [$productId, $variantId, $qty, $lineProductId]) {
            $product = Product::withTrashed()->find($productId);
            if (! $product || ! $product->track_stock) {
                continue;
            }
            $variant = $variantId ? ProductVariant::query()->find($variantId) : null;
            if ($variantId && ! $variant) {
                continue; // variation deleted since the order; nothing to move
            }
            if (! $variant && $product->type === ProductType::Variable) {
                continue; // same: deleting a variation empties the order line's link to it
            }
            $result[] = [$product, $variant, $qty, $lineProductId];
        }

        return $result;
    }
}
