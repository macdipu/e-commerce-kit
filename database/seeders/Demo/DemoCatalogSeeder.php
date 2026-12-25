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
use App\Domain\Support\Slugger;
use Illuminate\Database\Seeder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Categories and products of the demo shop (DemoShop). */
class DemoCatalogSeeder extends Seeder
{
    /** Specifications copied from the Toys examples (database/shop-types/toys.php). */
    private const DETAILS = ['Age', 'Material', 'Needs batteries', 'Contains small parts', 'Players'];

    /** Pictures drawn in this run: products with the same look share the files. @var array<string, array{path: string, sizes: array<string, string>, width: int, height: int}> */
    private array $drawn = [];

    public function __construct(private SaveProduct $saver, private ImageProcessor $images) {}

    public function run(): void
    {
        AppMode::assertDemo('Demo catalog');

        if (Product::query()->exists()) {
            return; // never touch a catalog that already has products
        }

        app(ShopTypes::class)->apply('toys', ['details' => self::DETAILS]);
        $categories = $this->categories();
        ProductDetail::query()->where('name', 'Players')->first()?->categories()->sync($categories->where('name', 'Games & Puzzles')->pluck('id'));

        $details = ProductDetail::query()->with('choices')->get()->keyBy('name');
        foreach (DemoShop::products() as $i => $data) {
            $product = $this->saver->handle(null, $this->input($data, $i, $categories, $details));
            $this->addPhotos($product, $data);

            // Spread publish dates so only the newest few show the "New Arrival" badge.
            $product->forceFill(['sold_count' => 20 + crc32($product->slug) % 381, 'published_at' => now()->subDays(max(1, 120 - $i * 2))])->save();
        }
        cache()->forget('storefront.nav-categories');
    }

    /** @return Collection<string, Category> by name */
    private function categories(): Collection
    {
        $categories = Category::query()->get()->keyBy('name');
        $position = (int) $categories->max('position');
        foreach (DemoShop::categories() as $row) {
            [$name, $drawing, $main, $accent] = $row;
            $parent = $row[4] ?? null;
            $category = $categories->get($name) ?? Category::query()->create([
                'name' => $name, 'slug' => Slugger::unique(Category::class, $name), 'position' => ++$position, 'is_active' => true,
                'show_on_home' => $parent === null, 'parent_id' => $parent ? $categories->get($parent)?->id : null,
            ]);
            if (! $category->image_path) {
                $category->update(['image_path' => $this->draw($drawing, null, $main, $accent, 'categories', ['card' => 480])['path']]);
            }
            $categories->put($name, $category);
        }

        return $categories;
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
        $sizes = $data['sizes']; // name => price
        $variants = [];
        foreach ($colours ? array_keys($colours) : [null] as $colour) {
            foreach ($sizes ? array_keys($sizes) : [null] as $size) {
                $values = array_values(array_filter([$colour, $size], fn ($v) => $v !== null));
                $title = implode(' / ', $values);
                $price = $sizes[$size] ?? $data['price'];
                $variants[] = [
                    'title' => $title, 'values' => $values, 'sku' => $data['sku'].'-'.Str::slug($title),
                    'price' => $price, 'compare_at_price' => $data['compare'], 'cost_price' => self::cost($price), 'stock' => $data['stock'],
                ];
            }
        }
        $variable = $colours || $sizes;

        return [
            'attributes' => [
                'type' => isset($data['bundle']) ? 'bundle' : ($variable ? 'variable' : 'simple'),
                'name' => $data['name'], 'slug' => '', 'sku' => $data['sku'], 'brand' => $data['brand'],
                'short_description' => $data['short'],
                'description' => '<p>'.$data['short'].'</p><p><em>Sample product for the E-Commerce Kit demo store.</em></p>',
                'price' => $data['price'], 'compare_at_price' => $data['compare'], 'cost_price' => self::cost($data['price']),
                'track_stock' => true, 'low_stock_threshold' => 5, 'allow_backorder' => false, 'bundle_stock_mode' => 'components',
                'status' => 'active', 'is_featured' => $data['featured'] ?? false, 'position' => $position,
            ],
            'stock' => $data['stock'],
            'category_ids' => $categories->whereIn('name', $data['categories'])->pluck('id')->all(),
            'tags' => $data['tags'] ?? [],
            'options' => array_values(array_filter([
                $colours ? ['name' => 'Colour', 'values' => array_keys($colours), 'colours' => array_map(fn ($look) => $look[0], $colours)] : null,
                $sizes ? ['name' => $data['option'] ?? 'Size', 'values' => array_keys($sizes)] : null,
            ])),
            'variants' => $variable ? $variants : [],
            'bundle_items' => array_map(fn (string $sku) => [
                'product_id' => Product::query()->where('sku', $sku)->firstOrFail()->id, 'variant_id' => null, 'quantity' => 1,
            ], $data['bundle'] ?? []),
            'details' => $this->answers($data['details'], $details),
        ];
    }

    /** Made up: about two thirds of the price, in whole taka. */
    private static function cost(int $price): int
    {
        return intdiv($price * 65, 10000) * 100;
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
        [$drawing, $main, $accent, $background] = $data['look'];
        $looks = $data['colours'] ?? ['' => [$main, $accent]];
        $position = 0;
        foreach ($looks as $colour => [$main, $accent]) {
            $stored = $this->draw($drawing, $background, $main, $accent, 'products', ProductImage::SIZES);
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
        $key = serialize([$drawing, $background, $main, $accent]);
        if (isset($this->drawn[$key])) {
            return $this->drawn[$key];
        }
        $file = (string) tempnam(sys_get_temp_dir(), 'demo');
        try {
            return $this->drawn[$key] = $this->images->store(DemoImageFactory::illustration($drawing, $background, $main, $accent, $file), $folder, $sizes);
        } finally {
            @unlink($file);
        }
    }
}
