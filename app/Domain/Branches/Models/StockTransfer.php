<?php

namespace App\Domain\Branches\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Goods moved from one branch to another (App\Domain\Branches\StockTransfers).
 *
 * @property int $id
 * @property string $number
 * @property int $from_branch_id
 * @property int $to_branch_id
 * @property string|null $note
 * @property int|null $user_id
 * @property Carbon $created_at
 */
class StockTransfer extends Model
{
    protected $fillable = ['number', 'from_branch_id', 'to_branch_id', 'note', 'user_id'];

    /** @return HasMany<StockTransferItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(StockTransferItem::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function from(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'from_branch_id');
    }

    /** @return BelongsTo<Branch, $this> */
    public function to(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'to_branch_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
