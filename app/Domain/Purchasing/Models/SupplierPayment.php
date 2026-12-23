<?php

namespace App\Domain\Purchasing\Models;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Money the shop paid a supplier, for one purchase or towards what it owes.
 *
 * @property int $id
 * @property int $supplier_id
 * @property int|null $purchase_id
 * @property int $amount poisha
 * @property string $method
 * @property Carbon $paid_on
 * @property string|null $reference
 * @property string|null $note
 * @property int|null $user_id
 */
class SupplierPayment extends Model
{
    public const METHODS = ['cash' => 'Cash', 'bank' => 'Bank', 'bkash' => 'bKash', 'nagad' => 'Nagad', 'other' => 'Other'];

    protected $fillable = ['supplier_id', 'purchase_id', 'amount', 'method', 'paid_on', 'reference', 'note', 'user_id'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'paid_on' => 'date'];
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** @return BelongsTo<Purchase, $this> */
    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function methodLabel(): string
    {
        return self::METHODS[$this->method] ?? $this->method;
    }
}
