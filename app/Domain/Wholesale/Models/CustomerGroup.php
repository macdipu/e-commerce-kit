<?php

namespace App\Domain\Wholesale\Models;

use App\Domain\Customers\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Customers with their own prices, e.g. "Resellers": a percentage off everything, and fixed prices for some products.
 *
 * @property int $id
 * @property string $name
 * @property int $discount_bp 1000 = 10%
 */
class CustomerGroup extends Model
{
    protected $attributes = ['discount_bp' => 0];

    protected $fillable = ['name', 'discount_bp'];

    /** @var array<string, array<int, int>>|null "product:variation" => [from how many => price] */
    private ?array $list = null;

    protected function casts(): array
    {
        return ['discount_bp' => 'integer'];
    }

    /** @return HasMany<Customer, $this> */
    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    /** @return HasMany<GroupPrice, $this> */
    public function prices(): HasMany
    {
        return $this->hasMany(GroupPrice::class);
    }

    /**
     * Fixed prices of one product or variation. A price without a variation is for all variations that have none of
     * their own. Read once: a page can show a hundred products.
     *
     * @return array<int, int> from how many => price, fewest first
     */
    public function pricesOf(int $productId, ?int $variantId): array
    {
        if ($this->list === null) {
            $this->list = [];
            foreach ($this->prices()->toBase()->orderBy('min_quantity')->get(['product_id', 'product_variant_id', 'min_quantity', 'price']) as $p) {
                $this->list[$p->product_id.':'.(int) $p->product_variant_id][(int) $p->min_quantity] = (int) $p->price;
            }
        }

        return $this->list[$productId.':'.(int) $variantId] ?? $this->list[$productId.':0'] ?? [];
    }
}
