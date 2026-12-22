<?php

namespace App\Domain\ShopTypes;

use App\Domain\Catalog\Enums\DetailKind;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\ProductDetail;
use App\Domain\Catalog\Models\SizeChart;
use App\Domain\Content\ShopMenu;
use App\Domain\Settings\SettingsRepository;
use App\Domain\Support\Slugger;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Example lists for kinds of shops (database/shop-types/<key>.php). Owners make their own categories,
 * details and size charts; these only help. In Settings → Shop setup the owner ticks what to copy; the
 * demo shops copy a whole list. What the shop already has, matched by name, is never changed or repeated.
 *
 * File format:
 *   name, about      shown to the owner
 *   modules          module key => bool (Modules), for the demo shops
 *   categories       [name, children?: list of names, size_chart?: name of a chart below]
 *   details          [name, kind (DetailKind), unit?, choices?, multiple? (lists: several answers, default yes),
 *                    filter, categories?: names; none = every product]
 *   size_charts      [name, columns, rows, note]; measurements are left empty for the owner to fill in
 */
class ShopTypes
{
    /** In the order they are offered. */
    public const KEYS = ['toys', 'clothing', 'electronics', 'cosmetics', 'food', 'books'];

    public function __construct(private SettingsRepository $settings) {}

    /** @return array<string, array{name: string, about: string}> for the choice in Settings */
    public static function options(): array
    {
        $options = [];
        foreach (self::KEYS as $key) {
            $options[$key] = ['name' => self::definition($key)['name'], 'about' => self::definition($key)['about']];
        }

        return $options;
    }

    /** @return array<string, mixed> */
    public static function definition(string $key): array
    {
        if (! in_array($key, self::KEYS, true)) {
            throw new InvalidArgumentException('Unknown shop type.');
        }

        return require database_path("shop-types/{$key}.php");
    }

    /**
     * The examples this shop does not have yet (names). Changes nothing.
     *
     * @return array{categories: list<string>, details: list<string>, size_charts: list<string>}
     */
    public function preview(string $key): array
    {
        $type = self::definition($key);
        $names = collect($type['categories'])->flatMap(fn ($c) => [$c['name'], ...($c['children'] ?? [])]);
        $missing = fn (iterable $wanted, $have): array => collect($wanted)
            ->reject(fn ($n) => $have->contains(self::same($n)))->values()->all();

        return [
            'categories' => $missing($names, Category::query()->pluck('name')->map(self::same(...))),
            'details' => $missing(array_column($type['details'], 'name'), ProductDetail::query()->pluck('name')->map(self::same(...))),
            'size_charts' => $missing(array_column($type['size_charts'], 'name'), SizeChart::query()->pluck('name')->map(self::same(...))),
        ];
    }

    /**
     * Copy examples into the shop.
     *
     * @param  array{categories?: list<string>, details?: list<string>, size_charts?: list<string>}|null  $only  names to copy; null = the whole list
     * @return array{categories: int, details: int, size_charts: int} how many were added
     */
    public function apply(string $key, ?array $only = null): array
    {
        $type = self::definition($key);
        $wanted = fn (string $part, string $name): bool => $only === null || in_array($name, $only[$part] ?? [], true);

        $added = DB::transaction(function () use ($type, $wanted, $only) {
            $added = ['categories' => 0, 'details' => 0, 'size_charts' => 0];
            $firstCategories = ! Category::query()->exists();

            $charts = SizeChart::query()->get()->keyBy(fn (SizeChart $c) => self::same($c->name));
            foreach ($type['size_charts'] as $chart) {
                if ($wanted('size_charts', $chart['name']) && ! $charts->has(self::same($chart['name']))) {
                    $charts->put(self::same($chart['name']), SizeChart::query()->create(['note' => $chart['note'] ?: null] + $chart));
                    $added['size_charts']++;
                }
            }

            $categories = Category::query()->get()->keyBy(fn (Category $c) => self::same($c->name));
            $position = (int) Category::query()->max('position');
            $add = function (string $name, array $extra) use (&$categories, &$position, &$added): Category {
                if ($existing = $categories->get(self::same($name))) {
                    return $existing;
                }
                $category = Category::query()->create($extra + [
                    'name' => $name, 'slug' => Slugger::unique(Category::class, $name), 'position' => ++$position, 'is_active' => true,
                ]);
                $categories->put(self::same($name), $category);
                $added['categories']++;

                return $category;
            };
            foreach ($type['categories'] as $row) {
                $chart = isset($row['size_chart']) ? $charts->get(self::same($row['size_chart']))?->id : null;
                $main = $wanted('categories', $row['name'])
                    ? $add($row['name'], ['show_on_home' => true, 'size_chart_id' => $chart])
                    : $categories->get(self::same($row['name']));
                foreach (array_filter($row['children'] ?? [], fn ($child) => $wanted('categories', $child)) as $child) {
                    // Copied without its main category: it becomes a main category itself.
                    $add($child, ['show_on_home' => $main === null, 'parent_id' => $main?->id, 'size_chart_id' => $main === null ? $chart : null]);
                }
            }

            $have = ProductDetail::query()->pluck('name')->map(self::same(...));
            $position = (int) ProductDetail::query()->max('position');
            foreach ($type['details'] as $row) {
                if (! $wanted('details', $row['name']) || $have->contains(self::same($row['name'])) || $have->count() >= ProductDetail::MAX) {
                    continue;
                }
                $kind = DetailKind::from($row['kind']);
                $detail = ProductDetail::query()->create([
                    'name' => $row['name'], 'slug' => Slugger::unique(ProductDetail::class, $row['name']), 'kind' => $kind,
                    'unit' => $row['unit'] ?? null, 'multiple' => $row['multiple'] ?? true, 'is_filter' => $row['filter'] && $kind->canFilter(), 'position' => ++$position,
                ]);
                foreach ($row['choices'] ?? [] as $i => $label) {
                    $detail->choices()->create(['label' => $label, 'position' => $i]);
                }
                // Ask only in the categories of this type, so a shop that also sells other things is not asked for
                // "Age" on a shirt (none of them there = everywhere). A whole list in an empty shop asks everywhere.
                $ask = $row['categories'] ?? ($only === null && $firstCategories ? [] : array_column($type['categories'], 'name'));
                // A main category that was not copied: its sub-categories stand in for it.
                $subs = array_column($type['categories'], 'children', 'name');
                $ask = collect($ask)->flatMap(fn (string $n) => $categories->has(self::same($n)) ? [$n] : ($subs[$n] ?? []));
                $detail->categories()->sync($ask->map(fn (string $n) => $categories->get(self::same($n))?->id)->filter()->unique()->all());
                $have->push(self::same($row['name']));
                $added['details']++;
            }

            return $added;
        });

        if ($added['size_charts'] > 0) {
            $this->settings->set('modules.size-charts', true);
        } elseif ($only === null) {
            foreach ($type['modules'] as $module => $on) {
                // Never switch off something the shop uses or chose.
                if (! $this->settings->has('modules.'.$module) && ($on || ! Modules::inUse($module))) {
                    $this->settings->set('modules.'.$module, $on);
                }
            }
        }
        cache()->forget(Category::NAV_CACHE_KEY);
        ShopMenu::forget();

        return $added;
    }

    private static function same(string $name): string
    {
        return mb_strtolower(trim($name));
    }
}
