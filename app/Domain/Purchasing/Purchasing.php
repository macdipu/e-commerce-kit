<?php

namespace App\Domain\Purchasing;

use App\Domain\Access\AuditLogger;
use App\Domain\Branches\Branches;
use App\Domain\Branches\Models\Branch;
use App\Domain\Catalog\Enums\ProductType;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Catalog\Services\InventoryService;
use App\Domain\Expiry\ExpiryDates;
use App\Domain\Purchasing\Models\Purchase;
use App\Domain\Purchasing\Models\PurchaseItem;
use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Purchasing\Models\SupplierPayment;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Buying stock from suppliers.
 *
 *  - save():    a purchase with its lines, while nothing has come in yet;
 *  - receive(): goods came in (all or part): stock goes up through InventoryService (reason "restock", so people
 *               waiting get their back-in-stock SMS) and the cost price becomes the average of the stock already
 *               there and the new units: (old stock × old cost + units × unit cost) / (old stock + units);
 *  - close():   nothing more will come: Closed short, or Cancelled when nothing came;
 *  - pay():     money paid to the supplier. What the shop owes = value received − paid.
 */
class Purchasing
{
    public const MAX_LINES = 100;

    public const MAX_QUANTITY = 100000;

    /** ৳10,000,000 per unit, in poisha. */
    public const MAX_UNIT_COST = 1000000000;

    public function __construct(private InventoryService $inventory, private AuditLogger $audit) {}

    /**
     * @param  list<array{product_id: int, variant_id: int|null, quantity: int, unit_cost: int}>  $lines
     */
    public function save(?Purchase $purchase, Supplier $supplier, array $lines, CarbonInterface $orderedOn, ?CarbonInterface $expectedOn, ?string $note, User $by): Purchase
    {
        if (! $supplier->is_active && $purchase?->supplier_id !== $supplier->id) {
            throw new PurchasingException('This supplier is archived. Bring them back first.');
        }
        $rows = $this->lines($lines);

        return DB::transaction(function () use ($purchase, $supplier, $rows, $orderedOn, $expectedOn, $note, $by) {
            if ($purchase) {
                $purchase = Purchase::query()->lockForUpdate()->findOrFail($purchase->id);
                if (! $purchase->isEditable()) {
                    throw new PurchasingException('Goods have come in for this purchase, so its items cannot change.');
                }
                $purchase->items()->delete();
            } else {
                $purchase = new Purchase(['number' => 'PO-NEW-'.bin2hex(random_bytes(6)), 'status' => 'ordered', 'user_id' => $by->id]);
            }
            $purchase->fill([
                'supplier_id' => $supplier->id,
                'ordered_on' => $orderedOn->toDateString(),
                'expected_on' => $expectedOn?->toDateString(),
                'note' => $note !== null && trim($note) !== '' ? trim($note) : null,
                'total' => array_sum(array_map(fn (array $r) => $r['quantity'] * $r['unit_cost'], $rows)),
            ]);
            $isNew = ! $purchase->exists;
            $purchase->save();
            if ($isNew) {
                $purchase->update(['number' => 'PO-'.str_pad((string) $purchase->id, 5, '0', STR_PAD_LEFT)]);
            }
            foreach ($rows as $row) {
                $purchase->items()->create($row);
            }
            $this->audit->log($isNew ? 'purchase.created' : 'purchase.updated', $purchase, [], ['total' => $purchase->total, 'lines' => count($rows)]);

            return $purchase->fresh(['items', 'supplier']) ?? $purchase;
        });
    }

    /**
     * Goods that came in.
     *
     * @param  array<int|string, int|string>  $units  purchase item id => units that came in now
     * @param  array<int|string, array{on?: string|null, batch?: string|null}>  $dates  purchase item id => expiry date (Y-m-d) and batch number
     */
    public function receive(Purchase $purchase, array $units, ?string $note, User $by, ?Branch $branch = null, array $dates = []): Purchase
    {
        $branch ??= Branches::of($by);
        if ($branch && (! $branch->is_active || ! Branches::allows($by, $branch))) {
            throw new PurchasingException('Choose a branch where you work.');
        }
        $units = array_filter(array_map('intval', $units), fn (int $n) => $n > 0);
        if ($units === []) {
            throw new PurchasingException('Enter how many came in of at least one item.');
        }

        return DB::transaction(function () use ($purchase, $units, $note, $by, $branch, $dates) {
            /** @var Purchase $locked */
            $locked = Purchase::query()->lockForUpdate()->findOrFail($purchase->id);
            if (! $locked->isOpen()) {
                throw new PurchasingException('This purchase is '.strtolower($locked->statusLabel()).'. Nothing more can come in.');
            }
            /** @var Collection<int, PurchaseItem> $items */
            $items = $locked->items()->with(['product', 'variant'])->get()->keyBy('id');
            foreach ($units as $itemId => $n) {
                $item = $items->get((int) $itemId);
                if (! $item) {
                    throw new PurchasingException('An item is not on this purchase. Open the purchase again.');
                }
                if ($n > $item->remaining()) {
                    throw new PurchasingException($item->label().': only '.$item->remaining().' still to come.');
                }
            }

            $value = 0;
            // Lock products in id order, like orders do, so two receipts cannot deadlock.
            foreach ($items->sortBy(fn (PurchaseItem $i) => [$i->product_id, $i->product_variant_id]) as $item) {
                $n = $units[$item->id] ?? 0;
                if ($n === 0) {
                    continue;
                }
                // A product or variation removed since: the goods still count as received, stock is not changed.
                // Deleting a variation empties the line's link to it, so its saved title tells the two apart.
                $gone = ! $item->variant && ($item->product_variant_id || $item->variant_title !== null || $item->product?->type === ProductType::Variable);
                if ($item->product && ! $item->product->trashed() && ! $gone) {
                    $this->inventory->adjust($item->product, $item->variant, $n, 'restock', $locked, trim('Purchase '.$locked->number.' '.($note ?? '')), branch: $branch);
                    $this->averageCost($item->variant ?? $item->product, Branches::everywhere($item->product, $item->variant) - $n, $n, $item->unit_cost);
                    if (($dates[$item->id]['on'] ?? '') !== '' && $item->product->track_stock) {
                        $this->date($item, $n, $dates[$item->id], $locked, $by, $branch);
                    }
                }
                $item->increment('received_quantity', $n);
                $value += $n * $item->unit_cost;
            }

            $left = $locked->items()->whereColumn('received_quantity', '<', 'quantity')->exists();
            $locked->update([
                'status' => $left ? 'partly_received' : 'received',
                'received_value' => $locked->received_value + $value,
                'received_at' => now(),
            ]);
            $this->audit->log('purchase.received', $locked, [], ['units' => $units, 'value' => $value]);

            return $locked->fresh(['items', 'supplier']) ?? $locked;
        });
    }

    /** @param  array{on?: string|null, batch?: string|null}  $date */
    private function date(PurchaseItem $item, int $n, array $date, Purchase $purchase, User $by, ?Branch $branch): void
    {
        // Sold before they came in (pre-orders): those units are not in stock any more.
        $there = Branches::stock($branch ?? Branches::main(), $item->product->refresh(), $item->variant?->refresh());
        if ($there < 1) {
            return;
        }
        app(ExpiryDates::class)->add($item->product, $item->variant, min($n, $there), Carbon::parse((string) ($date['on'] ?? '')), $date['batch'] ?? null, $by, $branch ?? Branches::main(), $purchase);
    }

    /** Nothing more will come in. */
    public function close(Purchase $purchase, User $by): Purchase
    {
        return DB::transaction(function () use ($purchase) {
            /** @var Purchase $locked */
            $locked = Purchase::query()->lockForUpdate()->findOrFail($purchase->id);
            if (! $locked->isOpen()) {
                throw new PurchasingException('This purchase is already '.strtolower($locked->statusLabel()).'.');
            }
            $locked->update(['status' => $locked->received_value > 0 || $locked->items()->where('received_quantity', '>', 0)->exists() ? 'closed' : 'cancelled']);
            $this->audit->log('purchase.'.$locked->status, $locked);

            return $locked;
        });
    }

    public function pay(Supplier $supplier, int $amount, string $method, CarbonInterface $paidOn, ?Purchase $purchase, ?string $reference, ?string $note, User $by): SupplierPayment
    {
        if ($amount < 1 || $amount > self::MAX_UNIT_COST * 10) {
            throw new PurchasingException('Enter the amount paid.');
        }
        if (! array_key_exists($method, SupplierPayment::METHODS)) {
            throw new PurchasingException('Choose how it was paid.');
        }
        if ($purchase && $purchase->supplier_id !== $supplier->id) {
            throw new PurchasingException('That purchase is from another supplier.');
        }
        if ($paidOn->isAfter(now()->endOfDay())) {
            throw new PurchasingException('The date paid cannot be in the future.');
        }
        $payment = $supplier->payments()->create([
            'purchase_id' => $purchase?->id,
            'amount' => $amount,
            'method' => $method,
            'paid_on' => $paidOn->toDateString(),
            'reference' => $reference !== null && trim($reference) !== '' ? trim($reference) : null,
            'note' => $note !== null && trim($note) !== '' ? trim($note) : null,
            'user_id' => $by->id,
        ]);
        $this->audit->log('supplier.paid', $supplier, [], ['amount' => $amount, 'method' => $method, 'purchase' => $purchase?->number]);

        return $payment;
    }

    /**
     * Checks the lines and gives them their names; merges the same product twice.
     *
     * @param  list<array{product_id: int, variant_id: int|null, quantity: int, unit_cost: int}>  $lines
     * @return list<array{product_id: int, product_variant_id: int|null, name: string, variant_title: string|null, sku: string|null, quantity: int, unit_cost: int}>
     */
    private function lines(array $lines): array
    {
        if ($lines === []) {
            throw new PurchasingException('Add at least one product.');
        }
        if (count($lines) > self::MAX_LINES) {
            throw new PurchasingException('A purchase can have up to '.self::MAX_LINES.' items. Split it in two.');
        }
        $products = Product::query()->whereKey(array_column($lines, 'product_id'))
            ->with('variants:id,product_id,title,sku')->get(['id', 'type', 'name', 'sku', 'bundle_stock_mode'])->keyBy('id');
        $rows = [];
        foreach ($lines as $line) {
            $product = $products->get((int) $line['product_id']);
            if (! $product) {
                throw new PurchasingException('A product on this purchase was removed. Take it off.');
            }
            if ($product->type === ProductType::Bundle && $product->bundle_stock_mode === 'components') {
                throw new PurchasingException($product->name.' is a bundle of other products. Buy those products instead.');
            }
            /** @var ProductVariant|null $variant */
            $variant = $line['variant_id'] ? $product->variants->firstWhere('id', (int) $line['variant_id']) : null;
            if ($product->isVariable() && ! $variant) {
                throw new PurchasingException('Choose which variation of '.$product->name.' you buy.');
            }
            $quantity = (int) $line['quantity'];
            $cost = (int) $line['unit_cost'];
            if ($quantity < 1 || $quantity > self::MAX_QUANTITY) {
                throw new PurchasingException($product->name.': enter a quantity from 1 to '.number_format(self::MAX_QUANTITY).'.');
            }
            if ($cost < 0 || $cost > self::MAX_UNIT_COST) {
                throw new PurchasingException($product->name.': enter what one unit costs.');
            }
            $key = $product->id.'-'.($variant->id ?? 0).'-'.$cost;
            if (isset($rows[$key])) {
                $rows[$key]['quantity'] = min(self::MAX_QUANTITY, $rows[$key]['quantity'] + $quantity);

                continue;
            }
            $rows[$key] = [
                'product_id' => $product->id,
                'product_variant_id' => $variant?->id,
                'name' => $product->name,
                'variant_title' => $variant?->title,
                'sku' => ($variant?->sku ?: $product->sku) ?: null,
                'quantity' => $quantity,
                'unit_cost' => $cost,
            ];
        }

        return array_values($rows);
    }

    /** New cost price: the average of what was there and what came in. Stock below zero counts as none. */
    private function averageCost(Product|ProductVariant $target, int $stockBefore, int $units, int $unitCost): void
    {
        $before = max(0, $stockBefore);
        $old = $target->cost_price;
        $cost = $old === null || $before === 0
            ? $unitCost
            : (int) round(($before * $old + $units * $unitCost) / ($before + $units));
        $target->newQuery()->whereKey($target->getKey())->update(['cost_price' => $cost]);
        $target->cost_price = $cost;
    }
}
