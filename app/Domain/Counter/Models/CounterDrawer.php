<?php

namespace App\Domain\Counter\Models;

use App\Domain\Branches\Models\Branch;
use App\Domain\Orders\Models\Order;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A cashier's cash drawer from opening to closing (App\Domain\Counter\CashDrawer).
 *
 * @property int $id
 * @property int $user_id
 * @property bool|null $is_open true while open, null once closed
 * @property Carbon $opened_at
 * @property int $opening_cash poisha
 * @property Carbon|null $closed_at
 * @property int|null $closed_by
 * @property int|null $expected_cash poisha, set when closed
 * @property int|null $counted_cash poisha, set when closed
 * @property string|null $note
 * @property int|null $branch_id empty = main branch
 */
class CounterDrawer extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'is_open' => 'boolean',
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
            'opening_cash' => 'integer',
            'expected_cash' => 'integer',
            'counted_cash' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return HasMany<Order, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'counter_drawer_id');
    }

    public function isOpen(): bool
    {
        return $this->closed_at === null;
    }

    /** Counted minus expected (poisha): below zero is cash missing. Null while open. */
    public function difference(): ?int
    {
        return $this->counted_cash === null || $this->expected_cash === null ? null : $this->counted_cash - $this->expected_cash;
    }
}
