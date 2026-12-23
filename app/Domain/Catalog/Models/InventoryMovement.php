<?php

namespace App\Domain\Catalog\Models;

use App\Domain\Branches\Models\Branch;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * Append-only stock ledger. Every stock change writes exactly one row.
 *
 * @property int $id
 * @property int $product_id
 * @property int|null $product_variant_id
 * @property string|null $variant_title kept when the variation is removed later
 * @property int $change
 * @property int $balance_after
 * @property string $reason
 * @property int|null $user_id
 * @property string|null $note
 * @property int|null $branch_id empty = main branch
 * @property Carbon $created_at
 */
class InventoryMovement extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'product_id', 'product_variant_id', 'variant_title', 'change', 'balance_after', 'reason',
        'reference_type', 'reference_id', 'user_id', 'note', 'branch_id',
    ];

    /** Why the stock changed, in plain words. */
    public const REASONS = [
        'order' => 'Sold', 'cancel' => 'Order cancelled', 'return' => 'Came back', 'damaged' => 'Damaged',
        'restock' => 'New stock', 'correction' => 'Count corrected', 'manual' => 'Changed by hand', 'transfer' => 'Moved between branches',
    ];

    protected function casts(): array
    {
        return ['change' => 'integer', 'balance_after' => 'integer', 'created_at' => 'datetime'];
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

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return MorphTo<Model, $this> */
    public function reference(): MorphTo
    {
        return $this->morphTo();
    }
}
