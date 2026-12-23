<?php

namespace App\Domain\Purchasing\Models;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Stock bought from a supplier (App\Domain\Purchasing\Purchasing).
 *
 * @property int $id
 * @property string $number
 * @property int $supplier_id
 * @property string $status
 * @property Carbon $ordered_on
 * @property Carbon|null $expected_on
 * @property Carbon|null $received_at
 * @property int $total poisha, everything ordered
 * @property int $received_value poisha, what came in
 * @property string|null $note
 * @property int|null $user_id
 * @property Carbon $created_at
 */
class Purchase extends Model
{
    public const STATUSES = [
        'ordered' => 'Ordered',
        'partly_received' => 'Partly received',
        'received' => 'Received',
        'closed' => 'Closed short',
        'cancelled' => 'Cancelled',
    ];

    /** Goods can still come in. */
    public const OPEN = ['ordered', 'partly_received'];

    protected $attributes = ['status' => 'ordered', 'total' => 0, 'received_value' => 0];

    protected $fillable = ['number', 'supplier_id', 'status', 'ordered_on', 'expected_on', 'received_at', 'total', 'received_value', 'note', 'user_id'];

    protected function casts(): array
    {
        return [
            'ordered_on' => 'date', 'expected_on' => 'date', 'received_at' => 'datetime',
            'total' => 'integer', 'received_value' => 'integer',
        ];
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** @return HasMany<PurchaseItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(PurchaseItem::class)->orderBy('id');
    }

    /** @return HasMany<SupplierPayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(SupplierPayment::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }

    /** Items can still be changed: nothing has come in yet. */
    public function isEditable(): bool
    {
        return $this->status === 'ordered' && $this->received_value === 0;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}
