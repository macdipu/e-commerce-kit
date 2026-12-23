<?php

namespace App\Domain\Catalog\Import;

use App\Domain\Catalog\Actions\SaveProduct;
use App\Domain\Catalog\Enums\DetailKind;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductDetail;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Support\HtmlSanitizer;
use App\Domain\Support\Money;
use App\Domain\Warranty\Warranty;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Works out what each product of a file would do: add, change, nothing, or why it cannot be used.
 * The preview and the import itself both ask here, so what staff see is what happens; the import asks
 * again for each product at the moment it is saved.
 *
 * An empty cell means "leave as it is". Products are matched by SKU only.
 */
class ImportPlanner
{
    public const MAX_PHOTOS = 5;

    /** @var Collection<int, Category> */
    private Collection $categories;

    /** @var Collection<int, ProductDetail> */
    private Collection $details;

    /** @var Collection<string, Product> by SKU, trashed ones too */
    private Collection $products;

    /** @var Collection<string, ProductVariant> by SKU */
    private Collection $variants;

    /** @var array<string, true> lower-case names of products in the shop */
    private array $names = [];

    /**
     * @param  bool  $mayStock  may change stock numbers
     * @param  bool  $mayCategories  may make categories
     */
    public function __construct(private bool $mayStock, private bool $mayCategories, private string $newStatus = 'draft') {}

    /**
     * Put the rows of one new product with variations together: rows that follow each other with the same
     * name (or an empty one) and an option. A row whose SKU the shop knows always stands alone.
     * What is in the file twice is marked here, once for the whole file, so the preview and the import agree.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{line: int, rows: list<array<string, mixed>>}>
     */
    public function group(array $rows): array
    {
        $known = $this->knownSkus(array_filter(array_map(fn ($r) => self::sku($r), $rows)));
        $items = [];
        $open = null; // name of the product being collected
        $skus = $names = []; // => the row that has it first
        foreach ($rows as $row) {
            $name = mb_strtolower((string) ($row['name'] ?? ''));
            $sku = self::sku($row);
            if ($sku !== null && isset($skus[$sku])) {
                $row['same_sku'] = $skus[$sku];
            }
            $skus[$sku ?? ''] ??= $row['line'];
            $single = ! isset($row['value1']) || isset($known[$sku ?? '']);
            if (! $single && $open !== null && ($name === '' || $name === $open)) {
                $items[count($items) - 1]['rows'][] = $row;

                continue;
            }
            if ($name !== '' && ! isset($known[$sku ?? ''])) {
                if (isset($names[$name])) {
                    $row['same_name'] = $names[$name];
                }
                $names[$name] ??= $row['line'];
            }
            $items[] = ['line' => $row['line'], 'rows' => [$row]];
            $open = $single ? null : $name;
        }

        return $items;
    }

    /** @param list<array{line: int, rows: list<array<string, mixed>>}> $items read everything these items need, in a few queries */
    public function prepare(array $items): self
    {
        $rows = collect($items)->pluck('rows')->flatten(1);
        $skus = $rows->map(fn ($r) => self::sku($r))->filter()->unique()->values();
        $names = $rows->pluck('name')->filter()->unique()->values();
        $this->categories = Category::query()->get(['id', 'name', 'parent_id'])->keyBy('id');
        $this->details = ProductDetail::query()->with('choices')->get()->keyBy('id');
        $this->products = $this->variants = collect();
        $this->names = [];
        foreach ($skus->chunk(500) as $some) {
            $this->products = $this->products->union(Product::withTrashed()->with(['categories:id', 'tags:id,name', 'detailValues'])->withCount('images')->whereIn('sku', $some)->get()->keyBy(fn (Product $p) => Str::upper((string) $p->sku)));
            $this->variants = $this->variants->union(ProductVariant::query()->with('product')->whereIn('sku', $some)->get()->keyBy(fn (ProductVariant $v) => Str::upper((string) $v->sku)));
        }
        foreach ($names->chunk(500) as $some) {
            $this->names += array_fill_keys(Product::query()->whereIn('name', $some)->pluck('name')->map(fn ($n) => mb_strtolower((string) $n))->all(), true);
        }

        return $this;
    }

    /**
     * @param  array{line: int, rows: list<array<string, mixed>>}  $item
     * @return array{action: 'create'|'update'|'same'|'error', line: int, name: string, sku: string|null, notes: list<string>, errors: list<string>, product: Product|null, variant: ProductVariant|null, set: array<string, mixed>}
     */
    public function plan(array $item): array
    {
        $first = $item['rows'][0];
        $sku = self::sku($first);
        $product = $sku !== null ? $this->products->get($sku) : null;
        $variant = $sku !== null ? $this->variants->get($sku) : null;
        $plan = ['action' => 'error', 'line' => $item['line'], 'name' => (string) ($first['name'] ?? $product->name ?? ''), 'sku' => $sku,
            'notes' => [], 'errors' => [], 'product' => $product, 'variant' => $variant, 'set' => []];
        $fail = function (string $text) use (&$plan): void {
            $plan['errors'][] = $text;
        };

        foreach ($item['rows'] as $row) {
            $code = self::sku($row);
            if ($code === null) {
                continue;
            }
            if (preg_match('/^\d(\.\d+)?E\+\d+$/', $code) === 1) {
                $fail('Row '.$row['line'].': Excel shortened the SKU. Make that column a plain number or text in Excel.');
            } elseif (mb_strlen($code) > 64 || preg_match('/^[A-Z0-9._\-\/]+$/', $code) !== 1) {
                $fail('Row '.$row['line'].': an SKU can have only English letters, numbers and . _ - /');
            } elseif (isset($row['same_sku'])) {
                $fail('Row '.$row['line'].': the SKU '.$code.' is also in row '.$row['same_sku'].'.');
            }
        }

        if ($variant) {
            $plan['name'] = $variant->product?->name.' ('.$variant->title.')';
            $plan['product'] = $variant->product;
            $this->changeVariant($plan, $variant, $first, $fail);
        } elseif ($product?->trashed()) {
            $fail('This product is in the trash. Restore it first, or use another SKU.');
        } elseif ($product) {
            $plan['name'] = $product->name;
            $this->changeProduct($plan, $product, $first, $fail);
        } else {
            $this->newProduct($plan, $item['rows'], $fail);
        }

        $plan['action'] = match (true) {
            $plan['errors'] !== [] => 'error',
            $product === null && $variant === null => 'create',
            $plan['set'] === [] => 'same',
            default => 'update',
        };

        return $plan;
    }

    // ---- New products -----------------------------------------------------

    /** @param array<string, mixed> $plan  @param list<array<string, mixed>> $rows */
    private function newProduct(array &$plan, array $rows, callable $fail): void
    {
        $first = $rows[0];
        $name = (string) ($first['name'] ?? '');
        if ($name === '') {
            $fail(isset($first['sku']) ? 'No product has this SKU, and a new product needs a name.' : 'Write a name or the SKU of a product you have.');

            return;
        }
        if (isset($this->names[mb_strtolower($name)])) {
            $fail('You already have a product with this name. Write its SKU to change it. New variations are added on the product page.');

            return;
        }
        if (isset($first['same_name'])) {
            $fail('A product with this name is also in row '.$first['same_name'].'. For variations, fill in Option 1 and Value 1 and keep the rows together.');
        }
        $attributes = ['type' => 'simple', 'name' => $name, 'slug' => '', 'status' => $this->newStatus] + $this->texts($first, $fail);
        $variable = isset($first['value1']);
        $money = $this->money($first, $fail);
        if (! isset($money['price'])) {
            if (! isset($first['price'])) {
                $fail('Write a price.');
            }
        } elseif ($money['price'] === 0 && ! $variable) {
            $plan['notes'][] = 'The price is 0';
        }
        $this->checkSale($money['price'] ?? null, $money['compare_at_price'] ?? null, $fail);
        $stock = $this->number($first, 'stock', $fail);
        if ($stock !== null && ! $this->mayStock) {
            $fail('You may not change stock. Leave the Stock column out.');
        }

        $set = ['attributes' => $attributes + $money + $this->sizes($first, $fail), 'category_ids' => [], 'tags' => self::split((string) ($first['tags'] ?? '')),
            'details' => $this->answers($first, $fail)];
        if ($variable) {
            $set['attributes']['type'] = 'variable';
            [$set['options'], $set['variants']] = $this->variations($rows, $fail);
            $plan['notes'][] = count($rows).(count($rows) === 1 ? ' variation' : ' variations');
        } else {
            $set['attributes']['sku'] = $plan['sku'];
            $set['stock'] = $stock ?? 0;
            if ($stock === null) {
                $plan['notes'][] = 'No stock given: starts at 0';
            }
        }
        [$set['categories'], $new] = $this->categories((string) ($first['categories'] ?? ''), $fail);
        array_push($plan['notes'], ...array_map(fn ($c) => 'New category: '.$c, $new));
        $set['photos'] = $this->photos($first, $fail);
        if ($set['photos'] !== []) {
            $plan['notes'][] = count($set['photos']).(count($set['photos']) === 1 ? ' photo' : ' photos');
        }
        $plan['notes'][] = $set['attributes']['status'] === 'active' ? 'Shown in the shop' : 'Hidden';
        $plan['set'] = $set;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{0: list<array{name: string, values: list<string>}>, 1: list<array<string, mixed>>}
     */
    private function variations(array $rows, callable $fail): array
    {
        $names = [];
        foreach ([1, 2, 3] as $n) {
            if (isset($rows[0]['value'.$n])) {
                $names[$n] = (string) ($rows[0]['option'.$n] ?? '');
                if ($names[$n] === '') {
                    $fail('Write what Value '.$n.' is, such as Size or Colour, in the column Option '.$n.'.');
                }
            }
        }
        if (count(array_unique(array_map('mb_strtolower', $names))) < count($names)) {
            $fail('The options need different names.');
        }
        if (count($rows) > 100) {
            $fail('A product can have up to 100 variations.');
        }
        $options = array_map(fn ($name) => ['name' => mb_substr($name, 0, 60), 'values' => []], $names);
        $variants = [];
        foreach ($rows as $row) {
            $line = 'Row '.$row['line'].': ';
            $values = [];
            foreach (array_keys($names) as $n) {
                $value = trim(str_replace(',', ' ', (string) ($row['value'.$n] ?? '')));
                if ($value === '' || mb_strlen($value) > 50) {
                    $fail($line.($value === '' ? 'Value '.$n.' is empty.' : 'Value '.$n.' is too long.'));
                }
                $values[] = $value;
                if (! in_array($value, $options[$n]['values'], true)) {
                    $options[$n]['values'][] = $value;
                }
            }
            $title = implode(' / ', $values);
            if (isset($variants[mb_strtolower($title)])) {
                $fail($line.'“'.$title.'” is there twice.');
            }
            $own = fn (string $text) => $fail($line.$text);
            // Price, sale price and cost may be written once, on the first row.
            $money = $this->money($row + array_intersect_key($rows[0], ['price' => 1, 'compare' => 1, 'cost' => 1]), $row === $rows[0] ? fn () => null : $own);
            $this->checkSale($money['price'] ?? null, $money['compare_at_price'] ?? null, $row === $rows[0] ? fn () => null : $own);
            $stock = $this->number($row, 'stock', $row === $rows[0] ? fn () => null : $own);
            if ($stock !== null && ! $this->mayStock && $row !== $rows[0]) {
                $own('You may not change stock. Leave the Stock column out.');
            }
            $variants[mb_strtolower($title)] = ['title' => $title, 'values' => $values, 'sku' => self::sku($row), 'price' => $money['price'] ?? 0,
                'compare_at_price' => $money['compare_at_price'] ?? null, 'cost_price' => $money['cost_price'] ?? null, 'stock' => $stock ?? 0,
                'weight_grams' => $row === $rows[0] ? null : $this->number($row, 'weight', $own)];
        }

        return [array_values($options), array_values($variants)];
    }

    // ---- Products the shop has ---------------------------------------------

    /** @param array<string, mixed> $plan  @param array<string, mixed> $row */
    private function changeProduct(array &$plan, Product $product, array $row, callable $fail): void
    {
        $new = $this->texts($row, $fail) + $this->money($row, $fail) + $this->sizes($row, $fail);
        if (isset($row['name'])) {
            $new['name'] = (string) $row['name'];
        }
        // Prices and stock of a product with variations come from its variations.
        if ($product->isVariable()) {
            foreach (['price' => 'price', 'compare_at_price' => 'compare-at price'] as $field => $word) {
                if (array_key_exists($field, $new) && $new[$field] !== $product->{$field}) {
                    $fail('The '.$word.' belongs to its variations. Write the SKU of each variation on its own row.');
                }
                unset($new[$field]);
            }
        }
        $this->checkSale($new['price'] ?? $product->price, array_key_exists('compare_at_price', $new) ? $new['compare_at_price'] : $product->compare_at_price, $fail);
        $new = array_filter($new, fn ($value, $field) => $value !== ($field === 'status' ? $product->status->value : $product->{$field}), ARRAY_FILTER_USE_BOTH);
        if ($new !== []) {
            $plan['set']['attributes'] = $new;
            $plan['notes'] = $this->describe($product, $new);
        }

        // The export writes "not tracked" for products without a stock count.
        if (isset($row['stock']) && mb_strtolower((string) $row['stock']) !== 'not tracked') {
            $stock = $this->number($row, 'stock', $fail);
            if ($stock !== null && $stock !== $product->stock) {
                match (true) {
                    ! $this->mayStock => $fail('You may not change stock. Leave the Stock column out.'),
                    $product->isVariable() => $fail('The stock belongs to its variations. Write the SKU of each variation on its own row.'),
                    $product->isBundle() && $product->bundle_stock_mode !== 'own' => $fail('The stock of this bundle comes from its products.'),
                    default => $plan['set']['stock'] = $stock,
                };
                $plan['notes'][] = 'Stock '.$product->stock.' → '.$stock;
            }
        }

        if (isset($row['categories'])) {
            [$paths, $made] = $this->categories((string) $row['categories'], $fail);
            $ids = array_filter(array_map(fn ($p) => $p['id'], $paths));
            $have = $product->categories->pluck('id')->map(fn ($id) => (int) $id)->all();
            if ($made !== [] || array_diff($ids, $have) !== [] || array_diff($have, $this->withParents($ids)) !== []) {
                $plan['set']['categories'] = $paths;
                $plan['notes'][] = 'Categories';
                array_push($plan['notes'], ...array_map(fn ($c) => 'New category: '.$c, $made));
            }
        }
        if (isset($row['tags'])) {
            $tags = self::split((string) $row['tags']);
            $lower = fn (array $list) => collect($list)->map(fn ($t) => mb_strtolower($t))->unique()->sort()->values()->all();
            if ($lower($tags) !== $lower($product->tags->pluck('name')->all())) {
                $plan['set']['tags'] = $tags;
                $plan['notes'][] = 'Tags';
            }
        }
        $answers = array_filter($this->answers($row, $fail), fn ($answer, $id) => ! $this->hasAnswer($product, $id, $answer), ARRAY_FILTER_USE_BOTH);
        if ($answers !== []) {
            $plan['set']['details'] = $answers;
            array_push($plan['notes'], ...array_map(fn ($id) => (string) $this->details[$id]->name, array_keys($answers)));
        }
        // Photos only fill an empty gallery, so the same file can be used again.
        $photos = $this->photos($row, $fail);
        if ($photos !== [] && (int) $product->images_count === 0) {
            $plan['set']['photos'] = $photos;
            $plan['notes'][] = count($photos).(count($photos) === 1 ? ' photo' : ' photos');
        }
    }

    /** @param array<string, mixed> $plan  @param array<string, mixed> $row */
    private function changeVariant(array &$plan, ProductVariant $variant, array $row, callable $fail): void
    {
        if (! $variant->product) {
            $fail('The product of this variation is in the trash. Restore it first.');

            return;
        }
        $new = $this->money($row, $fail) + $this->sizes($row, $fail);
        unset($new['unit_label'], $new['warranty_months']);
        $this->checkSale($new['price'] ?? $variant->price, array_key_exists('compare_at_price', $new) ? $new['compare_at_price'] : $variant->compare_at_price, $fail);
        $new = array_filter($new, fn ($value, $field) => $value !== $variant->{$field}, ARRAY_FILTER_USE_BOTH);
        if ($new !== []) {
            $plan['set']['attributes'] = $new;
            $plan['notes'] = $this->describe($variant, $new);
        }
        $stock = $this->number($row, 'stock', $fail);
        if ($stock !== null && $stock !== $variant->stock) {
            if (! $this->mayStock) {
                $fail('You may not change stock. Leave the Stock column out.');
            }
            $plan['set']['stock'] = $stock;
            $plan['notes'][] = 'Stock '.$variant->stock.' → '.$stock;
        }
    }

    /** @param array<string, mixed> $new  @return list<string> */
    private function describe(Product|ProductVariant $old, array $new): array
    {
        $labels = ['name' => 'Name', 'brand' => 'Brand', 'status' => 'Status', 'short_description' => 'Short description', 'description' => 'Description',
            'price' => 'Price', 'compare_at_price' => 'Compare-at price', 'cost_price' => 'Cost price', 'weight_grams' => 'Weight', 'low_stock_threshold' => 'Low-stock alert', 'unit_label' => 'Unit', 'warranty_months' => 'Warranty'];
        $notes = [];
        foreach ($new as $field => $value) {
            $notes[] = $labels[$field].match ($field) {
                'price', 'compare_at_price' => ' '.($old->{$field} === null ? 'none' : Money::format($old->{$field})).' → '.($value === null ? 'none' : Money::format($value)),
                'name' => ' → '.Str::limit((string) $value, 60),
                'status' => ' → '.$value,
                default => '',
            };
        }

        return $notes;
    }

    // ---- Reading one cell ---------------------------------------------------

    /** @param array<string, mixed> $row  @return array<string, string> */
    private function texts(array $row, callable $fail): array
    {
        $out = [];
        if (mb_strlen((string) ($row['name'] ?? '')) > 200) {
            $fail('The name is too long (up to 200 letters).');
        }
        foreach (['brand' => ['brand', 80, 'brand'], 'short' => ['short_description', 500, 'short description'], 'description' => ['description', 100000, 'description']] as $key => [$field, $max, $word]) {
            if (isset($row[$key])) {
                if (mb_strlen($row[$key]) > $max) {
                    $fail('The '.$word.' is too long (up to '.number_format($max).' letters).');
                }
                $out[$field] = (string) $row[$key];
            }
        }
        if (isset($out['description'])) {
            $text = $out['description'];
            $out['description'] = (string) HtmlSanitizer::clean(preg_match('/<[a-z][^>]*>/i', $text) ? $text
                : collect(preg_split('/\R{2,}/', $text) ?: [])->map(fn ($p) => '<p>'.nl2br(e($p), false).'</p>')->implode(''));
        }
        if (isset($row['status'])) {
            $status = match (mb_strtolower((string) $row['status'])) {
                'active', 'yes', 'visible', 'shown' => 'active',
                'draft', 'no', 'hidden' => 'draft',
                'archived' => 'archived',
                default => null,
            };
            $status === null ? $fail('Status can be active, draft or archived.') : $out['status'] = $status;
        }

        return $out;
    }

    /** @param array<string, mixed> $row  @return array<string, int|null> only what the row gives; 0 takes a sale or cost price off */
    private function money(array $row, callable $fail): array
    {
        $out = [];
        foreach (['price' => ['price', 'price'], 'compare' => ['compare_at_price', 'compare-at price'], 'cost' => ['cost_price', 'cost price']] as $key => [$field, $word]) {
            if (! isset($row[$key])) {
                continue;
            }
            $text = (string) preg_replace('/৳|(?<![a-z])(tk|bdt|taka)\b\.?|[\s,]/iu', '', Money::normaliseDigits((string) $row[$key]));
            if (preg_match('/^\d{1,9}(\.\d{1,2}0*)?$/', $text) !== 1) {
                $fail('“'.mb_substr((string) $row[$key], 0, 30).'” is not a '.$word.' in taka.');

                continue;
            }
            $amount = Money::toPoisha((string) preg_replace('/(\.\d{2})0+$/', '$1', $text));
            $out[$field] = $key !== 'price' && $amount === 0 ? null : $amount;
        }

        return $out;
    }

    private function checkSale(?int $price, ?int $compare, callable $fail): void
    {
        if ($price !== null && $compare !== null && $compare <= $price) {
            $fail('The compare-at price must be higher than the price (write 0 for none).');
        }
    }

    /** @param array<string, mixed> $row  @return array<string, mixed> */
    private function sizes(array $row, callable $fail): array
    {
        $out = array_filter(['weight_grams' => $this->number($row, 'weight', $fail), 'low_stock_threshold' => $this->number($row, 'low', $fail)], fn ($n) => $n !== null);
        if (isset($row['unit'])) {
            if (mb_strlen($row['unit']) > 40) {
                $fail('The unit is too long (up to 40 letters).');
            }
            $out['unit_label'] = (string) $row['unit'];
        }
        if (($months = $this->number($row, 'warranty', $fail)) !== null) {
            $out['warranty_months'] = $months ?: null; // 0 takes it off
        }

        return $out;
    }

    /** @param array<string, mixed> $row */
    private function number(array $row, string $key, callable $fail): ?int
    {
        if (! isset($row[$key])) {
            return null;
        }
        $text = (string) preg_replace('/[\s,]|\.0+$/', '', Money::normaliseDigits((string) $row[$key]));
        $max = ['low' => 100_000, 'warranty' => Warranty::MAX_MONTHS][$key] ?? 1_000_000;
        // Below zero = pre-ordered units still owed to customers; only the stock column can hold that.
        if (preg_match($key === 'stock' ? '/^-?\d{1,7}$/' : '/^\d{1,7}$/', $text) !== 1 || abs((int) $text) > $max) {
            $fail('“'.mb_substr((string) $row[$key], 0, 30).'” is not a whole number for '.['stock' => 'the stock', 'low' => 'the low-stock alert', 'weight' => 'the weight in grams', 'warranty' => 'the warranty in months (up to '.Warranty::MAX_MONTHS.')'][$key].'.');

            return null;
        }

        return (int) $text;
    }

    /**
     * "Toys > Cars; Offers": each with its main category in front when needed.
     *
     * @return array{0: list<array{id: int|null, path: list<string>}>, 1: list<string>} the categories, and the ones to make
     */
    private function categories(string $text, callable $fail): array
    {
        $found = [];
        $made = [];
        // A name that holds a comma ("Bags, belts") counts as one category when the shop has it.
        $list = $this->categories->contains(fn (Category $c) => self::same($c->name, $text)) ? [$text] : self::split($text);
        foreach ($list as $one) {
            $path = array_values(array_filter(array_map('trim', explode('>', $one)), fn ($p) => $p !== ''));
            if ($path === []) {
                continue;
            }
            if (max(array_map('mb_strlen', $path)) > 120) {
                $fail('A category name is too long.');

                continue;
            }
            if (count($path) === 1) {
                $matches = $this->categories->filter(fn (Category $c) => self::same($c->name, $path[0]));
                if ($matches->count() > 1) {
                    $fail('You have more than one category “'.$path[0].'”. Write its main category in front, such as Toys > '.$path[0].'.');

                    continue;
                }
                $id = $matches->first()?->id;
            } else {
                $id = $this->find($path);
            }
            if ($id === null) {
                if (! $this->mayCategories) {
                    $fail('There is no category “'.implode(' > ', $path).'”, and you may not make categories.');
                }
                $made[] = implode(' > ', $path);
            }
            $found[] = ['id' => $id, 'path' => $path];
        }

        return [$found, $made];
    }

    /** @param list<string> $path */
    private function find(array $path): ?int
    {
        $parent = null;
        foreach ($path as $name) {
            $category = $this->categories->first(fn (Category $c) => $c->parent_id === $parent && self::same($c->name, $name));
            if (! $category) {
                return null;
            }
            $parent = $category->id;
        }

        return $parent;
    }

    /** @param array<int, int> $ids  @return list<int> with the main categories above them, as the product form saves them */
    public function withParents(array $ids): array
    {
        $all = [];
        foreach ($ids as $id) {
            for (; $id !== null && ! in_array($id, $all, true); $id = $this->categories->get($id)?->parent_id) {
                $all[] = $id;
            }
        }

        return $all;
    }

    /** @param array<string, mixed> $row  @return array<int, mixed> detail id => answer, as SaveProduct takes it */
    private function answers(array $row, callable $fail): array
    {
        $out = [];
        foreach ($row['details'] ?? [] as $id => $text) {
            $detail = $this->details->get((int) $id);
            if (! $detail) {
                continue; // deleted since the file was read
            }
            $text = (string) $text;
            $answer = match ($detail->kind) {
                DetailKind::Choice => $this->choices($detail, $text, $fail),
                DetailKind::Number => is_numeric($n = str_replace(',', '', Money::normaliseDigits($text))) && abs((float) $n) < 1e9 ? $n : null,
                DetailKind::YesNo => ['yes' => '1', '1' => '1', 'হ্যাঁ' => '1', 'no' => '0', '0' => '0', 'না' => '0'][mb_strtolower($text)] ?? null,
                DetailKind::Date => self::date(Money::normaliseDigits($text)),
                DetailKind::Text => mb_strlen($text) <= 255 ? $text : null,
                DetailKind::Table => null,
            };
            if ($answer === null) {
                $fail('“'.mb_substr($text, 0, 40).'” cannot be used for '.$detail->name.match ($detail->kind) {
                    DetailKind::Number => ': write a number.', DetailKind::YesNo => ': write yes or no.', DetailKind::Date => ': write a date such as 2027-03-12 or 12/03/2027.', DetailKind::Table => ': a table is filled in on the product page, not from a file.', DetailKind::Text => ': up to 255 letters.', default => '.',
                });
            } elseif ($answer !== []) {
                $out[$detail->id] = $answer;
            }
        }

        return $out;
    }

    /** @return list<int> */
    private function choices(ProductDetail $detail, string $text, callable $fail): array
    {
        $find = fn (string $label) => $detail->choices->first(fn ($c) => self::same($c->label, $label));
        if ($whole = $find($text)) {
            return [$whole->id];
        }
        $ids = [];
        foreach (self::split($text) as $label) {
            if ($choice = $find($label)) {
                $ids[] = $choice->id;
            } else {
                $fail('“'.mb_substr($label, 0, 40).'” is not a choice of '.$detail->name.'. It can be: '.Str::limit($detail->choices->pluck('label')->implode(', '), 150).'.');
            }
        }

        $ids = array_values(array_unique($ids));
        if (! $detail->multiple && count($ids) > 1) {
            $fail($detail->name.' takes one answer, but the file gives '.count($ids).'.');

            return [];
        }

        return $ids;
    }

    /** 2027-03-12, 12/03/2027, 12-03-2027 or 12.03.2027 (day first, as in Bangladesh) → 2027-03-12, or null. */
    public static function date(string $text): ?string
    {
        $text = trim($text);
        if (preg_match('#^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})$#', $text, $m) === 1) {
            $text = $m[3].'-'.$m[2].'-'.$m[1];
        }

        return SaveProduct::date($text);
    }

    private function hasAnswer(Product $product, int $id, mixed $answer): bool
    {
        $have = $product->detailValues->where('product_detail_id', $id);

        return match ($this->details[$id]->kind) {
            DetailKind::Choice => $have->pluck('product_detail_choice_id')->map(fn ($c) => (int) $c)->sort()->values()->all() === collect($answer)->sort()->values()->all(),
            DetailKind::Text => $have->first()?->text_value === $answer,
            DetailKind::Date => $have->first()?->date_value?->toDateString() === $answer,
            default => $have->isNotEmpty() && (float) $have->first()->number_value === (float) $answer,
        };
    }

    /** @param array<string, mixed> $row  @return list<string> */
    private function photos(array $row, callable $fail): array
    {
        $urls = array_values(array_unique(preg_split('/[\s|;]+|,(?=\s*https?:)/i', (string) ($row['photos'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: []));
        foreach ($urls as $url) {
            if (preg_match('#^https?://[^/]+/.+#i', $url) !== 1 || strlen($url) > 1000) {
                $fail('“'.mb_substr($url, 0, 40).'” is not the web address of a photo.');
            }
        }
        if (count($urls) > self::MAX_PHOTOS) {
            $fail('Up to '.self::MAX_PHOTOS.' photos for each product.');
        }

        return $urls;
    }

    /** @param array<string, mixed> $row */
    private static function sku(array $row): ?string
    {
        $sku = Str::upper(trim((string) ($row['sku'] ?? '')));

        return $sku === '' ? null : $sku;
    }

    /** @param array<int, string> $skus  @return array<string, true> */
    private function knownSkus(array $skus): array
    {
        $known = [];
        foreach (array_chunk(array_unique($skus), 500) as $some) {
            foreach ([Product::withTrashed(), ProductVariant::query()] as $query) {
                $known += array_fill_keys($query->whereIn('sku', $some)->pluck('sku')->map(fn ($s) => Str::upper((string) $s))->all(), true);
            }
        }

        return $known;
    }

    /** @return list<string> "a; b" or "a, b" */
    private static function split(string $text): array
    {
        return array_values(array_filter(array_map('trim', explode(str_contains($text, ';') ? ';' : ',', $text)), fn ($t) => $t !== ''));
    }

    private static function same(string $a, string $b): bool
    {
        return mb_strtolower(trim($a)) === mb_strtolower(trim($b));
    }
}
