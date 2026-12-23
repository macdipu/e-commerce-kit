<?php

namespace App\Domain\Expiry;

use App\Domain\Access\AuditLogger;
use App\Domain\Branches\Branches;
use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\BranchStock;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Catalog\Services\InventoryService;
use App\Domain\Expiry\Models\StockBatch;
use App\Domain\Purchasing\Models\Purchase;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Which goods expire when. Nobody scans a batch when selling, so what is left of each batch is worked out from the
 * stock number: units without a date are sold first, then the batch that expires first. So the batches can never
 * add up to more than the stock.
 * Before new goods come in, what is left is written down (settle), or they would look like the old batches.
 */
class ExpiryDates
{
    /** Days ahead that count as "soon". */
    public const SOON = 30;

    public function __construct(private InventoryService $inventory, private AuditLogger $audit) {}

    /**
     * @param  iterable<StockBatch>  $batches  all batches of one product or variation in one branch
     * @return array<int, int> batch id => units left
     */
    public static function left(iterable $batches, int $stock): array
    {
        $left = [];
        foreach (collect($batches)->sortByDesc(fn (StockBatch $b) => [$b->expires_on->toDateString(), $b->id]) as $batch) {
            $left[$batch->id] = min($batch->units, max(0, $stock));
            $stock -= $left[$batch->id];
        }

        return $left;
    }

    /** Write down what is left now. Call with the product row locked, before the stock goes up. */
    public static function settle(int $productId, ?int $variantId, ?int $branchKey, int $stock): void
    {
        $batches = self::of($productId, $variantId, $branchKey)->where('units', '>', 0)->get();
        $left = self::left($batches, $stock);
        foreach ($batches as $batch) {
            if ($batch->units !== $left[$batch->id]) {
                $batch->forceFill(['units' => $left[$batch->id]])->save();
            }
        }
    }

    /** @return Builder<StockBatch> */
    private static function of(int $productId, ?int $variantId, ?int $branchKey): Builder
    {
        return StockBatch::query()->where('product_id', $productId)->where('product_variant_id', $variantId)->where('branch_id', $branchKey);
    }

    /**
     * Give units that are in stock a date. Does not change the stock.
     *
     * @throws InvalidArgumentException with a text for staff
     */
    public function add(Product $product, ?ProductVariant $variant, int $units, CarbonInterface $expiresOn, ?string $batchNumber, User $by, ?Branch $branch = null, ?Purchase $purchase = null): StockBatch
    {
        $branch ??= Branches::of($by) ?? Branches::main();
        if (! Branches::allows($by, $branch)) {
            throw new InvalidArgumentException('Choose a branch where you work.');
        }

        return DB::transaction(function () use ($product, $variant, $units, $expiresOn, $batchNumber, $by, $branch, $purchase) {
            Product::query()->whereKey($product->id)->lockForUpdate()->value('id');
            $stock = Branches::stock($branch, $product->fresh() ?? $product, $variant?->fresh());
            self::settle($product->id, $variant?->id, $branch->key(), $stock);
            $undated = max(0, $stock) - (int) self::of($product->id, $variant?->id, $branch->key())->sum('units');
            if ($units < 1 || $units > $undated) {
                throw new InvalidArgumentException($undated < 1 ? 'All units in stock have a date already.' : 'Enter from 1 to '.$undated.': that many in stock have no date yet.');
            }
            $batch = (new StockBatch)->forceFill([
                'product_id' => $product->id, 'product_variant_id' => $variant?->id, 'branch_id' => $branch->key(), 'purchase_id' => $purchase?->id, 'user_id' => $by->id,
                'expires_on' => $expiresOn->toDateString(), 'batch_number' => trim((string) $batchNumber) !== '' ? mb_substr(trim((string) $batchNumber), 0, 60) : null, 'units' => $units,
            ]);
            $batch->save();

            return $batch;
        }, attempts: 3);
    }

    /** Thrown away: out of stock as damaged, so the loss shows in Profit. */
    public function throwAway(StockBatch $batch, int $units, User $by): void
    {
        $this->change($batch, $by, function (StockBatch $locked, int $left, Branch $branch) use ($units) {
            if ($units < 1 || $units > $left) {
                throw new InvalidArgumentException($left < 1 ? 'Nothing is left of this batch.' : 'Enter from 1 to '.$left.'.');
            }
            $locked->forceFill(['units' => $left - $units])->save();
            $this->inventory->adjust($locked->product, $locked->variant, -$units, 'damaged', note: 'Expiry date '.$locked->expires_on->format('j M Y').($locked->batch_number ? ', batch '.$locked->batch_number : ''), branch: $branch);
            $this->audit->log('stock.batch_thrown_away', $locked, [], ['units' => $units]);
        });
    }

    /** The date was wrong, or the batch is gone: its units stay in stock without a date. */
    public function forget(StockBatch $batch, User $by): void
    {
        $this->change($batch, $by, function (StockBatch $locked) {
            $this->audit->log('stock.batch_removed', $locked, $locked->only(['product_id', 'expires_on', 'units']));
            $locked->delete();
        });
    }

    /** @param  \Closure(StockBatch, int, Branch): void  $do */
    private function change(StockBatch $batch, User $by, \Closure $do): void
    {
        $branch = Branches::find($batch->branch_id);
        if (! Branches::allows($by, $branch)) {
            throw new InvalidArgumentException('This batch is in another branch.');
        }
        DB::transaction(function () use ($batch, $branch, $do) {
            $product = Product::withTrashed()->whereKey($batch->product_id)->lockForUpdate()->firstOrFail();
            self::settle($batch->product_id, $batch->product_variant_id, $batch->branch_id, Branches::stock($branch, $product, $batch->variant()->first()));
            $locked = StockBatch::query()->with(['product', 'variant'])->whereKey($batch->id)->lockForUpdate()->firstOrFail();
            $do($locked, $locked->units, $branch);
        }, attempts: 3);
    }

    /**
     * Goods moved to another branch take their dates along. Call it in the transfer's transaction with the product
     * row locked, before the stock changes; then call what it returns after the stock changed.
     *
     * @return \Closure(): void
     */
    public static function moving(Product $product, ?ProductVariant $variant, Branch $from, Branch $to, int $units): \Closure
    {
        $stock = Branches::stock($from, $product, $variant);
        self::settle($product->id, $variant?->id, $from->key(), $stock);
        $batches = self::of($product->id, $variant?->id, $from->key())->where('units', '>', 0)->get();
        $after = self::left($batches, $stock - $units);

        return function () use ($batches, $after, $to) {
            foreach ($batches as $batch) {
                $gone = $batch->units - $after[$batch->id];
                if ($gone > 0) {
                    $batch->forceFill(['units' => $after[$batch->id]])->save();
                    $batch->replicate()->forceFill(['branch_id' => $to->key(), 'units' => $gone])->save();
                }
            }
        };
    }

    /**
     * Batches with something left, first to expire first; `units` is what is left now.
     *
     * @return Collection<int, StockBatch>
     */
    public static function list(?Branch $branch, ?int $days = null): Collection
    {
        $batches = StockBatch::query()->where('units', '>', 0)->when($branch, fn ($q) => $q->where('branch_id', $branch?->key()))
            ->with(['product:id,name,type,stock,sku,deleted_at,track_stock', 'variant:id,product_id,title,stock,sku', 'branch'])->get()
            ->filter(fn (StockBatch $b) => $b->product && ! $b->product->trashed());
        $others = BranchStock::query()->whereIn('product_id', $batches->whereNotNull('branch_id')->pluck('product_id')->unique())->get()
            ->keyBy(fn (BranchStock $s) => $s->branch_id.':'.$s->product_id.':'.$s->product_variant_id);

        return $batches->groupBy(fn (StockBatch $b) => $b->branch_id.':'.$b->product_id.':'.$b->product_variant_id)
            ->flatMap(function (Collection $group, string $key) use ($others) {
                /** @var StockBatch $first */
                $first = $group->first();
                $left = self::left($group, $first->branch_id === null ? ($first->variant ?? $first->product)->stock : ($others->get($key)->stock ?? 0));

                return $group->each(fn (StockBatch $b) => $b->units = $left[$b->id]);
            })
            ->filter(fn (StockBatch $b) => $b->units > 0 && ($days === null || $b->expires_on->lte(today()->addDays($days))))
            ->sortBy(fn (StockBatch $b) => [$b->expires_on->toDateString(), $b->id])->values();
    }
}
