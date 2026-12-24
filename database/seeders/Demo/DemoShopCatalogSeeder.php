<?php

namespace Database\Seeders\Demo;

use App\Domain\Catalog\Actions\SaveProduct;
use App\Domain\Catalog\Enums\DetailKind;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductDetail;
use App\Domain\Catalog\Models\ProductImage;
use App\Domain\Catalog\Services\ImageProcessor;
use App\Domain\Settings\AppMode;
use App\Domain\ShopTypes\ShopTypes;
use Illuminate\Database\Seeder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Categories and products of the demo shops described by a DemoShop class (toys, clothing). */
class DemoShopCatalogSeeder extends Seeder
{
    private const SIZE_NOTE = 'Sample sizes for this demo shop, not real measurements. Measure your own products and change them.';

    public function __construct(private SaveProduct $saver, private ImageProcessor $images) {}

    public function run(): void
    {
        AppMode::assertDemo('Demo catalog');

        $shop = DemoShop::current();
        if (! $shop || Product::query()->exists()) {
            return; // never touch a catalog that already has products
        }

        app(ShopTypes::class)->apply($shop->type());
        $this->fillTables($shop->tables());

        $categories = Category::query()->get()->keyBy('name');
        foreach ($shop->categoryPictures() as $name => $look) {
            if (($category = $categories->get($name)) && ! $category->image_path) {
                $category->update(['image_path' => $this->draw($look[0], null, $look[1], $look[2], 'categories', ['card' => 480])['path']]);
            }
        }

        $details = ProductDetail::query()->with('choices')->get()->keyBy('name');
        foreach ($shop->products() as $i => $data) {
            $product = $this->saver->handle(null, $this->input($data, $i, $categories, $details));
            $this->addPhotos($product, $data);

            // Spread publish dates so only the newest few show the "New Arrival" badge.
            $product->forceFill(['sold_count' => 20 + crc32($product->slug) % 381, 'published_at' => now()->subDays(max(1, 40 - $i * 4))])->save();
        }
        cache()->forget('storefront.nav-categories');
    }

    /** Only tables nobody has filled in yet. @param array<string, list<list<string>>> $tables */
    private function fillTables(array $tables): void
    {
        foreach (ProductDetail::query()->where('kind', 'table')->whereIn('name', array_keys($tables))->get() as $spec) {
            if (! ProductDetail::tableFilledIn($spec->standard_table)) {
                $spec->update(['standard_table' => ['columns' => $spec->standard_table['columns'] ?? [], 'rows' => $tables[$spec->name], 'note' => self::SIZE_NOTE]]);
            }
        }
    }

    /**
     * What SaveProduct expects.
     *
     * @param  array<string, mixed>  $data
     * @param  Collection<string, Category>  $categories
     * @param  Collection<string, ProductDetail>  $details
     * @return array<string, mixed>
     */
    private function input(array $data, int $position, Collection $categories, Collection $details): array
    {
        $colours = $data['colours'] ?? [];
        $sizes = $data['sizes'] ?? [];
        $variants = [];
        foreach ($colours ? array_keys($colours) : [null] as $colour) {
            foreach ($sizes ?: [null] as $size) {
                $values = array_values(array_filter([$colour, $size], fn ($v) => $v !== null));
                $title = implode(' / ', $values);
                $variants[] = [
                    'title' => $title, 'values' => $values, 'sku' => $data['sku'].'-'.Str::slug($title),
                    'price' => $data['price'], 'compare_at_price' => $data['compare'] ?? null, 'cost_price' => $data['cost'],
                    'stock' => $data['stock_for'][$title] ?? $data['stock'] ?? 0,
                ];
            }
        }
        $variable = $colours || $sizes;

        return [
            'attributes' => [
                'type' => isset($data['bundle']) ? 'bundle' : ($variable ? 'variable' : 'simple'),
                'name' => $data['name'], 'slug' => '', 'sku' => $data['sku'], 'brand' => $data['brand'],
                'short_description' => $data['short'],
                'description' => '<p>'.$data['intro'].'</p><h3>Why you will love it</h3><ul>'
                    .implode('', array_map(fn ($p) => '<li>'.$p.'</li>', $data['points'])).'</ul>'
                    .'<p><em>Sample product for the E-Commerce Kit demo store.</em></p>',
                'price' => $data['price'], 'compare_at_price' => $data['compare'] ?? null, 'cost_price' => $data['cost'],
                'track_stock' => true, 'low_stock_threshold' => 5, 'allow_backorder' => false, 'bundle_stock_mode' => 'components',
                'status' => 'active', 'is_featured' => $data['featured'] ?? false, 'position' => $position,
            ],
            'stock' => $data['stock'] ?? 0,
            'category_ids' => $categories->whereIn('name', $data['categories'])->pluck('id')->all(),
            'tags' => $data['tags'] ?? [],
            'options' => array_values(array_filter([
                $colours ? ['name' => 'Colour', 'values' => array_keys($colours), 'colours' => array_map(fn ($look) => $look[0], $colours)] : null,
                $sizes ? ['name' => $data['option'] ?? 'Size', 'values' => $sizes] : null,
            ])),
            'variants' => $variable ? $variants : [],
            'bundle_items' => array_map(function (array $item) {
                $part = Product::query()->with('variants')->where('sku', $item[0])->firstOrFail();

                return ['product_id' => $part->id, 'variant_id' => $item[1] ? $part->variants->firstWhere('title', $item[1])?->id : null, 'quantity' => $item[2]];
            }, $data['bundle'] ?? []),
            'details' => $this->answers($data['details'], $details),
        ];
    }

    /**
     * @param  array<string, mixed>  $answers  detail name => choice labels, true/false or text
     * @param  Collection<string, ProductDetail>  $details
     * @return array<int, mixed>
     */
    private function answers(array $answers, Collection $details): array
    {
        $result = [];
        foreach ($answers as $name => $answer) {
            if ($detail = $details->get($name)) {
                $result[$detail->id] = match ($detail->kind) {
                    DetailKind::Choice => $detail->choices->whereIn('label', (array) $answer)->pluck('id')->all(),
                    DetailKind::YesNo => $answer ? '1' : '0',
                    default => $answer,
                };
            }
        }

        return $result;
    }

    /** One photo, or one for each colour linked to the variations of that colour. @param array<string, mixed> $data */
    private function addPhotos(Product $product, array $data): void
    {
        $looks = $data['colours'] ?? ['' => $data['look']];
        $position = 0;
        foreach ($looks as $colour => [$main, $accent]) {
            $stored = $this->draw($data['drawing'], $data['background'], $main, $accent, 'products', ProductImage::SIZES);
            $image = $product->images()->create([
                ...Arr::only($stored, ['path', 'sizes', 'width', 'height']),
                'alt' => $product->name.($colour === '' ? '' : ' - '.$colour), 'position' => $position++,
            ]);
            if ($colour !== '') {
                $product->variants()->whereHas('optionValues', fn ($q) => $q->where('value', $colour))->update(['image_id' => $image->id]);
            }
        }
    }

    /**
     * @param  array{0: string, 1: string}|null  $background
     * @param  array<string, int>  $sizes
     * @return array{path: string, sizes: array<string, string>, width: int, height: int}
     */
    private function draw(string $drawing, ?array $background, string $main, string $accent, string $folder, array $sizes): array
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'demo');
        try {
            return $this->images->store(DemoImageFactory::illustration($drawing, $background, $main, $accent, $file), $folder, $sizes);
        } finally {
            @unlink($file);
        }
    }
}
