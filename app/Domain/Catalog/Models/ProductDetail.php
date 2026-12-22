<?php

namespace App\Domain\Catalog\Models;

use App\Domain\Catalog\Enums\DetailKind;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * A fact the shop owner defines once ("Age", "Material", "RAM") and fills in per product.
 * Shown on the product page and, when is_filter is on, used to filter product lists.
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property DetailKind $kind
 * @property string|null $unit
 * @property bool $multiple lists only: several answers (Skin type) or one (Fabric)
 * @property bool $is_filter
 * @property bool $required a product it is asked on cannot be saved without it
 * @property string|null $hint shown to staff under the box on the product form
 * @property string|null $group heading on the product page, e.g. "Display"
 * @property int $position
 */
class ProductDetail extends Model
{
    /** Keeps the product form and the filter list usable. */
    public const MAX = 60;

    public const MAX_CHOICES = 60;

    protected $fillable = ['name', 'slug', 'kind', 'unit', 'multiple', 'is_filter', 'required', 'hint', 'group', 'position'];

    protected function casts(): array
    {
        return ['kind' => DetailKind::class, 'multiple' => 'boolean', 'is_filter' => 'boolean', 'required' => 'boolean', 'position' => 'integer'];
    }

    /** @return HasMany<ProductDetailChoice, $this> */
    public function choices(): HasMany
    {
        return $this->hasMany(ProductDetailChoice::class)->orderBy('position')->orderBy('id');
    }

    /** @return BelongsToMany<Category, $this> */
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class);
    }

    /** @return HasMany<ProductDetailValue, $this> */
    public function values(): HasMany
    {
        return $this->hasMany(ProductDetailValue::class);
    }

    /** @param Builder<ProductDetail> $query */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('position')->orderBy('id');
    }

    /**
     * Is this detail asked for on a product in these categories? A detail of a main category
     * also applies to its sub-categories.
     *
     * @param  list<int>  $categoryIds
     * @param  Collection<int, int|null>  $parentOf  category id => parent id
     */
    public function appliesTo(array $categoryIds, Collection $parentOf): bool
    {
        if ($this->categories->isEmpty()) {
            return true;
        }
        $own = $this->categories->pluck('id')->all();
        foreach ($categoryIds as $id) {
            for ($seen = []; $id && ! isset($seen[$id]); $id = $parentOf[$id] ?? null) {
                if (in_array($id, $own, true)) {
                    return true;
                }
                $seen[$id] = true;
            }
        }

        return false;
    }
}
