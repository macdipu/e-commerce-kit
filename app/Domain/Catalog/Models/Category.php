<?php

namespace App\Domain\Catalog\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property int|null $parent_id
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property string|null $image_path
 * @property int $position
 * @property bool $is_active
 * @property bool $show_on_home
 * @property int|null $size_chart_id
 * @property string|null $seo_title
 * @property string|null $seo_description
 */
class Category extends Model
{
    protected $fillable = [
        'parent_id', 'name', 'slug', 'description', 'image_path', 'position',
        'is_active', 'show_on_home', 'seo_title', 'seo_description', 'size_chart_id',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'show_on_home' => 'boolean', 'position' => 'integer'];
    }

    /** @return BelongsTo<Category, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'parent_id');
    }

    /** @return HasMany<Category, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(Category::class, 'parent_id')->orderBy('position')->orderBy('name');
    }

    /** @return BelongsToMany<Product, $this> */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class);
    }

    /** @param Builder<Category> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** @param Builder<Category> $query */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('position')->orderBy('name');
    }

    public function imageUrl(): ?string
    {
        return $this->image_path ? Storage::disk(config('hellosquare.media_disk'))->url($this->image_path) : null;
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public const NAV_CACHE_KEY = 'storefront.nav-categories';

    protected static function booted(): void
    {
        // The storefront menu is cached; refresh it whenever a category changes.
        static::saved(fn () => cache()->forget(self::NAV_CACHE_KEY));
        static::deleted(fn () => cache()->forget(self::NAV_CACHE_KEY));
    }
}
