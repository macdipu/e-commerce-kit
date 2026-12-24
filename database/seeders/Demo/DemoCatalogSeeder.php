<?php

namespace Database\Seeders\Demo;

use App\Domain\Catalog\Actions\SaveProduct;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Services\ImageProcessor;
use App\Domain\Settings\AppMode;
use Illuminate\Database\Seeder;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * Ten demo products (+ one combo bundle) for a Bangladeshi grocery store.
 * Names, descriptions and images are original sample content.
 */
class DemoCatalogSeeder extends Seeder
{
    public function run(SaveProduct $saver, ImageProcessor $images): void
    {
        AppMode::assertDemo('Demo catalog');

        if (Product::query()->exists()) {
            return; // never touch a catalog that already has products
        }

        if (DemoShop::current()) { // DEMO_SHOP=toys or clothing
            $this->call(DemoShopCatalogSeeder::class);

            return;
        }

        // [name, Bangla description, illustration (photos/categories/*.png, see photos/CREDITS.md), parent, show on home]
        $categories = [];
        foreach ([
            ['Oil & Ghee', 'তেল ও ঘি', 'oil', null, true],
            ['Honey', 'মধু ও গুড়', 'honey', null, true],
            ['Dates & Nuts', 'খেজুর ও বাদাম', 'dates', null, true],
            ['Spices', 'মসলা', 'spices', null, true],
            ['Rice & Dal', 'চাল ও ডাল', 'rice', null, false],
            ['Beverage', 'চা ও কফি', 'beverage', null, false],
            ['Seeds', 'বীজ ও শস্য', 'seeds', null, false],
            ['Pickles', 'আচার', 'pickles', null, false],
            ['Snacks', 'স্ন্যাকস', 'snacks', null, false],
            ['Organic', 'অর্গানিক', 'organic', null, false],
            ['Whole Spices', 'আস্ত মসলা', 'whole-spices', 'Spices', false],
            ['Ground Spices', 'গুঁড়া মসলা', 'ground-spices', 'Spices', false],
            ['Nuts', 'বাদাম', 'nuts', 'Dates & Nuts', false],
            ['Gur & Sugar', 'চিনি ও গুড়', 'sugar', 'Honey', false],
        ] as $i => [$name, $bn, $photoKey, $parent, $onHome]) {
            $category = new Category([
                'name' => $name,
                'slug' => Str::slug($name),
                'description' => $bn,
                'position' => $i,
                'is_active' => true,
                'show_on_home' => $onHome,
                'parent_id' => $parent ? $categories[$parent]->id : null,
            ]);
            $photo = __DIR__.'/photos/categories/'.$photoKey.'.png';
            if (is_file($photo)) {
                $category->image_path = $images->store($photo, 'categories', ['card' => 480])['path'];
            }
            $category->save();
            $categories[$name] = $category;
        }

        $tmp = storage_path('app/demo-images');
        if (! is_dir($tmp)) {
            mkdir($tmp, 0775, true);
        }

        foreach ($this->products() as $i => $data) {
            $product = $saver->handle(null, [
                'attributes' => [
                    'type' => $data['type'],
                    'name' => $data['name'],
                    'slug' => '',
                    'sku' => $data['sku'],
                    'short_description' => $data['short'],
                    'description' => $data['description'],
                    'price' => $data['price'] ?? 0,
                    'compare_at_price' => $data['compare'] ?? null,
                    'track_stock' => true,
                    'low_stock_threshold' => 5,
                    'allow_backorder' => false,
                    'bundle_stock_mode' => 'components',
                    'status' => 'active',
                    'is_featured' => $data['featured'] ?? false,
                    'unit_label' => $data['unit'] ?? null,
                    'position' => $i,
                ],
                'stock' => $data['stock'] ?? 0,
                'category_ids' => array_map(fn ($c) => $categories[$c]->id, $data['categories']),
                'tags' => $data['tags'] ?? [],
                'options' => $data['options'] ?? [],
                'variants' => $data['variants'] ?? [],
                'bundle_items' => array_map(fn ($b) => [
                    'product_id' => Product::query()->where('sku', $b[0])->value('id'),
                    'variant_id' => $b[1] ? Product::query()->where('sku', $b[0])->first()?->variants()->where('title', $b[1])->value('id') : null,
                    'quantity' => $b[2],
                ], $data['bundle'] ?? []),
            ]);

            // Real public-domain photo when one ships with the demo (photos/CREDITS.md), else a drawn one.
            $photo = __DIR__.'/photos/products/'.($data['photo'] ?? $product->slug).'.jpg';
            $file = is_file($photo) ? $photo
                : DemoImageFactory::make(...[...($data['image'] ?? ['pouch', ['#fafaf9', '#e7e5e4'], '#a8a29e', '#57534e']), $tmp.'/'.$product->slug.'.png']);
            $stored = $images->store($file, 'products');
            $product->images()->create([...Arr::only($stored, ['path', 'sizes', 'width', 'height']), 'alt' => $product->name, 'position' => 0]);
            if ($file !== $photo) {
                @unlink($file);
            }

            // Spread publish dates so only the newest few show the "New Arrival" badge.
            $product->forceFill(['sold_count' => 20 + crc32($product->slug) % 381, 'published_at' => now()->subDays(max(1, 40 - $i * 4))])->save();
        }

        @rmdir($tmp);
        cache()->forget('storefront.nav-categories');
    }

    /** @return list<array<string, mixed>> */
    private function products(): array
    {
        $desc = fn (string $intro, array $points) => '<p>'.$intro.'</p><h3>Why you will love it</h3><ul>'
            .implode('', array_map(fn ($p) => '<li>'.$p.'</li>', $points)).'</ul>'
            .'<p><em>Sample product for the E-Commerce Kit demo store.</em></p>';

        return [
            [
                'type' => 'variable', 'name' => 'Cold-Pressed Mustard Oil', 'sku' => 'OIL-MUS', 'categories' => ['Oil & Ghee'],
                'short' => 'Traditional ghani-pressed mustard oil with a strong, authentic aroma.', 'featured' => true, 'tags' => ['best-seller'],
                'description' => $desc('Slowly pressed from selected mustard seeds in a wooden ghani, without heat or chemicals.', ['Rich, pungent flavour for bhorta and fish curry', 'No added colour or preservatives', 'Packed in food-grade bottles']),
                'options' => [['name' => 'Size', 'values' => ['1 Ltr', '2 Ltr', '5 Ltr']]],
                'variants' => [
                    ['title' => '1 Ltr', 'values' => ['1 Ltr'], 'sku' => 'OIL-MUS-1L', 'price' => 32000, 'compare_at_price' => 35000, 'stock' => 60],
                    ['title' => '2 Ltr', 'values' => ['2 Ltr'], 'sku' => 'OIL-MUS-2L', 'price' => 62000, 'compare_at_price' => 68000, 'stock' => 40],
                    ['title' => '5 Ltr', 'values' => ['5 Ltr'], 'sku' => 'OIL-MUS-5L', 'price' => 150000, 'compare_at_price' => 165000, 'stock' => 25],
                ],
                'image' => ['bottle', ['#fef3c7', '#fde68a'], '#d97706', '#78350f'],
            ],
            [
                'type' => 'variable', 'name' => 'Sundarbans Wild Honey', 'sku' => 'HON-SUN', 'categories' => ['Honey'],
                'short' => 'Raw honey collected from wild hives in the mangrove forest.', 'featured' => true, 'tags' => ['raw', 'best-seller'],
                'description' => $desc('Collected by traditional mouals during the spring season and filtered without heating.', ['Naturally rich in enzymes', 'Light floral taste from khalisha flowers', 'Lab-tested for purity']),
                'options' => [['name' => 'Weight', 'values' => ['500 g', '1 kg']]],
                'variants' => [
                    ['title' => '500 g', 'values' => ['500 g'], 'sku' => 'HON-SUN-500', 'price' => 65000, 'compare_at_price' => 75000, 'stock' => 35],
                    ['title' => '1 kg', 'values' => ['1 kg'], 'sku' => 'HON-SUN-1K', 'price' => 125000, 'compare_at_price' => 145000, 'stock' => 20],
                ],
                'image' => ['jar', ['#fffbeb', '#fde68a'], '#f59e0b', '#92400e'],
            ],
            [
                'type' => 'variable', 'name' => 'Pure Cow Ghee', 'sku' => 'GHE-COW', 'categories' => ['Oil & Ghee'],
                'short' => 'Granular, aromatic ghee made the traditional way from cow milk butter.', 'featured' => true,
                'description' => $desc('Slow-cooked from cultured butter for a nutty aroma and golden granules.', ['Perfect for polao, paratha and sweets', 'No vegetable fat mixed', 'Glass jar packaging']),
                'options' => [['name' => 'Weight', 'values' => ['400 g', '800 g']]],
                'variants' => [
                    ['title' => '400 g', 'values' => ['400 g'], 'sku' => 'GHE-COW-400', 'price' => 72000, 'stock' => 30],
                    ['title' => '800 g', 'values' => ['800 g'], 'sku' => 'GHE-COW-800', 'price' => 140000, 'compare_at_price' => 150000, 'stock' => 18],
                ],
                'image' => ['jar', ['#fefce8', '#fef08a'], '#eab308', '#713f12'],
            ],
            [
                'type' => 'variable', 'name' => 'Chinigura Aromatic Rice', 'sku' => 'RIC-CHI', 'categories' => ['Rice & Dal'],
                'short' => 'Small-grain fragrant rice from northern Bangladesh, ideal for polao and payesh.', 'featured' => true,
                'description' => $desc('Carefully cleaned and sorted small-grain aromatic rice.', ['Strong natural fragrance', 'Stays separate after cooking', 'Sorted to remove broken grains']),
                'options' => [['name' => 'Weight', 'values' => ['1 kg', '5 kg']]],
                'variants' => [
                    ['title' => '1 kg', 'values' => ['1 kg'], 'sku' => 'RIC-CHI-1K', 'price' => 16000, 'stock' => 100],
                    ['title' => '5 kg', 'values' => ['5 kg'], 'sku' => 'RIC-CHI-5K', 'price' => 78000, 'compare_at_price' => 80000, 'stock' => 40],
                ],
                'image' => ['sack', ['#fafaf9', '#e7e5e4'], '#d6d3d1', '#15803d'],
            ],
            [
                'type' => 'simple', 'name' => 'Premium Medjool Dates', 'sku' => 'DAT-MED-500', 'unit' => '500 g', 'categories' => ['Dates & Nuts'],
                'short' => 'Large, soft dates with a caramel-like sweetness.', 'price' => 95000, 'compare' => 110000, 'stock' => 45, 'tags' => ['ramadan'],
                'description' => $desc('Hand-selected large dates, packed fresh.', ['Soft and juicy texture', 'Natural energy for iftar', 'Resealable pouch']),
                'image' => ['pouch', ['#fdf4ff', '#f5d0fe'], '#7c2d12', '#451a03'],
            ],
            [
                'type' => 'variable', 'name' => 'Mixed Nuts', 'sku' => 'NUT-MIX', 'categories' => ['Nuts'],
                'short' => 'Almonds, cashews, pistachios and raisins — a healthy everyday snack.',
                'description' => $desc('A balanced mix of premium nuts and dried fruit.', ['No added salt or sugar', 'Great for kids’ tiffin', 'Stays fresh in a zip pouch']),
                'options' => [['name' => 'Weight', 'values' => ['250 g', '500 g']]],
                'variants' => [
                    ['title' => '250 g', 'values' => ['250 g'], 'sku' => 'NUT-MIX-250', 'price' => 42000, 'stock' => 50],
                    ['title' => '500 g', 'values' => ['500 g'], 'sku' => 'NUT-MIX-500', 'price' => 80000, 'compare_at_price' => 84000, 'stock' => 30],
                ],
                'image' => ['pouch', ['#ecfdf5', '#a7f3d0'], '#a16207', '#065f46'],
            ],
            [
                'type' => 'simple', 'name' => 'Red Lentils (Moshur Dal)', 'sku' => 'DAL-MOS-1K', 'unit' => '1 kg', 'categories' => ['Rice & Dal'],
                'short' => 'Clean, quick-cooking red lentils for everyday dal.', 'price' => 14000, 'stock' => 120,
                'description' => $desc('Machine-sorted and stone-free red lentils.', ['Cooks soft in 15 minutes', 'High in protein', 'Sealed for freshness']),
                'image' => ['sack', ['#fff7ed', '#fed7aa'], '#fdba74', '#c2410c'],
            ],
            [
                'type' => 'simple', 'name' => 'Black Seed Oil (Kalojira)', 'sku' => 'OIL-KAL-100', 'unit' => '100 ml', 'categories' => ['Oil & Ghee'],
                'short' => 'Cold-pressed oil from black cumin seeds.', 'price' => 35000, 'compare' => 40000, 'stock' => 4,
                'description' => $desc('Pressed from fresh nigella seeds at low temperature.', ['Traditionally used as a daily tonic', 'Dark glass bottle protects from light', 'No additives']),
                'image' => ['bottle', ['#f5f5f4', '#d6d3d1'], '#292524', '#b45309'],
            ],
            [
                'type' => 'simple', 'name' => 'Date Palm Jaggery (Khejur Gur)', 'sku' => 'GUR-KHE-1K', 'unit' => '1 kg', 'categories' => ['Gur & Sugar'],
                'short' => 'Seasonal patali gur from date palm sap, made in winter.', 'price' => 45000, 'stock' => 0, 'tags' => ['seasonal'],
                'description' => $desc('Fresh winter sap cooked slowly over a wood fire.', ['Rich, smoky sweetness', 'Perfect for pitha and payesh', 'Limited seasonal batch']),
                'image' => ['block', ['#fef2f2', '#fecaca'], '#92400e', '#b45309'],
            ],
            [
                'type' => 'simple', 'name' => 'Turmeric Powder', 'sku' => 'SPC-TUR-200', 'unit' => '200 g', 'categories' => ['Ground Spices'],
                'short' => 'Bright, earthy turmeric ground from sun-dried roots.', 'price' => 12000, 'stock' => 80,
                'description' => $desc('Ground in small batches from local turmeric.', ['Deep natural colour', 'No artificial colour added', 'Airtight pouch']),
                'image' => ['pouch', ['#fefce8', '#fde047'], '#ca8a04', '#a16207'],
            ],

            // Simple products, several per photo: shops list each pack size as its own product.
            ...array_map(fn ($p) => [
                'type' => 'simple', 'name' => $p[0], 'sku' => $p[1], 'unit' => $p[2], 'categories' => [$p[3]], 'photo' => $p[4],
                'price' => $p[5], 'compare' => $p[6], 'stock' => $p[7], 'short' => $p[8],
                'description' => $desc($p[8], ['Carefully sourced and checked before packing', 'Freshly packed in food-grade packaging', 'Cash on delivery all over Bangladesh']),
            ], [
                ['Arabica Coffee Beans', 'BEV-COF-250', '250 g', 'Beverage', 'coffee-beans', 65000, 72000, 40, 'Medium-roast whole beans with chocolate notes.'],
                ['Ground Coffee', 'BEV-GRC-200', '200 g', 'Beverage', 'ground-coffee', 55000, 60000, 35, 'Fresh-ground coffee for filter and French press.'],
                ['Green Tea', 'BEV-GRT-100', '100 g', 'Beverage', 'green-tea', 28000, null, 60, 'Light, refreshing green tea leaves.'],
                ['Cinnamon Sticks', 'SPC-CIN-100', '100 g', 'Whole Spices', 'cinnamon-sticks', 18000, null, 70, 'Sweet, aromatic cinnamon for tea and biryani.'],
                ['Premium Cinnamon', 'SPC-CIP-200', '200 g', 'Whole Spices', 'cinnamon-whole', 32000, 35000, 30, 'Thin, hand-rolled premium cinnamon quills.'],
                ['Black Pepper', 'SPC-PEP-100', '100 g', 'Whole Spices', 'black-pepper', 22000, null, 55, 'Bold, pungent whole black pepper.'],
                ['Red Chili Powder', 'SPC-CHI-200', '200 g', 'Ground Spices', 'red-chili-powder', 13000, 15000, 90, 'Bright red chili powder with balanced heat.'],
                ['Cashew Nuts', 'NUT-CAS-500', '500 g', 'Nuts', 'cashew-nuts', 85000, 90000, 25, 'Large, creamy whole cashews.'],
                ['Pistachio', 'NUT-PIS-250', '250 g', 'Nuts', 'pistachio', 70000, null, 20, 'Naturally opened, lightly salted pistachios.'],
                ['Roasted Pistachio', 'NUT-PIR-500', '500 g', 'Nuts', 'roasted-pistachio', 135000, 145000, 12, 'Slow-roasted pistachios, crunchy and fresh.'],
                ['Flax Seeds', 'SED-FLX-250', '250 g', 'Seeds', 'flax-seeds', 15000, null, 50, 'Omega-rich flax seeds for smoothies and baking.'],
                ['Rolled Oats', 'SED-OAT-500', '500 g', 'Seeds', 'rolled-oats', 24000, 26000, 45, 'Whole-grain rolled oats for a healthy breakfast.'],
                ['Brown Sugar', 'SUG-BRN-1K', '1 kg', 'Gur & Sugar', 'brown-sugar', 16000, null, 80, 'Soft, moist brown sugar with a caramel taste.'],
                ['Brown Sugar Cubes', 'SUG-CUB-500', '500 g', 'Gur & Sugar', 'brown-sugar-cubes', 19000, null, 40, 'Brown sugar cubes for tea and coffee.'],
                ['Mustard Oil Family Pack', 'OIL-MUS-FP5', '5 Ltr', 'Oil & Ghee', 'cold-pressed-mustard-oil', 148000, 170000, 15, 'Five litres of ghani-pressed mustard oil at a family price.'],
                ['Cow Ghee Family Pack', 'GHE-COW-FP1', '1 kg', 'Oil & Ghee', 'pure-cow-ghee', 175000, 185000, 10, 'One kilogram of granular cow ghee.'],
                ['Ajwa Dates', 'DAT-AJW-1K', '1 kg', 'Dates & Nuts', 'premium-medjool-dates', 180000, 200000, 18, 'Soft, dark Ajwa dates, a Ramadan favourite.'],
                ['Chinigura Rice Family Pack', 'RIC-CHI-FP10', '10 kg', 'Rice & Dal', 'chinigura-aromatic-rice', 150000, 160000, 20, 'Ten kilograms of aromatic Chinigura rice.'],
                ['Mixed Pickle Combo', 'PIC-MIX-4', '4 jars', 'Pickles', 'mixed-pickle-jars', 75000, 82000, 25, 'Four home-style pickles in one combo.'],
                ['Mango Pickle', 'PIC-MNG-400', '400 g', 'Pickles', 'pickle-jar', 35000, 40000, 40, 'Tangy, spicy mango pickle made in mustard oil.'],
                ['Garlic Pickle', 'PIC-GAR-400', '400 g', 'Pickles', 'pickle-jar', 38000, null, 30, 'Garlic cloves pickled with whole spices.'],
                ['Classic Potato Chips', 'SNK-CHP-100', '100 g', 'Snacks', 'potato-chips', 8000, null, 120, 'Thin, crispy potato chips, lightly salted.'],
                ['Spicy Potato Chips', 'SNK-SPC-100', '100 g', 'Snacks', 'crispy-chips', 9000, 10000, 100, 'Crunchy chips with a chilli kick.'],
                ['Homemade Cookies', 'SNK-COK-250', '250 g', 'Snacks', 'homemade-cookies', 25000, 28000, 35, 'Soft-baked cookies made with brown sugar.'],
                ['Seasonal Fruit Basket', 'ORG-FRT-BSK', '3 kg', 'Organic', 'fruit-basket', 120000, null, 10, 'A basket of fresh seasonal fruit.'],
                ['Organic Vegetable Basket', 'ORG-VEG-BSK', '5 kg', 'Organic', 'vegetable-basket', 90000, 100000, 12, 'Farm-fresh vegetables grown without chemicals.'],
                ['Organic Onions', 'ORG-ONI-1K', '1 kg', 'Organic', 'organic-onions', 9000, null, 80, 'Sweet, juicy onions from organic farms.'],
                ['Organic Root Vegetables', 'ORG-ROT-2K', '2 kg', 'Organic', 'root-vegetables', 15000, 17000, 40, 'Radish, carrot, sweet potato and more.'],
            ]),
            [
                'type' => 'bundle', 'name' => 'Healthy Kitchen Combo', 'sku' => 'CMB-KITCHEN', 'categories' => ['Oil & Ghee', 'Honey'],
                'short' => 'Mustard oil 1 Ltr + Sundarbans honey 500 g + cow ghee 400 g at a special price.',
                'price' => 160000, 'compare' => 169000, 'featured' => true, 'tags' => ['combo'],
                'description' => $desc('Our three most loved kitchen essentials in one box.', ['Save on the combo price', 'Great as a gift', 'Delivered together']),
                'bundle' => [['OIL-MUS', '1 Ltr', 1], ['HON-SUN', '500 g', 1], ['GHE-COW', '400 g', 1]],
                'image' => ['combo', ['#ecfdf5', '#bbf7d0'], '#d97706', '#0f766e'],
            ],
        ];
    }
}
