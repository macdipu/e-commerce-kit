<?php

namespace App\Domain\Catalog\Models;

use App\Domain\Branches\Models\Branch;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One count of the goods on the shelves (App\Domain\Catalog\Services\StockCounting).
 *
 * @property int $id
 * @property string $number
 * @property string $scope
 * @property string $status
 * @property string|null $note
 * @property int|null $user_id
 * @property int|null $branch_id empty = main branch
 * @property int|null $closed_by
 * @property Carbon|null $closed_at
 * @property Carbon $created_at
 */
class StockCount extends Model
{
    public const STATUSES = ['open' => 'Counting', 'applied' => 'Stock corrected', 'cancelled' => 'Cancelled'];

    protected $attributes = ['status' => 'open'];

    protected $fillable = ['number', 'scope', 'status', 'note', 'user_id', 'closed_by', 'closed_at', 'branch_id'];

    protected function casts(): array
    {
        return ['closed_at' => 'datetime'];
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return HasMany<StockCountItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(StockCountItem::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}
