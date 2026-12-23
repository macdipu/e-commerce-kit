<?php

namespace App\Domain\Catalog\Services;

use App\Domain\Branches\Branches;
use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\BranchStock;
use App\Domain\Catalog\Exceptions\InsufficientStock;
use App\Domain\Catalog\Jobs\NotifyProductAlerts;
use App\Domain\Catalog\Models\InventoryMovement;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductAlert;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Expiry\ExpiryDates;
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
 * The number on the product or variation is the main branch's; other branches have theirs in branch_stock.
 */
class InventoryService
{
    public const REASONS = ['manual', 'restock', 'correction', 'order', 'cancel', 'return', 'damaged', 'transfer'];

    /** Reasons that mean the shop itself added stock (these may trigger "back in stock" SMS). */
    public const RESTOCK_REASONS = ['manual', 'restock', 'correction', 'transfer'];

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
        ?Branch $branch = null,
    ): InventoryMovement {
        if (! in_array($reason, self::REASONS, true)) {
            throw new \InvalidArgumentException("Unknown stock change reason [{$reason}].");
        }

        return DB::transaction(function () use ($product, $variant, $change, $reason, $reference, $note, $allowBelowZero, $branch) {
            /** @var Product $lockedProduct */
            $lockedProduct = Product::query()->whereKey($product->id)->lockForUpdate()->firstOrFail();

            if ($variant) {
                /** @var ProductVariant $target */
                $target = ProductVariant::query()->whereKey($variant->id)
                    ->where('product_id', $lockedProduct->id)->lockForUpdate()->firstOrFail();
            } else {
                $target = $lockedProduct;
            }

            // New goods: first write down what is left of the batches with an expiry date. Goods of an order that
            // come back were in one of those batches.
            if ($change > 0 && ! in_array($reason, ['cancel', 'return'], true)) {
                ExpiryDates::settle($lockedProduct->id, $variant?->id, $branch?->key(), $branch && ! $branch->is_main ? Branches::stock($branch, $lockedProduct, $variant ? $target : null) : $target->stock);
            }

            if ($branch && ! $branch->is_main) {
                $newStock = $this->adjustBranch($branch, $lockedProduct, $variant ? $target : null, $change, $allowBelowZero);

                return $this->record($lockedProduct, $variant, $change, $newStock, $reason, $reference, $note, $branch);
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

            return $this->record($lockedProduct, $variant, $change, $newStock, $reason, $reference, $note, null);
        }, attempts: 3);
    }

    /** The product row is locked already, so nobody else changes or creates this row now. */
    private function adjustBranch(Branch $branch, Product $product, ?ProductVariant $variant, int $change, bool $allowBelowZero): int
    {
        $row = BranchStock::query()->where('branch_id', $branch->id)->where('product_id', $product->id)
            ->where('product_variant_id', $variant?->id)->lockForUpdate()->first()
            ?? (new BranchStock)->forceFill(['branch_id' => $branch->id, 'product_id' => $product->id, 'product_variant_id' => $variant?->id, 'stock' => 0]);
        $newStock = $row->stock + $change;
        if ($change < 0 && $newStock < 0 && ! $allowBelowZero && ! $product->sellsWithoutStock()) {
            throw new InsufficientStock($product, $variant, $row->stock, -$change);
        }
        $row->forceFill(['stock' => $newStock])->save();

        return $newStock;
    }

    private function record(Product $product, ?ProductVariant $variant, int $change, int $balance, string $reason, ?Model $reference, ?string $note, ?Branch $branch): InventoryMovement
    {
        return InventoryMovement::query()->create([
            'product_id' => $product->id,
            'product_variant_id' => $variant?->id,
            'variant_title' => $variant?->title,
            'change' => $change,
            'balance_after' => $balance,
            'reason' => $reason,
            'reference_type' => $reference?->getMorphClass(),
            'reference_id' => $reference?->getKey(),
            'user_id' => Auth::id(),
            'note' => $note,
            'branch_id' => $branch?->key(),
        ]);
    }

    /** Set an absolute stock level (records the difference in the ledger). */
    public function set(Product $product, ?ProductVariant $variant, int $newStock, string $reason = 'manual', ?string $note = null): ?InventoryMovement
    {
        $current = $variant ? ($variant->fresh()->stock ?? 0) : ($product->fresh()->stock ?? 0);
        $difference = $newStock - $current;

        return $difference === 0 ? null : $this->adjust($product, $variant, $difference, $reason, null, $note);
    }
}
