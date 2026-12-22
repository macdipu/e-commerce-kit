<?php

namespace App\Domain\Catalog;

use App\Domain\Catalog\Enums\DetailKind;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductDetail;
use App\Domain\Catalog\Models\ProductDetailValue;
use App\Http\Controllers\Storefront\CategoryController;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The filters beside a product list (category, shop and search pages).
 *
 * Only filters that can narrow the list are offered, and only values that were offered are
 * accepted from the link: anything else in the address is ignored. Links look like
 *   ?sub[]=cars&min=100&max=900&flag[]=new&stock=1&brand[]=Lego
 *   &d[age][]=12&dmin[ram]=8&dmax[ram]=16&o[]=Size|M
 * The number of database queries does not depend on how many details or products there are.
 */
class ProductFilters
{
    /** Longest list of values offered in one filter. */
    private const MAX_VALUES = 80;

    /** @var array{min: int, max: int} price in taka, before filtering */
    public array $bounds = ['min' => 0, 'max' => 0];

    /** @var list<string> */
    public array $sub = [];

    public ?int $min = null;

    public ?int $max = null;

    /** @var list<string> */
    public array $flag = [];

    public bool $stock = false;

    /** @var list<string> offered brands */
    public array $brands = [];

    /** @var list<string> chosen brands */
    public array $brand = [];

    /** @var list<array{name: string, values: list<array{key: string, label: string, colour: ?string, on: bool}>}> sizes, colours… */
    public array $options = [];

    /** @var list<array{name: string, slug: string, kind: string, unit: ?string, values: list<array{key: string, label: string, on: bool}>, low: ?string, high: ?string, from: ?string, to: ?string}> */
    public array $details = [];

    /**
     * Reads the filters from the link and applies them to the list.
     *
     * @param  Builder<Product>  $query
     * @param  Collection<int, Category>  $children  sub-categories offered as a filter
     */
    public static function apply(Builder $query, Request $request, Collection $children): self
    {
        $filters = new self;
        $base = (clone $query)->reorder();
        $price = (clone $base)->toBase()->selectRaw('MIN(price) AS lo, MAX(price) AS hi')->first();
        $filters->bounds = ['min' => (int) floor(($price->lo ?? 0) / 100), 'max' => (int) ceil(($price->hi ?? 0) / 100)];

        $list = fn (string $key): array => array_values(array_filter((array) $request->query($key, []), 'is_string'));
        $ids = (clone $base)->toBase()->select('products.id');

        $filters->basics($query, $request, $children, $list);
        $filters->brands($query, $base, $list('brand'));
        $filters->options($query, $ids, $list('o'));
        $filters->details($query, $ids, $request);

        return $filters;
    }

    /** How many filters are switched on (the number on the phone's "Filters" button). */
    public function active(): int
    {
        $on = fn (array $groups): int => (int) collect($groups)->sum(fn (array $g) => collect($g['values'])->where('on', true)->count());

        return count($this->sub) + count($this->flag) + count($this->brand) + (int) $this->stock
            + (int) ($this->min !== null || $this->max !== null)
            + $on($this->options) + $on($this->details)
            + collect($this->details)->filter(fn (array $d) => $d['from'] !== null || $d['to'] !== null)->count();
    }

    /**
     * @param  Builder<Product>  $query
     * @param  Collection<int, Category>  $children
     */
    private function basics(Builder $query, Request $request, Collection $children, callable $list): void
    {
        $this->sub = array_values(array_intersect($list('sub'), $children->pluck('slug')->all()));
        if ($this->sub !== []) {
            $categoryIds = array_merge(...array_values(Category::withSubs($children->whereIn('slug', $this->sub)->pluck('id'))));
            $query->whereHas('categories', fn ($q) => $q->whereIn('categories.id', $categoryIds));
        }

        $this->min = is_numeric($request->query('min')) ? max(0, (int) $request->query('min')) : null;
        $this->max = is_numeric($request->query('max')) ? max(0, (int) $request->query('max')) : null;
        // The slider always sends both ends; at the end of the scale they filter nothing.
        if ($this->min !== null && $this->min <= $this->bounds['min']) {
            $this->min = null;
        }
        if ($this->max !== null && $this->max >= $this->bounds['max']) {
            $this->max = null;
        }
        if ($this->min !== null) {
            $query->where('price', '>=', $this->min * 100);
        }
        if ($this->max !== null) {
            $query->where('price', '<=', $this->max * 100);
        }

        $this->flag = array_values(array_intersect($list('flag'), ['best', 'new', 'offer']));
        if ($this->flag !== []) {
            $query->where(function (Builder $q) {
                if (in_array('best', $this->flag, true)) {
                    $q->orWhere('sold_count', '>=', CategoryController::BEST_SELLING_FROM);
                }
                if (in_array('new', $this->flag, true)) {
                    $q->orWhere('published_at', '>=', now()->subDays(14));
                }
                if (in_array('offer', $this->flag, true)) {
                    $q->orWhereColumn('compare_at_price', '>', 'price');
                }
            });
        }

        if ($this->stock = $request->query('stock') === '1') {
            $query->available();
        }
    }

    /**
     * @param  Builder<Product>  $query
     * @param  Builder<Product>  $base
     * @param  list<string>  $chosen
     */
    private function brands(Builder $query, Builder $base, array $chosen): void
    {
        $brands = (clone $base)->toBase()->whereNotNull('brand')->where('brand', '!=', '')
            ->distinct()->orderBy('brand')->limit(self::MAX_VALUES)->pluck('brand')
            ->unique(fn ($b) => mb_strtolower((string) $b))->values()->all();
        $this->brands = count($brands) > 1 ? $brands : [];
        $this->brand = array_values(array_intersect($this->brands, $chosen));
        if ($this->brand !== []) {
            $query->whereIn('brand', $this->brand);
        }
    }

    /**
     * Sizes, colours and other variation options. The same variation has to match everything:
     * "Red" + "M" finds red M shirts, not shirts with a red L and a blue M.
     *
     * @param  Builder<Product>  $query
     * @param  list<string>  $chosen  "Size|M"
     */
    private function options(Builder $query, \Illuminate\Database\Query\Builder $ids, array $chosen): void
    {
        $rows = DB::table('product_option_values AS v')->join('product_options AS o', 'o.id', '=', 'v.product_option_id')
            ->whereIn('o.product_id', $ids)
            ->groupBy('o.name', 'v.value')->orderByRaw('MIN(o.position), o.name, AVG(v.position), v.value')
            ->limit(400)->selectRaw('o.name, v.value, MAX(v.colour) AS colour')->get();

        $picked = [];
        foreach ($rows->groupBy(fn ($r) => mb_strtolower($r->name)) as $group) {
            $name = $group->first()->name;
            $values = $group->unique(fn ($r) => mb_strtolower($r->value))->take(self::MAX_VALUES)
                ->map(fn ($r) => ['key' => $name.'|'.$r->value, 'label' => (string) $r->value, 'colour' => ColourNames::swatch($name, (string) $r->value, $r->colour), 'on' => in_array($name.'|'.$r->value, $chosen, true)])->values()->all();
            if (count($values) < 2) {
                continue;
            }
            $this->options[] = ['name' => $name, 'values' => $values];
            if ($on = array_column(array_filter($values, fn ($v) => $v['on']), 'label')) {
                $picked[$name] = $on;
            }
        }
        if ($picked === []) {
            return;
        }

        $query->whereHas('variants', function (Builder $variant) use ($picked) {
            $variant->where('is_active', true);
            foreach ($picked as $name => $values) {
                $variant->whereHas('optionValues', fn (Builder $q) => $q->whereIn('value', $values)
                    ->whereHas('option', fn (Builder $o) => $o->where('name', $name)));
            }
            if ($this->stock) {
                $variant->where(fn (Builder $q) => $q->where('product_variants.stock', '>', 0)
                    ->orWhereHas('product', fn (Builder $p) => $p->where(fn (Builder $f) => $f->where('track_stock', false)
                        ->orWhere('allow_backorder', true)->orWhere('preorder_mode', '!=', Product::PREORDER_OFF))));
            }
        });
    }

    /** @param  Builder<Product>  $query */
    private function details(Builder $query, \Illuminate\Database\Query\Builder $ids, Request $request): void
    {
        $rows = DB::table('product_detail_values AS v')
            ->join('product_details AS d', 'd.id', '=', 'v.product_detail_id')
            ->leftJoin('product_detail_choices AS c', 'c.id', '=', 'v.product_detail_choice_id')
            ->where('d.is_filter', true)->whereNotIn('d.kind', [DetailKind::Text->value, DetailKind::Date->value])
            ->whereIn('v.product_id', $ids)
            ->groupBy('d.id', 'd.name', 'd.slug', 'd.kind', 'd.unit', 'd.position', 'c.id', 'c.label', 'c.position')
            ->orderBy('d.position')->orderBy('d.id')->orderBy('c.position')->orderBy('c.id')
            ->limit(ProductDetail::MAX * ProductDetail::MAX_CHOICES)
            ->selectRaw('d.id, d.name, d.slug, d.kind, d.unit, c.id AS choice_id, c.label, MIN(v.number_value) AS lo, MAX(v.number_value) AS hi')->get();

        $chosen = is_array($request->query('d')) ? $request->query('d') : [];
        $limit = function (string $key, string $slug) use ($request): ?float {
            $value = is_array($request->query($key)) ? ($request->query($key)[$slug] ?? null) : null;

            return is_string($value) && is_numeric($value) && abs((float) $value) < 1e9 ? (float) $value : null;
        };

        foreach ($rows->groupBy('id') as $id => $group) {
            $first = $group->first();
            $kind = DetailKind::from($first->kind);
            $on = array_filter((array) ($chosen[$first->slug] ?? []), 'is_string');
            $values = [];
            $from = $to = null;

            if ($kind === DetailKind::Choice) {
                $values = $group->map(fn ($r) => ['key' => (string) $r->choice_id, 'label' => (string) $r->label, 'on' => in_array((string) $r->choice_id, $on, true)])->values()->all();
                if (count($values) < 2) {
                    continue;
                }
                if ($picked = array_column(array_filter($values, fn ($v) => $v['on']), 'key')) {
                    $this->whereValue($query, fn ($q) => $q->whereIn('product_detail_choice_id', $picked));
                }
            } elseif ($kind === DetailKind::YesNo) {
                if ((float) $first->hi <= 0) {
                    continue; // nobody says "yes": nothing to find
                }
                $values = [['key' => '1', 'label' => __('Yes'), 'on' => in_array('1', $on, true)]];
                if ($values[0]['on']) {
                    $this->whereValue($query, fn ($q) => $q->where('product_detail_id', $id)->where('number_value', '>', 0));
                }
            } else {
                if ((float) $first->hi <= (float) $first->lo) {
                    continue;
                }
                $from = $limit('dmin', $first->slug);
                $to = $limit('dmax', $first->slug);
                if ($from !== null || $to !== null) {
                    $this->whereValue($query, fn ($q) => $q->where('product_detail_id', $id)
                        ->when($from !== null, fn ($q) => $q->where('number_value', '>=', $from))
                        ->when($to !== null, fn ($q) => $q->where('number_value', '<=', $to)));
                }
            }

            $this->details[] = [
                'name' => $first->name, 'slug' => $first->slug, 'kind' => $kind->value, 'unit' => $first->unit, 'values' => $values,
                'low' => $kind === DetailKind::Number ? ProductDetailValue::plainNumber($first->lo) : null,
                'high' => $kind === DetailKind::Number ? ProductDetailValue::plainNumber($first->hi) : null,
                'from' => $from === null ? null : (string) $from,
                'to' => $to === null ? null : (string) $to,
            ];
        }
    }

    /** @param  Builder<Product>  $query */
    private function whereValue(Builder $query, callable $match): void
    {
        $query->whereIn('products.id', $match(DB::table('product_detail_values')->select('product_id')));
    }
}
