<?php

namespace App\Domain\Content\Models;

use App\Domain\Content\ShopMenu;
use App\Domain\Support\HtmlSanitizer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * An information page (About, Privacy, Terms…). Body is sanitised HTML.
 *
 * @property int $id
 * @property string $title
 * @property string $slug
 * @property string|null $body
 * @property string|null $footer_group
 * @property bool $is_published
 */
class Page extends Model
{
    public const FOOTER_GROUPS = ['help' => 'Help', 'policies' => 'Policies'];

    public const FOOTER_CACHE_KEY = 'storefront.footer-pages';

    protected $fillable = ['title', 'slug', 'body', 'seo_title', 'seo_description', 'footer_group', 'position', 'is_published'];

    protected function casts(): array
    {
        return ['is_published' => 'boolean'];
    }

    protected static function booted(): void
    {
        $forget = function (): void {
            Cache::forget(self::FOOTER_CACHE_KEY);
            ShopMenu::forget();
        };
        static::saved($forget);
        static::deleted($forget);
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true);
    }

    /**
     * Body with shop details filled in: {shop_name}, {phone}, {email}, {address}.
     * Values are escaped; the body itself was sanitised when saved.
     */
    public function renderedBody(): string
    {
        // Cleaned again after filling in, so a shop detail placed inside a link
        // (href="{address}") cannot turn into a script link.
        return (string) HtmlSanitizer::clean(strtr((string) $this->body, [
            '{shop_name}' => e((string) settings('business.name', config('app.name'))),
            '{phone}' => e((string) settings('business.phone', '')),
            '{email}' => e((string) settings('business.email', '')),
            '{address}' => e((string) settings('business.address', '')),
        ]));
    }

    public function url(): string
    {
        return route('pages.show', $this->slug);
    }

    /** Footer links grouped by footer_group, cached as plain arrays. @return array<string, list<array{title: string, slug: string}>> */
    public static function footerLinks(): array
    {
        return Cache::remember(self::FOOTER_CACHE_KEY, 600, fn () => self::query()->published()->whereNotNull('footer_group')
            ->orderBy('position')->orderBy('id')->get(['title', 'slug', 'footer_group'])
            ->groupBy('footer_group')->map(fn ($g) => $g->map(fn ($p) => ['title' => $p->title, 'slug' => $p->slug])->values()->all())->all());
    }
}
