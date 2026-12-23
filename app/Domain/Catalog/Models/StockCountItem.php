<?php

namespace App\Domain\Catalog\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One product (or variation) on a count sheet.
 *
 * @property int $id
 * @property int $stock_count_id
 * @property int|null $product_id
 * @property int|null $product_variant_id
 * @property string $name
 * @property string|null $variant_title
 * @property string|null $sku
 * @property int|null $counted null = not counted yet
 * @property int|null $expected stock in the system when it was counted
 * @property int|null $movement_mark
 * @property int|null $unit_cost poisha
 * @property int|null $applied_change
 * @property int|null $counted_by
 * @property Carbon|null $counted_at
 */
class StockCountItem extends Model
{
    protected $fillable = [
        'stock_count_id', 'product_id', 'product_variant_id', 'name', 'variant_title', 'sku', 'counted', 'expected',
        'movement_mark', 'unit_cost', 'applied_change', 'counted_by', 'counted_at',
    ];

    protected function casts(): array
    {
        return [
            'counted' => 'integer', 'expected' => 'integer', 'movement_mark' => 'integer', 'unit_cost' => 'integer',
            'applied_change' => 'integer', 'counted_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<ProductVariant, $this> */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    /** @return BelongsTo<User, $this> */
    public function counter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'counted_by');
    }

    /** @param Builder<StockCountItem> $query */
    public function scopeDifferent(Builder $query): void
    {
        $query->whereNotNull('counted')->whereColumn('counted', '!=', 'expected');
    }

    /** Units more (+) or fewer (−) on the shelf than the system said. Null until it is counted. */
    public function difference(): ?int
    {
        return $this->counted === null ? null : $this->counted - (int) $this->expected;
    }

    public function label(): string
    {
        return $this->name.($this->variant_title ? ' — '.$this->variant_title : '');
    }
}
