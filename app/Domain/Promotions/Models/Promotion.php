<?php

namespace App\Domain\Promotions\Models;

use App\Domain\Landing\Models\LandingPage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * A dynamic bundle / package offer applied automatically.
 *
 * type = combo_price — buy all listed items together for a fixed price:
 *   rule = {"items": [{"product_id": 1, "variant_id": null, "quantity": 1}, …], "price": 160000}
 *   Each complete set in the cart is charged `price` instead of the normal sum.
 *
 * type = quantity_tier — buy more, save more:
 *   rule = {"product_ids": [1, 2] (empty = every product), "tiers": [{"min_qty": 2, "percent_bp": 500}, …]}
 *   The highest tier reached gives percent_bp (basis points, 500 = 5%) off the eligible items.
 *
 * Optional landing_page_id: the offer only applies to orders from that landing page.
 * show_on_product_pages: a combo is offered on the product pages of its products
 * ("Bought together"). Prices shown there are display only; the cart recomputes them.
 *
 * @property int $id
 * @property string $name
 * @property string $type
 * @property array<string, mixed> $rule
 * @property int|null $landing_page_id
 * @property Carbon|null $starts_at
 * @property Carbon|null $ends_at
 * @property bool $is_active
 * @property bool $show_on_product_pages
 * @property int $priority
 */
class Promotion extends Model
{
    public const TYPES = ['combo_price', 'quantity_tier'];

    protected $fillable = ['name', 'type', 'rule', 'landing_page_id', 'starts_at', 'ends_at', 'is_active', 'show_on_product_pages', 'priority'];

    protected function casts(): array
    {
        return ['rule' => 'array', 'is_active' => 'boolean', 'show_on_product_pages' => 'boolean', 'starts_at' => 'datetime', 'ends_at' => 'datetime', 'priority' => 'integer'];
    }

    /** @param Builder<Promotion> $query */
    public function scopeRunning(Builder $query): void
    {
        $query->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', now()));
    }

    /**
     * Running combo offers to show on this product's page (never landing-only ones).
     *
     * @return Collection<int, Promotion>
     */
    public static function forProductPage(int $productId): Collection
    {
        return self::query()->running()->where('type', 'combo_price')->where('show_on_product_pages', true)
            ->whereNull('landing_page_id')->orderByDesc('priority')->orderBy('id')->limit(50)->get()
            ->filter(fn (Promotion $p) => collect((array) ($p->rule['items'] ?? []))->contains(fn ($i) => (int) ($i['product_id'] ?? 0) === $productId))
            ->take(3)->values();
    }

    /** off | scheduled | ended | active — for admin lists. */
    public function state(): string
    {
        return match (true) {
            ! $this->is_active => 'off',
            $this->starts_at !== null && $this->starts_at->isFuture() => 'scheduled',
            $this->ends_at !== null && $this->ends_at->isPast() => 'ended',
            default => 'active',
        };
    }

    /** @return BelongsTo<LandingPage, $this> */
    public function landingPage(): BelongsTo
    {
        return $this->belongsTo(LandingPage::class);
    }
}
