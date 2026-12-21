<?php

namespace App\Domain\Landing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * A campaign page at /landing/{slug}, typically used for Facebook ads.
 *
 * settings keys: free_delivery (bool), coupon_code (auto-applied), countdown_ends_at,
 *                button_text, show_header_nav (bool), accent (hex), preorder_mode,
 *                preorder_advance_percent, tracking ("shop" | "off")
 *
 * @property int $id
 * @property string $title
 * @property string $slug
 * @property string $status
 * @property array<string, mixed>|null $settings
 * @property string|null $seo_title
 * @property string|null $seo_description
 * @property string|null $og_image_path
 * @property int $views
 * @property Carbon|null $starts_at
 * @property Carbon|null $ends_at
 * @property-read LandingPageDesign|null $design
 */
class LandingPage extends Model
{
    protected $fillable = ['title', 'slug', 'status', 'settings', 'seo_title', 'seo_description', 'og_image_path', 'starts_at', 'ends_at'];

    protected function casts(): array
    {
        return ['settings' => 'array', 'starts_at' => 'datetime', 'ends_at' => 'datetime', 'views' => 'integer'];
    }

    /** @return HasMany<LandingPageSection, $this> */
    public function sections(): HasMany
    {
        return $this->hasMany(LandingPageSection::class)->orderBy('position')->orderBy('id');
    }

    /** @return HasMany<LandingPageProduct, $this> */
    public function products(): HasMany
    {
        return $this->hasMany(LandingPageProduct::class)->orderBy('position')->orderBy('id');
    }

    /** The owner's own design, when the page is drawn from an HTML file instead of blocks. @return HasOne<LandingPageDesign, $this> */
    public function design(): HasOne
    {
        return $this->hasOne(LandingPageDesign::class);
    }

    /** Drawn from the owner's own design (a checked file exists) instead of blocks. */
    public function usesOwnDesign(): bool
    {
        return (bool) $this->design?->isReady();
    }

    public function isLive(): bool
    {
        return $this->status === 'active'
            && ($this->starts_at === null || $this->starts_at->isPast())
            && ($this->ends_at === null || $this->ends_at->isFuture());
    }

    public function setting(string $key, mixed $default = null): mixed
    {
        return $this->settings[$key] ?? $default;
    }

    /**
     * Per-page tracking choice: "shop" (default, the shop's pixels) or "off"
     * (no pixels on this page and no Purchase event for its orders).
     */
    public function trackingEnabled(): bool
    {
        return $this->setting('tracking', 'shop') !== 'off';
    }

    public function url(): string
    {
        return route('landing.show', $this->slug);
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }
}
