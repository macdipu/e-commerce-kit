<?php

namespace App\Domain\Returns\Models;

use App\Domain\Orders\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * A customer asks to cancel an order, or to return or exchange items of it. Changed only by CustomerRequests.
 *
 * @property int $id
 * @property int $order_id
 * @property string $type cancel | return | exchange
 * @property string $status waiting | approved (goods still to come) | refused | done | withdrawn
 * @property string $reason
 * @property string|null $details
 * @property list<array{thumb: string, large: string}>|null $photos
 * @property string|null $reply
 * @property int|null $decided_by
 * @property Carbon|null $decided_at
 * @property Carbon $created_at
 */
class CustomerRequest extends Model
{
    public const TYPES = ['cancel' => 'Cancel', 'return' => 'Return', 'exchange' => 'Exchange'];

    public const STATUSES = ['waiting' => 'Waiting for you', 'approved' => 'Goods on the way back', 'refused' => 'Refused', 'done' => 'Done', 'withdrawn' => 'Taken back by the customer'];

    /** Not finished yet. */
    public const OPEN = ['waiting', 'approved'];

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['photos' => 'array', 'decided_at' => 'datetime'];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return HasMany<CustomerRequestItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(CustomerRequestItem::class);
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function chipClass(): string
    {
        return 'chip '.(['waiting' => 'c-pending', 'approved' => 'c-shipped', 'refused' => 'c-cancelled', 'done' => 'c-delivered'][$this->status] ?? 'c-draft');
    }

    /** The request in the customer's words (translated). */
    public function customerTitle(): string
    {
        return match ($this->type) {
            'cancel' => __('Cancel request'),
            'exchange' => __('Exchange request'),
            default => __('Return request'),
        };
    }

    public function customerStatus(): string
    {
        return match ($this->status) {
            'waiting' => __('Waiting for the shop to reply'),
            'approved' => __('Accepted. Please send the items back.'),
            'refused' => __('Not accepted'),
            'withdrawn' => __('You took this request back'),
            default => $this->type === 'cancel' ? __('Order cancelled') : __('Completed'),
        };
    }

    /** @return list<array{thumb: string, large: string}> */
    public function photoUrls(): array
    {
        $disk = Storage::disk(config('hellosquare.media_disk'));

        return array_map(fn (array $p) => ['thumb' => $disk->url($p['thumb']), 'large' => $disk->url($p['large'])], $this->photos ?? []);
    }
}
