<?php

namespace App\Domain\Catalog\Services;

use App\Domain\Catalog\Exceptions\InsufficientStock;
use App\Domain\Catalog\Jobs\NotifyProductAlerts;
use App\Domain\Catalog\Models\InventoryMovement;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductAlert;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Orders\Models\Order;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * The only place where stock numbers change. Every change:
 *  - locks the row (SELECT … FOR UPDATE) so two orders cannot oversell,
 *  - refuses to go below zero unless backorders are allowed,
 *  - keeps the parent product's total in sync for variable products,
 *  - writes one row to the inventory ledger.
 */
class InventoryService
{
    public const REASONS = ['manual', 'restock', 'correction', 'order', 'cancel', 'return', 'damaged'];

    /** Reasons that mean the shop itself added stock (these may trigger "back in stock" SMS). */
    public const RESTOCK_REASONS = ['manual', 'restock', 'correction'];

    /**
     * @throws InsufficientStock
     */
    public function adjust(
        Product $product,
        ?ProductVariant $variant,
        int $change,
        string $reason,
        ?Model $reference = null,
        ?string $note = null,
        bool $allowBelowZero = false,
    ): InventoryMovement {
        if (! in_array($reason, self::REASONS, true)) {
            throw new \InvalidArgumentException("Unknown stock change reason [{$reason}].");
        }

        return DB::transaction(function () use ($product, $variant, $change, $reason, $reference, $note, $allowBelowZero) {
            /** @var Product $lockedProduct */
            $lockedProduct = Product::query()->whereKey($product->id)->lockForUpdate()->firstOrFail();

            if ($variant) {
                /** @var ProductVariant $target */
                $target = ProductVariant::query()->whereKey($variant->id)
                    ->where('product_id', $lockedProduct->id)->lockForUpdate()->firstOrFail();
            } else {
                $target = $lockedProduct;
            }

            $newStock = $target->stock + $change;
            if ($change < 0 && $newStock < 0 && ! $allowBelowZero && ! $lockedProduct->sellsWithoutStock()) {
                throw new InsufficientStock($lockedProduct, $variant, $target->stock, -$change);
            }

            $target->stock = $newStock;
            $target->save();

            // Stock came back: tell the people who asked (sent after the commit, only if anyone waits).
            // Only for a real restock by the shop. Stock that returns from a cancelled, returned or
            // edited order does not count: anyone could cause that by placing and abandoning an order.
            // (People who are still waiting are told at the shop's next real restock.)
            if ($change > 0 && $newStock > 0
                && in_array($reason, self::RESTOCK_REASONS, true) && ! $reference instanceof Order
                && ProductAlert::query()->where('product_id', $lockedProduct->id)->whereNull('notified_at')->exists()) {
                NotifyProductAlerts::dispatch($lockedProduct->id);
            }

            if ($variant) {
                $lockedProduct->stock = (int) ProductVariant::query()->where('product_id', $lockedProduct->id)->sum('stock');
                $lockedProduct->save();
            }

            // Keep the caller's model instances fresh.
            $product->stock = $lockedProduct->stock;
            if ($variant) {
                $variant->stock = $newStock;
            }

            return InventoryMovement::query()->create([
                'product_id' => $lockedProduct->id,
                'product_variant_id' => $variant?->id,
                'variant_title' => $variant?->title,
                'change' => $change,
                'balance_after' => $newStock,
                'reason' => $reason,
                'reference_type' => $reference?->getMorphClass(),
                'reference_id' => $reference?->getKey(),
                'user_id' => Auth::id(),
                'note' => $note,
            ]);
        }, attempts: 3);
    }

    /** Set an absolute stock level (records the difference in the ledger). */
    public function set(Product $product, ?ProductVariant $variant, int $newStock, string $reason = 'manual', ?string $note = null): ?InventoryMovement
    {
        $current = $variant ? ($variant->fresh()->stock ?? 0) : ($product->fresh()->stock ?? 0);
        $difference = $newStock - $current;

        return $difference === 0 ? null : $this->adjust($product, $variant, $difference, $reason, null, $note);
    }
}
