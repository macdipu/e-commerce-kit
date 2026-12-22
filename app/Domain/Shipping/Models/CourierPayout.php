<?php

namespace App\Domain\Shipping\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One transfer from a courier: the cash it collected, minus its charges.
 *
 * @property int $id
 * @property string $courier
 * @property string|null $reference
 * @property Carbon $paid_on
 * @property int $received_amount
 * @property string $status
 * @property string|null $note
 * @property Carbon|null $confirmed_at
 */
class CourierPayout extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['paid_on' => 'date', 'received_amount' => 'integer', 'confirmed_at' => 'datetime'];
    }

    /** @return HasMany<CourierPayoutLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(CourierPayoutLine::class);
    }

    /** @return BelongsTo<User, $this> */
    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    /** What the list says should arrive: cash minus charges (can be below zero). */
    public function listTotal(): int
    {
        return (int) $this->lines()->sum('collected') - (int) $this->lines()->sum('fee');
    }
}
