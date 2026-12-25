<?php

namespace App\Domain\Content;

use Illuminate\Contracts\View\Factory as ViewFactory;
use Throwable;

/**
 * The home page as a list of ready-made sections the owner can reorder, switch off and
 * lightly configure (Settings → Storefront). Only the order and a few options are stored
 * (small setting rows, cached with all settings); each section is an existing Blade
 * partial, so visitors get the same page weight as before.
 *
 * Saved values are never trusted as-is: unknown keys are dropped, missing sections come
 * back at their default spot (e.g. a section added by an update), and a section that
 * fails to render is left out (and logged) instead of breaking the page.
 */
final class HomeLayout
{
    /**
     * Sections in their default order.
     * toggle: the on/off setting (storefront.<toggle>, default on). title: default heading
     * (null = none to edit). counts: allowed "how many products" choices, count: default.
     *
     * @var array<string, array{label: string, help: string, toggle: string, title?: string, counts?: list<int>, count?: int}>
     */
    public const SECTIONS = [
        'hero' => ['label' => 'Banner slider', 'help' => 'Your top-slider banners (Marketing → Banners), or the headline below when there are none.', 'toggle' => 'home_slider'],
        'categories' => ['label' => 'Categories', 'help' => 'Round category pictures.', 'toggle' => 'home_categories', 'title' => 'Featured Categories'],
        'window' => ['label' => 'Shop window', 'help' => 'The headline and products on a shelf, in tabs (choose them under “Shop window” below).', 'toggle' => 'window_on'],
        'best_sellers' => ['label' => 'Best sellers', 'help' => 'Your best-selling products as wide cards.', 'toggle' => 'home_best_sellers', 'title' => 'Top Selling Products', 'counts' => [2, 4, 6, 8], 'count' => 4],
        'assistant' => ['label' => 'Shopping assistant', 'help' => 'The "help me choose" box (only shows when it is set up).', 'toggle' => 'home_assistant'],
        'category_rows' => ['label' => 'Category rows', 'help' => 'One row of products for each category marked “Show on home page”.', 'toggle' => 'home_category_rows'],
        'wide_banner' => ['label' => 'Wide banner', 'help' => 'Your middle banner (Marketing → Banners, “Home middle”).', 'toggle' => 'home_wide_banner'],
        'all_products' => ['label' => 'All products', 'help' => 'A grid of products with “Load more”.', 'toggle' => 'home_all_products', 'title' => 'All Products', 'counts' => [10, 20, 30, 40], 'count' => 20],
        'reviews' => ['label' => 'Customer reviews', 'help' => 'Good reviews from your customers.', 'toggle' => 'home_reviews'],
    ];

    public const TITLE_MAX = 60;

    /** @return list<string> section keys in the order the owner chose (always every section once) */
    public static function order(): array
    {
        return self::sanitizeOrder(settings('storefront.home_order'));
    }

    /**
     * Known keys only, each once, in the given order; sections missing from the list are put
     * back right after the section that comes before them by default. The owner's own sections
     * (HomeBlocks) may stand anywhere; new ones go last.
     *
     * @param  list<string>|null  $own  keys of the own sections (null = the saved ones)
     * @return list<string>
     */
    public static function sanitizeOrder(mixed $raw, ?array $own = null): array
    {
        $own ??= array_keys(HomeBlocks::all());
        $keys = array_keys(self::SECTIONS);
        $order = [];
        foreach (is_array($raw) ? $raw : [] as $key) {
            if (is_string($key) && (isset(self::SECTIONS[$key]) || in_array($key, $own, true)) && ! in_array($key, $order, true)) {
                $order[] = $key;
            }
        }
        foreach ($keys as $i => $key) {
            if (in_array($key, $order, true)) {
                continue;
            }
            $at = 0;
            for ($j = $i - 1; $j >= 0; $j--) {
                $pos = array_search($keys[$j], $order, true);
                if ($pos !== false) {
                    $at = $pos + 1;
                    break;
                }
            }
            array_splice($order, $at, 0, [$key]);
        }

        return [...$order, ...array_values(array_diff($own, $order))];
    }

    public static function on(string $key): bool
    {
        if (HomeBlocks::isKey($key)) {
            return HomeBlocks::all()[$key]['on'] ?? false;
        }

        return isset(self::SECTIONS[$key]) && (bool) settings('storefront.'.self::SECTIONS[$key]['toggle'], true);
    }

    /** The heading shown on the shop: the owner's own words, else the default (translated). */
    public static function title(string $key): string
    {
        $custom = self::titles()[$key] ?? '';

        return $custom !== '' ? $custom : __(self::SECTIONS[$key]['title'] ?? '');
    }

    /** @return array<string, string> custom headings by section (only sections that have one) */
    public static function titles(): array
    {
        return self::sanitizeTitles(settings('storefront.home_titles'));
    }

    /** @return array<string, string> */
    public static function sanitizeTitles(mixed $raw): array
    {
        $out = [];
        foreach (self::SECTIONS as $key => $def) {
            if (isset($def['title']) && is_array($raw) && is_string($raw[$key] ?? null)) {
                $title = trim(strip_tags($raw[$key]));
                if ($title !== '') {
                    $out[$key] = mb_substr($title, 0, self::TITLE_MAX);
                }
            }
        }

        return $out;
    }

    /** How many products the section shows (one of its allowed choices). */
    public static function count(string $key): int
    {
        return self::counts()[$key] ?? (self::SECTIONS[$key]['count'] ?? 0);
    }

    /** @return array<string, int> */
    public static function counts(): array
    {
        return self::sanitizeCounts(settings('storefront.home_counts'));
    }

    /** @return array<string, int> every section with a count, set to an allowed value */
    public static function sanitizeCounts(mixed $raw): array
    {
        $out = [];
        foreach (self::SECTIONS as $key => $def) {
            if (isset($def['counts'])) {
                $n = is_array($raw) && is_numeric($raw[$key] ?? null) ? (int) $raw[$key] : $def['count'];
                $out[$key] = in_array($n, $def['counts'], true) ? $n : $def['count'];
            }
        }

        return $out;
    }

    /**
     * One section's HTML. A section that throws is logged and left out, so the rest of the
     * home page still opens (tests see the error).
     *
     * @param  array<string, mixed>  $data
     */
    public static function render(string $key, array $data): string
    {
        $own = HomeBlocks::isKey($key) ? (HomeBlocks::all()[$key] ?? null) : null;
        if (! isset(self::SECTIONS[$key]) && ! $own) {
            return '';
        }
        try {
            return app(ViewFactory::class)->make($own ? 'storefront.home.own' : 'storefront.home.'.str_replace('_', '-', $key), $own ? ['key' => $key, 'block' => $own] + $data : $data)->render();
        } catch (Throwable $e) {
            if (app()->runningUnitTests()) {
                throw $e;
            }
            report($e);

            return '';
        }
    }
}
