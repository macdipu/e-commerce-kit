<?php

namespace App\Domain\Catalog\Services;

use App\Domain\Access\AuditLogger;
use App\Domain\Branches\Branches;
use App\Domain\Branches\Models\Branch;
use App\Domain\Catalog\Enums\ProductType;
use App\Domain\Catalog\Exceptions\StockCountException;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\InventoryMovement;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Catalog\Models\StockCount;
use App\Domain\Catalog\Models\StockCountItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Counting what is really on the shelves, and putting the stock right.
 *
 *  - start():    a count sheet: every product, one category, or empty (filled by scanning);
 *  - record():   how many were found of one line; scan() adds one unit of a scanned SKU;
 *  - zeroRest(): everything not counted yet was not there;
 *  - apply():    corrects the stock (reason "correction") of every line that was counted.
 *
 * The shop keeps selling during a count, so each line keeps the system's stock at the moment it was counted and
 * apply() moves the stock by the difference; it never writes the counted number over newer sales. A line whose stock
 * was corrected by hand (or by another count) after it was counted would be corrected twice, so it must be counted again.
 */
class StockCounting
{
    public const MAX_UNITS = 1000000;

    public function __construct(private InventoryService $inventory, private AuditLogger $audit) {}

    /** @param  string  $scope  all, category or scan */
    public function start(string $scope, ?Category $category, ?string $note, User $by, ?Branch $branch = null): StockCount
    {
        $branch ??= Branches::of($by);
        if (! in_array($scope, ['all', 'category', 'scan'], true) || ($scope === 'category' && ! $category)) {
            throw new StockCountException('Choose what to count.');
        }

        return DB::transaction(function () use ($scope, $category, $note, $by, $branch) {
            $count = StockCount::query()->create([
                'number' => 'SC-NEW-'.bin2hex(random_bytes(6)),
                'scope' => match ($scope) {
                    'category' => mb_substr((string) $category->name, 0, 160), 'scan' => 'Scanned products', default => 'All products',
                },
                'note' => $note !== null && trim($note) !== '' ? trim($note) : null,
                'user_id' => $by->id,
                'branch_id' => $branch?->key(),
            ]);
            $count->update(['number' => 'SC-'.str_pad((string) $count->id, 5, '0', STR_PAD_LEFT)]);

            $lines = 0;
            if ($scope !== 'scan') {
                $this->countable()
                    ->when($category, fn ($q) => $q->whereHas('categories', fn ($c) => $c->whereIn('categories.id', Category::withSubs([$category->id])[$category->id])))
                    ->with('variants:id,product_id,title,sku')
                    ->select(['id', 'type', 'name', 'sku'])
                    ->chunkById(500, function (Collection $products) use ($count, &$lines): void {
                        $rows = [];
                        foreach ($products as $product) {
                            foreach ($product->isVariable() ? $product->variants : [null] as $variant) {
                                $rows[] = ['stock_count_id' => $count->id, 'created_at' => now(), 'updated_at' => now()] + $this->names($product, $variant);
                            }
                        }
                        foreach (array_chunk($rows, 500) as $chunk) {
                            StockCountItem::query()->insert($chunk);
                        }
                        $lines += count($rows);
                    });
                if ($lines === 0) {
                    throw new StockCountException('There is nothing to count here: no product keeps its own stock number.');
                }
            }
            $this->audit->log('stock_count.started', $count, [], ['scope' => $count->scope, 'lines' => $lines]);

            return $count;
        });
    }

    /** What was found of one line. Null = not counted after all. */
    public function record(StockCount $count, int $itemId, ?int $units, User $by): StockCountItem
    {
        if ($units !== null && ($units < 0 || $units > self::MAX_UNITS)) {
            throw new StockCountException('Enter a whole number from 0 to '.number_format(self::MAX_UNITS).'.');
        }

        return DB::transaction(function () use ($count, $itemId, $units, $by) {
            $locked = $this->lockOpen($count);
            /** @var StockCountItem|null $item */
            $item = $locked->items()->find($itemId);
            if (! $item) {
                throw new StockCountException('This product is not on this count. Open the count again.');
            }

            return $this->write($item, $units, $by);
        });
    }

    /** One more unit of a scanned (or typed) SKU. A product that is not on the sheet yet is added to it. */
    public function scan(StockCount $count, string $sku, User $by): StockCountItem
    {
        $sku = trim($sku);
        if ($sku === '' || mb_strlen($sku) > 64) {
            throw new StockCountException('Scan a barcode or type a SKU.');
        }
        $variant = ProductVariant::query()->where('sku', $sku)->first();
        $product = $this->countable()->when($variant, fn ($q) => $q->whereKey($variant?->product_id), fn ($q) => $q->where('sku', $sku))->first();
        if (! $product) {
            throw new StockCountException('No product with its own stock has the SKU “'.$sku.'”.');
        }
        if ($product->isVariable() && ! $variant) {
            throw new StockCountException($product->name.' has variations. Scan the label of the variation.');
        }

        return DB::transaction(function () use ($count, $product, $variant, $by) {
            $locked = $this->lockOpen($count);
            /** @var StockCountItem $item */
            $item = $locked->items()->where('product_id', $product->id)->where('product_variant_id', $variant?->id)->first()
                ?? $locked->items()->create($this->names($product, $variant));
            if ((int) $item->counted >= self::MAX_UNITS) {
                throw new StockCountException('That is more than one line can hold.');
            }

            return $this->write($item, (int) $item->counted + 1, $by);
        });
    }

    /** Everything not counted yet was not on the shelf. Returns how many lines were set to 0. */
    public function zeroRest(StockCount $count, User $by): int
    {
        return DB::transaction(function () use ($count, $by) {
            $locked = $this->lockOpen($count);
            $done = 0;
            // By product id, the order in which stock rows are locked everywhere.
            foreach ($locked->items()->whereNull('counted')->orderBy('product_id')->orderBy('product_variant_id')->get() as $item) {
                if ($this->target($item)) {
                    $this->write($item, 0, $by);
                    $done++;
                }
            }
            $this->audit->log('stock_count.rest_zero', $locked, [], ['lines' => $done]);

            return $done;
        });
    }

    /** Puts the stock right for every counted line; lines not counted are left alone. Returns how many stock numbers changed. */
    public function apply(StockCount $count, User $by): int
    {
        // Corrected some other way since it was counted: correcting it again would be wrong.
        $stale = DB::transaction(function () use ($count) {
            $stale = $this->changedByHand($this->lockOpen($count));
            StockCountItem::query()->whereKey($stale->modelKeys())->update(self::NOT_COUNTED);

            return $stale;
        });
        if ($stale->isNotEmpty()) {
            throw new StockCountException($this->countAgain($stale));
        }

        return DB::transaction(function () use ($count, $by) {
            $locked = $this->lockOpen($count);
            if (! $locked->items()->whereNotNull('counted')->exists()) {
                throw new StockCountException('Nothing is counted yet.');
            }
            /** @var Collection<int, StockCountItem> $items */
            $items = $locked->items()->different()->orderBy('product_id')->orderBy('product_variant_id')->get();
            Product::query()->whereKey($items->pluck('product_id')->filter()->unique())->orderBy('id')->lockForUpdate()->get(['id']);
            // Again, now that nobody else can change these products.
            $stale = $this->changedByHand($locked);
            if ($stale->isNotEmpty()) {
                throw new StockCountException('Some stock was changed just now. Press the button again.');
            }

            $changed = 0;
            foreach ($items as $item) {
                $target = $this->target($item);
                if (! $target) {
                    continue; // removed, or no longer keeps stock: nothing to put right
                }
                $change = (int) $item->difference();
                // Below zero is possible when more was sold since than was really there: those orders cannot be sent.
                $this->inventory->adjust($target[0], $target[1], $change, 'correction', $locked, 'Stock count '.$locked->number, allowBelowZero: true, branch: $locked->branch);
                $item->update(['applied_change' => $change]);
                $changed++;
            }
            $locked->update(['status' => 'applied', 'closed_by' => $by->id, 'closed_at' => now()]);
            $this->audit->log('stock_count.applied', $locked, [], ['changed' => $changed, 'units' => (int) $locked->items()->sum('applied_change')]);

            return $changed;
        });
    }

    /** Throw the count away; stock stays as it is. */
    public function cancel(StockCount $count, User $by): void
    {
        DB::transaction(function () use ($count, $by) {
            $locked = $this->lockOpen($count);
            $locked->update(['status' => 'cancelled', 'closed_by' => $by->id, 'closed_at' => now()]);
            $this->audit->log('stock_count.cancelled', $locked);
        });
    }

    private const NOT_COUNTED = ['counted' => null, 'expected' => null, 'movement_mark' => null, 'unit_cost' => null, 'counted_by' => null, 'counted_at' => null];

    /**
     * Products with a stock number of their own.
     *
     * @return Builder<Product>
     */
    private function countable(): Builder
    {
        return Product::query()->where('track_stock', true)
            ->whereNot(fn ($q) => $q->where('type', ProductType::Bundle->value)->where('bundle_stock_mode', 'components'));
    }

    private function lockOpen(StockCount $count): StockCount
    {
        /** @var StockCount $locked */
        $locked = StockCount::query()->lockForUpdate()->findOrFail($count->id);
        if (! $locked->isOpen()) {
            throw new StockCountException('This count is closed ('.strtolower($locked->statusLabel()).').');
        }

        return $locked;
    }

    /** Saves the number together with the system's stock at this moment. */
    private function write(StockCountItem $item, ?int $units, User $by): StockCountItem
    {
        if ($units === null) {
            $item->update(self::NOT_COUNTED);

            return $item;
        }
        $target = $this->target($item, lock: true);
        if (! $target) {
            throw new StockCountException($item->label().' was removed or no longer keeps stock, so it cannot be counted.');
        }
        [$product, $variant] = $target;
        $branch = Branches::find(StockCount::query()->whereKey($item->stock_count_id)->value('branch_id'));
        $item->update([
            'counted' => $units,
            'expected' => Branches::stock($branch, $product, $variant, lock: true),
            'movement_mark' => (int) InventoryMovement::query()->max('id'),
            'unit_cost' => $variant->cost_price ?? $product->cost_price,
            'counted_by' => $by->id,
            'counted_at' => now(),
        ]);

        return $item;
    }

    /**
     * The product and variation of a line, or null when its stock cannot be changed any more.
     *
     * @return array{0: Product, 1: ProductVariant|null}|null
     */
    private function target(StockCountItem $item, bool $lock = false): ?array
    {
        $product = $item->product_id ? $this->countable()->when($lock, fn ($q) => $q->lockForUpdate())->find($item->product_id) : null;
        if (! $product || $product->isVariable() !== ($item->product_variant_id !== null)) {
            return null;
        }
        if (! $item->product_variant_id) {
            return [$product, null];
        }
        $variant = ProductVariant::query()->where('product_id', $product->id)->when($lock, fn ($q) => $q->lockForUpdate())->find($item->product_variant_id);

        return $variant ? [$product, $variant] : null;
    }

    /**
     * Lines with a difference whose stock was typed over or corrected after they were counted. Sales, returns and
     * goods that came in are fine: they move the shelf and the system alike.
     *
     * @return Collection<int, StockCountItem>
     */
    private function changedByHand(StockCount $count): Collection
    {
        return $count->items()->different()->whereExists(fn ($q) => $q->selectRaw('1')->from('inventory_movements as m')
            ->whereColumn('m.product_id', 'stock_count_items.product_id')
            ->whereRaw('m.product_variant_id <=> stock_count_items.product_variant_id')
            ->whereRaw('m.branch_id <=> ?', [$count->branch_id])
            ->whereColumn('m.id', '>', 'stock_count_items.movement_mark')
            ->whereIn('m.reason', ['manual', 'correction'])
            ->where(fn ($q) => $q->whereNull('m.reference_type')->orWhere('m.reference_type', $count->getMorphClass())))
            ->orderBy('name')->get();
    }

    /** @param  Collection<int, StockCountItem>  $items */
    private function countAgain(Collection $items): string
    {
        $names = $items->take(3)->map(fn (StockCountItem $i) => $i->label())->implode(', ');
        $more = $items->count() - 3;

        return 'Stock was corrected by someone after you counted it: '.$names.($more > 0 ? ' and '.$more.' more' : '')
            .'. Count '.($items->count() === 1 ? 'it' : 'them').' again; nothing is changed yet.';
    }

    /** @return array{product_id: int, product_variant_id: int|null, name: string, variant_title: string|null, sku: string|null} */
    private function names(Product $product, ?ProductVariant $variant): array
    {
        return [
            'product_id' => $product->id,
            'product_variant_id' => $variant?->id,
            'name' => $product->name,
            'variant_title' => $variant?->title,
            'sku' => ($variant?->sku ?: $product->sku) ?: null,
        ];
    }
}
