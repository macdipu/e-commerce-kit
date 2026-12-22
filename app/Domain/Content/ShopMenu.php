<?php

namespace App\Domain\Content;

use App\Domain\Catalog\Models\Category;
use App\Domain\Content\Models\Page;
use Illuminate\Support\Facades\Cache;

/**
 * The shop's top menu. Until the owner makes one (Settings → Top menu) it is "Offer Zone" and the
 * main categories, and new categories join by themselves. A deleted or hidden category or page
 * leaves the menu by itself too.
 *
 * Saved as a small list: [['kind' => 'category', 'ref' => 5, 'label' => null], …].
 */
final class ShopMenu
{
    public const KEY = 'storefront.menu';

    public const CACHE_KEY = 'storefront.own-menu';

    public const MAX = 12;

    public const LABEL_MAX = 40;

    public const KINDS = ['category' => 'Category', 'page' => 'Page', 'shop' => 'All products', 'offers' => 'Offers', 'link' => 'Any link'];

    public static function isOwn(): bool
    {
        return self::sanitize(settings(self::KEY)) !== [];
    }

    /**
     * @param  iterable<object{name: string, slug: string, children?: array<int, array{name: string, slug: string}>}>  $categories  the usual menu
     * @return list<array{name: string, url: string, slug: string|null, children: list<array{name: string, url: string}>}>
     */
    public static function items(iterable $categories): array
    {
        $own = self::sanitize(settings(self::KEY));
        if ($own === []) {
            $rows = [['kind' => 'offers', 'name' => null, 'slug' => null, 'children' => []]];
            foreach ($categories as $c) {
                $rows[] = ['kind' => 'category', 'name' => $c->name, 'slug' => $c->slug, 'children' => $c->children ?? []];
            }
        } else {
            $rows = Cache::remember(self::CACHE_KEY, 600, fn () => self::load($own));
        }

        // Links and built-in names are made now, so they follow the visitor's language and address.
        return array_map(fn (array $r) => [
            'name' => $r['name'] ?? ($r['kind'] === 'offers' ? __('Offer Zone') : __('All Products')),
            'url' => match ($r['kind']) {
                'category' => route('categories.show', $r['slug']),
                'page' => route('pages.show', $r['slug']),
                'shop' => route('shop'),
                'offers' => route('shop', ['offers' => 1]),
                default => $r['slug'],
            },
            'slug' => $r['kind'] === 'category' ? $r['slug'] : null,
            'children' => array_map(fn (array $k) => ['name' => $k['name'], 'url' => route('categories.show', $k['slug'])], $r['children']),
        ], $rows);
    }

    /**
     * @param  list<array{kind: string, ref: int|string|null, label: string|null}>  $own
     * @return list<array{kind: string, name: string|null, slug: string|null, children: list<array{name: string, slug: string}>}>
     */
    private static function load(array $own): array
    {
        $ids = fn (string $kind) => array_column(array_filter($own, fn ($i) => $i['kind'] === $kind), 'ref');
        $categories = Category::query()->active()->whereIn('id', $ids('category'))
            ->with(['children' => fn ($q) => $q->where('is_active', true)->orderBy('position')->select(['id', 'parent_id', 'name', 'slug'])])
            ->get(['id', 'name', 'slug'])->keyBy('id');
        $pages = Page::query()->published()->whereIn('id', $ids('page'))->get(['id', 'title', 'slug'])->keyBy('id');

        $rows = [];
        foreach ($own as $item) {
            $row = match ($item['kind']) {
                'category' => ($c = $categories->get($item['ref'])) ? ['name' => $c->name, 'slug' => $c->slug,
                    'children' => $c->children->map(fn ($k) => ['name' => $k->name, 'slug' => $k->slug])->values()->all()] : null,
                'page' => ($p = $pages->get($item['ref'])) ? ['name' => $p->title, 'slug' => $p->slug, 'children' => []] : null,
                'link' => ['name' => $item['label'], 'slug' => (string) $item['ref'], 'children' => []],
                default => ['name' => null, 'slug' => null, 'children' => []],
            };
            if ($row) {
                $rows[] = ['kind' => $item['kind'], 'name' => $item['label'] ?? $row['name']] + $row;
            }
        }

        return $rows;
    }

    /** @return list<array{kind: string, ref: int|string|null, label: string|null}> only usable items, whatever was saved or sent */
    public static function sanitize(mixed $raw): array
    {
        $out = [];
        foreach (is_array($raw) ? $raw : [] as $item) {
            $kind = is_array($item) ? ($item['kind'] ?? null) : null;
            if (! is_string($kind) || ! isset(self::KINDS[$kind])) {
                continue;
            }
            $label = is_string($item['label'] ?? null) ? mb_substr(trim(strip_tags($item['label'])), 0, self::LABEL_MAX) : '';
            $ref = match ($kind) {
                'category', 'page' => is_numeric($item['ref'] ?? null) ? (int) $item['ref'] : null,
                'link' => ShopLink::clean($item['ref'] ?? null),
                default => null,
            };
            if ((in_array($kind, ['category', 'page', 'link'], true) && ! $ref) || ($kind === 'link' && $label === '')) {
                continue;
            }
            $out[] = ['kind' => $kind, 'ref' => $ref, 'label' => $label !== '' ? $label : null];
        }

        return array_slice($out, 0, self::MAX);
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
