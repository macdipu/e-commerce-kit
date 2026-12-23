<?php

namespace App\Domain\Branches;

use App\Domain\Access\AuditLogger;
use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\StockTransfer;
use App\Domain\Catalog\Exceptions\InsufficientStock;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Catalog\Services\InventoryService;
use App\Domain\Expiry\ExpiryDates;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Moves goods between branches in one step: out of one, into the other, or nothing at all. */
class StockTransfers
{
    public const MAX_LINES = 100;

    public function __construct(private InventoryService $inventory, private AuditLogger $audit) {}

    /**
     * @param  list<array{product_id: int, variant_id: int|null, quantity: int}>  $lines
     *
     * @throws InvalidArgumentException with a text for staff
     */
    public function move(Branch $from, Branch $to, array $lines, ?string $note, User $by): StockTransfer
    {
        if ($from->is($to)) {
            throw new InvalidArgumentException('Choose two different branches.');
        }
        if (! $from->is_active || ! $to->is_active) {
            throw new InvalidArgumentException('One of the branches is switched off.');
        }
        if (! Branches::allows($by, $from)) {
            throw new InvalidArgumentException('You can only send goods from your own branch.');
        }
        if ($lines === [] || count($lines) > self::MAX_LINES) {
            throw new InvalidArgumentException($lines === [] ? 'Add at least one product.' : 'At most '.self::MAX_LINES.' products at a time.');
        }
        // Same lock order as orders: by product, then variation.
        usort($lines, fn (array $a, array $b) => [$a['product_id'], $a['variant_id'] ?? 0] <=> [$b['product_id'], $b['variant_id'] ?? 0]);

        try {
            return DB::transaction(function () use ($from, $to, $lines, $note, $by) {
                $transfer = StockTransfer::query()->create([
                    'number' => 'TR-NEW-'.bin2hex(random_bytes(6)), 'from_branch_id' => $from->id, 'to_branch_id' => $to->id,
                    'note' => trim((string) $note) !== '' ? mb_substr(trim((string) $note), 0, 255) : null, 'user_id' => $by->id,
                ]);
                $transfer->update(['number' => 'TR-'.str_pad((string) $transfer->id, 5, '0', STR_PAD_LEFT)]);
                foreach ($lines as $line) {
                    $product = Product::query()->find($line['product_id']);
                    $variant = $line['variant_id'] ? ProductVariant::query()->where('product_id', $product?->id)->find($line['variant_id']) : null;
                    if (! $product || ($line['variant_id'] && ! $variant) || ($product->isVariable() && ! $variant)) {
                        throw new InvalidArgumentException('One of the products no longer exists. Remove it and add it again.');
                    }
                    if (! $product->track_stock || ($product->isBundle() && $product->bundle_stock_mode === 'components')) {
                        throw new InvalidArgumentException('“'.$product->name.'” has no stock number of its own to move.');
                    }
                    if ($line['quantity'] < 1) {
                        throw new InvalidArgumentException('Enter how many of “'.$product->name.'” to move.');
                    }
                    // Goods that are not there cannot be moved, also for products sold without stock.
                    Product::query()->whereKey($product->id)->lockForUpdate()->value('id');
                    $there = Branches::stock($from, $product->refresh(), $variant?->refresh(), lock: true);
                    if ($there < $line['quantity']) {
                        throw new InsufficientStock($product, $variant, max(0, $there), $line['quantity']);
                    }
                    $datesFollow = ExpiryDates::moving($product, $variant, $from, $to, $line['quantity']);
                    $this->inventory->adjust($product, $variant, -$line['quantity'], 'transfer', $transfer, 'To '.$to->name, branch: $from);
                    $this->inventory->adjust($product, $variant, $line['quantity'], 'transfer', $transfer, 'From '.$from->name, branch: $to);
                    $datesFollow();
                    $transfer->items()->create([
                        'product_id' => $product->id, 'product_variant_id' => $variant?->id, 'quantity' => $line['quantity'],
                        'name' => $product->name.($variant ? ' — '.$variant->title : ''),
                    ]);
                }
                $this->audit->log('stock.transferred', $transfer, [], ['from' => $from->name, 'to' => $to->name, 'units' => array_sum(array_column($lines, 'quantity'))]);

                return $transfer;
            }, attempts: 3);
        } catch (InsufficientStock $e) {
            throw new InvalidArgumentException('Only '.$e->available.' of “'.$e->product->name.($e->variant ? ' — '.$e->variant->title : '').'” in '.$from->name.'.');
        }
    }
}
