<?php

namespace App\Domain\Content\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Home page banner (hero slider or middle promo row).
 *
 * @property int $id
 * @property string $placement
 * @property string $image_path
 * @property array<string, string>|null $image_sizes
 * @property Carbon|null $starts_at
 * @property Carbon|null $ends_at
 */
class Banner extends Model
{
    public const PLACEMENTS = ['home_hero' => 'Home — top slider', 'home_side' => 'Home — offer next to the headline', 'home_middle' => 'Home — wide banner between sections'];

    public const SIZES = ['card' => 800, 'large' => 1600];

    protected $fillable = ['placement', 'title', 'subtitle', 'button_text', 'link', 'position', 'is_active', 'starts_at', 'ends_at'];

    protected function casts(): array
    {
        return ['image_sizes' => 'array', 'is_active' => 'boolean', 'starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    /** Active and inside its date window. */
    public function scopeLive(Builder $query, string $placement): Builder
    {
        return $query->where('placement', $placement)->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->orderBy('position')->orderBy('id');
    }

    public function url(string $size = 'large'): string
    {
        return Storage::disk(config('ecom.media_disk'))->url($this->image_sizes[$size] ?? $this->image_path);
    }

    public function srcset(): string
    {
        return collect(self::SIZES)->map(fn ($w, $name) => $this->url($name).' '.$w.'w')->implode(', ');
    }
}
