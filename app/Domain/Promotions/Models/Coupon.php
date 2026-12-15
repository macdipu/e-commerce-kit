<?php

namespace App\Domain\Promotions\Models;

use App\Domain\Landing\Models\LandingPage;
use App\Domain\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $code
 * @property string|null $description
 * @property string $type fixed | percent | free_delivery
 * @property int $value poisha (fixed) or basis points (percent: 1000 = 10%)
 * @property int $min_subtotal
 * @property int|null $max_discount
 * @property Carbon|null $starts_at
 * @property Carbon|null $ends_at
 * @property int|null $usage_limit
 * @property int|null $per_phone_limit
 * @property int $used_count
 * @property list<int>|null $product_ids
 * @property list<int>|null $category_ids
 * @property int|null $landing_page_id
 * @property bool $is_active
 */
class Coupon extends Model
{
    public const TYPES = ['fixed', 'percent', 'free_delivery'];

    protected $fillable = [
        'code', 'description', 'type', 'value', 'min_subtotal', 'max_discount', 'starts_at', 'ends_at',
        'usage_limit', 'per_phone_limit', 'product_ids', 'category_ids', 'landing_page_id', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'integer', 'min_subtotal' => 'integer', 'max_discount' => 'integer',
            'usage_limit' => 'integer', 'per_phone_limit' => 'integer', 'used_count' => 'integer',
            'product_ids' => 'array', 'category_ids' => 'array', 'is_active' => 'boolean',
            'starts_at' => 'datetime', 'ends_at' => 'datetime',
        ];
    }

    /** Coupon codes are stored upper-case; lookups are case-insensitive. */
    public static function normalizeCode(?string $code): string
    {
        return strtoupper(trim((string) $code));
    }

    /** @return BelongsTo<LandingPage, $this> */
    public function landingPage(): BelongsTo
    {
        return $this->belongsTo(LandingPage::class);
    }

    /** @return HasMany<CouponRedemption, $this> */
    public function redemptions(): HasMany
    {
        return $this->hasMany(CouponRedemption::class);
    }

    public function isScoped(): bool
    {
        return ! empty($this->product_ids) || ! empty($this->category_ids);
    }

    /** off | scheduled | ended | used_up | active — for admin lists (checkout uses the PricingEngine). */
    public function state(): string
    {
        return match (true) {
            ! $this->is_active => 'off',
            $this->starts_at !== null && $this->starts_at->isFuture() => 'scheduled',
            $this->ends_at !== null && $this->ends_at->isPast() => 'ended',
            $this->usage_limit !== null && $this->used_count >= $this->usage_limit => 'used_up',
            default => 'active',
        };
    }

    /** Codes customers can use right now (before the per-order checks). @param Builder<Coupon> $query */
    public function scopeUsableNow(Builder $query): void
    {
        $query->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->where(fn ($q) => $q->whereNull('usage_limit')->orWhereColumn('used_count', '<', 'usage_limit'));
    }

    public function describe(): string
    {
        return match ($this->type) {
            'percent' => rtrim(rtrim(number_format($this->value / 100, 2), '0'), '.').'% off',
            'free_delivery' => 'Free delivery',
            default => Money::format($this->value).' off',
        };
    }
}
