<?php

namespace App\Domain\Purchasing\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Someone the shop buys stock from.
 *
 * @property int $id
 * @property string $name
 * @property string|null $phone
 * @property string|null $address
 * @property string|null $note
 * @property bool $is_active
 * @property Carbon $created_at
 */
class Supplier extends Model
{
    protected $fillable = ['name', 'phone', 'address', 'note', 'is_active'];

    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return HasMany<Purchase, $this> */
    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class);
    }

    /** @return HasMany<SupplierPayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(SupplierPayment::class);
    }

    /**
     * Adds `received_sum` (poisha owed for goods that came in) and `paid_sum` (poisha paid).
     *
     * @param  Builder<Supplier>  $query
     * @return Builder<Supplier>
     */
    public function scopeWithBalance(Builder $query): Builder
    {
        return $query->withSum('purchases as received_sum', 'received_value')->withSum('payments as paid_sum', 'amount');
    }

    /** Poisha still owed (negative when paid ahead). Needs withBalance(), or loads the sums. */
    public function owed(): int
    {
        $received = array_key_exists('received_sum', $this->attributes) ? $this->attributes['received_sum'] : $this->purchases()->sum('received_value');
        $paid = array_key_exists('paid_sum', $this->attributes) ? $this->attributes['paid_sum'] : $this->payments()->sum('amount');

        return (int) $received - (int) $paid;
    }
}
