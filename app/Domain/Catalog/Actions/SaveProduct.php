<?php

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Enums\DetailKind;
use App\Domain\Catalog\Enums\ProductType;
use App\Domain\Catalog\Models\BundleItem;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductDetail;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Catalog\Models\Tag;
use App\Domain\Catalog\Services\InventoryService;
use App\Domain\Support\HtmlSanitizer;
use App\Domain\Support\Slugger;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Creates or updates a product with its categories, tags, variations and
 * bundle components in one transaction. Input must already be validated
 * (see App\Livewire\Admin\Products\Form); money values are in poisha.
 *
 * Input keys:
 *   attributes: product columns (type, name, slug, sku, price, …)
 *   stock: int (simple products and bundles with their own stock)
 *   stock_change: int (optional) for a product that exists: units to add or take off instead of
 *     setting "stock", so units sold while the form was open stay sold. Also per variant.
 *   keep_cost: bool (optional) for a product that exists: leave its cost price alone, so the average cost of goods
 *     received while the form was open stays. Also per variant.
 *   category_ids: list<int>
 *   tags: list<string>
 *   options: array<int, array{name: string, values: array<int, string>, colours?: array<string, string>}> (colours: value => "#e02424")
 *   variants: array<int, array<string, mixed>> (id, title, sku, price, compare_at_price, stock, is_active, values;
 *     optional: cost_price, weight_grams, low_stock_threshold, image_id — left as they are when not given)
 *   bundle_items: array<int, array{product_id: int, variant_id?: int|null, quantity: int}>
 *   details: array<int, mixed> (optional) product detail id => list of choice ids, number, "1"/"0" or text;
 *     replaces all details of the product
 *   paired_product_ids: list<int> "frequently bought together" picks, in order (optional)
 */
class SaveProduct
{
    public function __construct(private InventoryService $inventory) {}

    /** @param array<string, mixed> $input */
    public function handle(?Product $product, array $input): Product
    {
        return DB::transaction(function () use ($product, $input) {
            // Locked first, so orders placed during the save cannot make the totals below out of date.
            if ($product?->exists) {
                Product::withTrashed()->whereKey($product->id)->lockForUpdate()->first();
            }
            $change = $product?->exists ? ($input['stock_change'] ?? null) : null;
            $keepCost = $product?->exists && ($input['keep_cost'] ?? false);
            $product ??= new Product;
            $attributes = $input['attributes'];
            if ($keepCost) {
                unset($attributes['cost_price']);
            }
            $type = ProductType::from($attributes['type']);

            $attributes['description'] = HtmlSanitizer::clean($attributes['description'] ?? null);
            $attributes['slug'] = Slugger::unique(Product::class, $attributes['slug'] ?: $attributes['name'], $product->id);
            $attributes['sku'] = filled($attributes['sku'] ?? null) ? Str::upper(trim($attributes['sku'])) : null;
            if (($attributes['status'] ?? null) === 'active' && ! $product->published_at && empty($attributes['published_at'])) {
                $attributes['published_at'] = now();
            }

            $product->fill($attributes);
            $product->save();

            $product->categories()->sync($input['category_ids'] ?? []);
            $this->syncTags($product, $input['tags'] ?? []);
            if (array_key_exists('paired_product_ids', $input)) {
                $ids = array_values(array_diff(array_unique(array_map('intval', $input['paired_product_ids'])), [$product->id]));
                $product->pairedProducts()->sync(collect($ids)->mapWithKeys(fn ($id, $i) => [$id => ['position' => $i]])->all());
            }

            if (array_key_exists('details', $input)) {
                $this->syncDetails($product, $input['details']);
            }

            match ($type) {
                ProductType::Variable => $this->syncVariants($product, $input['options'] ?? [], $input['variants'] ?? []),
                ProductType::Bundle => $this->syncBundle($product, $input['bundle_items'] ?? [], $input['stock'] ?? null, $change),
                ProductType::Simple => $this->clearVariants($product),
            };

            if ($type === ProductType::Simple && array_key_exists('stock', $input)) {
                $this->setStock($product, null, (int) $input['stock'], $change);
            }

            return $product->refresh();
        });
    }

    private function setStock(Product $product, ?ProductVariant $variant, int $stock, ?int $change): void
    {
        if ($change === null) {
            $this->inventory->set($product, $variant, $stock, 'manual', 'Set from product form');
        } elseif ($change !== 0) {
            $this->inventory->adjust($product, $variant, $change, 'manual', null, 'Changed in product form');
        }
    }

    /** @param array<int, mixed> $answers */
    private function syncDetails(Product $product, array $answers): void
    {
        $product->detailValues()->delete();
        $this->addDetails($product, $answers);
    }

    /**
     * Change only these details; the others stay (product import).
     *
     * @param  array<int, mixed>  $answers
     */
    public function changeDetails(Product $product, array $answers): void
    {
        $product->detailValues()->whereIn('product_detail_id', array_keys($answers))->delete();
        $this->addDetails($product, $answers);
    }

    /** @param array<int, mixed> $answers */
    private function addDetails(Product $product, array $answers): void
    {
        foreach (ProductDetail::query()->with('choices')->findMany(array_keys($answers)) as $detail) {
            $answer = $answers[$detail->id];
            $rows = match ($detail->kind) {
                // Only choices that belong to this detail; a one-answer list keeps the first.
                DetailKind::Choice => $detail->choices->whereIn('id', array_map('intval', (array) $answer))
                    ->take($detail->multiple ? ProductDetail::MAX_CHOICES : 1)
                    ->map(fn ($c) => ['product_detail_choice_id' => $c->id])->values()->all(),
                DetailKind::Number => is_numeric($answer) ? [['number_value' => $answer]] : [],
                DetailKind::YesNo => in_array((string) $answer, ['0', '1'], true) ? [['number_value' => (int) $answer]] : [],
                DetailKind::Date => is_string($answer) && ($date = self::date($answer)) ? [['date_value' => $date]] : [],
                DetailKind::Text => trim((string) $answer) !== '' ? [['text_value' => trim((string) $answer)]] : [],
                // Its own table, kept only when it has values; otherwise the standard table is used.
                DetailKind::Table => ProductDetail::tableFilledIn($table = ProductDetail::cleanTable($answer)) ? [['table_value' => $table]] : [],
            };
            foreach ($rows as $row) {
                $product->detailValues()->create(['product_detail_id' => $detail->id] + $row);
            }
        }
    }

    /** A real calendar date (1900–2200) as 2027-03-12, or null. */
    public static function date(string $value): ?string
    {
        $value = trim($value);
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $value, $m) !== 1 || $m[1] < 1900 || $m[1] > 2200 || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        return sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]);
    }

    /** @param list<string> $names */
    public function syncTags(Product $product, array $names): void
    {
        $ids = collect($names)
            ->map(fn ($n) => trim((string) $n))->filter()->unique(fn ($n) => Str::lower($n))
            ->map(fn ($n) => Tag::query()->firstOrCreate(['slug' => Str::slug($n) ?: Str::lower(Str::random(6))], ['name' => $n])->id);

        $product->tags()->sync($ids->all());
    }

    /**
     * @param  array<int, array{name: string, values: array<int, string>, colours?: array<string, string>}>  $options
     * @param  array<int, array<string, mixed>>  $variants
     */
    private function syncVariants(Product $product, array $options, array $variants): void
    {
        if ($variants === []) {
            throw new InvalidArgumentException('A product with variations needs at least one variation.');
        }

        // Options: rebuild (they are labels only; variants keep their own rows).
        $product->options()->each(fn ($o) => $o->delete());
        $valueIds = [];
        foreach (array_values($options) as $i => $option) {
            $opt = $product->options()->create(['name' => trim($option['name']), 'position' => $i]);
            foreach (array_values($option['values']) as $j => $value) {
                $valueIds[$opt->name][trim($value)] = $opt->values()->create(['value' => trim($value), 'colour' => $option['colours'][trim($value)] ?? null, 'position' => $j])->id;
            }
        }

        $photos = $product->images()->pluck('id')->all();
        $keep = [];
        foreach (array_values($variants) as $position => $data) {
            $variant = isset($data['id'])
                ? ProductVariant::query()->where('product_id', $product->id)->find($data['id'])
                : null;
            $variant ??= new ProductVariant(['product_id' => $product->id]);
            if ($variant->exists && ($data['keep_cost'] ?? false)) {
                unset($data['cost_price']);
            }

            $variant->fill([
                'product_id' => $product->id,
                'title' => trim($data['title']),
                'sku' => filled($data['sku'] ?? null) ? Str::upper(trim($data['sku'])) : null,
                'price' => (int) $data['price'],
                'compare_at_price' => $data['compare_at_price'] ?? null,
                'is_active' => (bool) ($data['is_active'] ?? true),
                'position' => $position,
                ...Arr::only($data, ['cost_price', 'weight_grams', 'low_stock_threshold']),
            ]);
            if (array_key_exists('image_id', $data)) {
                $variant->image_id = in_array($data['image_id'], $photos, true) ? $data['image_id'] : null; // only this product's photos
            }
            $variant->save();

            $ids = [];
            foreach (array_values($options) as $i => $option) {
                $value = trim($data['values'][$i] ?? '');
                if (isset($valueIds[trim($option['name'])][$value])) {
                    $ids[] = $valueIds[trim($option['name'])][$value];
                }
            }
            $variant->optionValues()->sync($ids);

            $this->setStock($product, $variant, (int) ($data['stock'] ?? 0), $variant->wasRecentlyCreated ? null : ($data['stock_change'] ?? null));
            $keep[] = $variant->id;
        }

        foreach (ProductVariant::query()->where('product_id', $product->id)->whereNotIn('id', $keep)->get() as $gone) {
            if ($gone->stock > 0) {
                $this->inventory->adjust($product, $gone, -$gone->stock, 'correction', null, 'Variation removed');
            }
            $gone->delete();
        }

        $this->refreshFromVariants($product);
    }

    /** Copy the cheapest active variation and the total stock onto the product, for listings and sorting. */
    public function refreshFromVariants(Product $product): void
    {
        $active = ProductVariant::query()->where('product_id', $product->id)->where('is_active', true)->orderBy('price')->first()
            ?? ProductVariant::query()->where('product_id', $product->id)->orderBy('price')->first();
        $product->forceFill([
            'price' => $active->price ?? 0,
            'compare_at_price' => $active?->compare_at_price,
            'stock' => (int) ProductVariant::query()->where('product_id', $product->id)->sum('stock'),
        ])->save();
    }

    private function clearVariants(Product $product): void
    {
        $product->options()->each(fn ($o) => $o->delete());
        $product->variants()->delete();
        $product->bundleItems()->delete();
    }

    /** @param array<int, array{product_id: int, variant_id?: int|null, quantity: int}> $items */
    private function syncBundle(Product $product, array $items, ?int $ownStock, ?int $change): void
    {
        $product->options()->each(fn ($o) => $o->delete());
        $product->variants()->delete();

        if ($items === []) {
            throw new InvalidArgumentException('A bundle needs at least one component product.');
        }

        $product->bundleItems()->delete();
        foreach ($items as $item) {
            $component = Product::query()->findOrFail($item['product_id']);
            if ($component->id === $product->id || $component->isBundle()) {
                throw new InvalidArgumentException('A bundle cannot contain itself or another bundle.');
            }
            $variantId = $item['variant_id'] ?? null;
            if ($variantId && ! $component->variants()->whereKey($variantId)->exists()) {
                throw new InvalidArgumentException('The selected variation does not belong to '.$component->name.'.');
            }
            if ($component->isVariable() && ! $variantId) {
                throw new InvalidArgumentException('Choose which variation of '.$component->name.' is in the bundle.');
            }
            BundleItem::query()->create([
                'bundle_product_id' => $product->id,
                'component_product_id' => $component->id,
                'component_variant_id' => $variantId,
                'quantity' => max(1, (int) $item['quantity']),
            ]);
        }

        if ($product->bundle_stock_mode === 'own' && $ownStock !== null) {
            $this->setStock($product, null, $ownStock, $change);
        }
    }
}
