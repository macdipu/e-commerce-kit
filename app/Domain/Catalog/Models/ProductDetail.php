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
 * @property array{columns: list<string>, rows: list<list<string>>, note?: string|null}|null $standard_table tables only: the standard table
 * @property bool $near_sizes tables only: shown as a "Size chart" button beside the size choice
 * @property int $position
 */
class ProductDetail extends Model
{
    /** Keeps the product form and the filter list usable. */
    public const MAX = 60;

    public const MAX_CHOICES = 60;

    public const MAX_COLUMNS = 8;

    public const MAX_ROWS = 30;

    protected $fillable = ['name', 'slug', 'kind', 'unit', 'multiple', 'is_filter', 'required', 'hint', 'group', 'standard_table', 'near_sizes', 'position'];

    protected function casts(): array
    {
        return ['kind' => DetailKind::class, 'multiple' => 'boolean', 'is_filter' => 'boolean', 'required' => 'boolean', 'standard_table' => 'json:unicode', 'near_sizes' => 'boolean', 'position' => 'integer'];
    }

    /**
     * A table as it may be saved: headings trimmed, every row as wide as the headings, empty rows dropped.
     * Null when it has no headings or no rows.
     *
     * @return array{columns: list<string>, rows: list<list<string>>, note: string|null}|null
     */
    public static function cleanTable(mixed $table): ?array
    {
        if (! is_array($table) || ! is_array($table['columns'] ?? null) || ! is_array($table['rows'] ?? null)) {
            return null;
        }
        $columns = array_map(fn ($c) => mb_substr(trim(is_scalar($c) ? (string) $c : ''), 0, 40), array_slice(array_values($table['columns']), 0, self::MAX_COLUMNS));
        $width = count($columns);
        $rows = [];
        foreach (array_slice(array_values($table['rows']), 0, self::MAX_ROWS) as $row) {
            $row = array_map(fn (int $c) => mb_substr(trim(is_array($row) && is_scalar($row[$c] ?? null) ? (string) $row[$c] : ''), 0, 40), $width ? range(0, $width - 1) : []);
            if (implode('', $row) !== '') {
                $rows[] = $row;
            }
        }
        $note = trim(is_scalar($table['note'] ?? null) ? (string) $table['note'] : '');

        return $width === 0 || $rows === [] ? null : ['columns' => $columns, 'rows' => $rows, 'note' => $note === '' ? null : mb_substr($note, 0, 500)];
    }

    /** Are there values in it, besides the first column? Nutrition facts with only "Energy, Protein…" are not shown yet. */
    public static function tableFilledIn(?array $table): bool
    {
        return $table !== null && collect($table['rows'] ?? [])->contains(fn ($row) => count((array) $row) === 1 || implode('', array_slice((array) $row, 1)) !== '');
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
