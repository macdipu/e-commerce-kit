<?php

namespace Database\Seeders\Demo;

/** DEMO_SHOP=clothing. Names, brands, texts and drawings are made up for HelloSquare. */
class DemoClothingShop extends DemoShop
{
    private const SIZES = ['S', 'M', 'L', 'XL'];

    public function type(): string
    {
        return 'clothing';
    }

    public function settings(): array
    {
        return [
            'business.name' => 'HelloSquare Fashion Demo',
            'business.site_name' => 'HelloSquare Fashion Demo',
            'business.tagline' => 'Comfortable clothes for the whole family, delivered across Bangladesh',
            'storefront.hero_title' => 'Clothes you will love to wear',
            'storefront.hero_subtitle' => 'T-shirts, panjabi, saree, kurti and shoes in your size and colour, delivered to your door.',
        ];
    }

    public function categoryPictures(): array
    {
        return [
            'Men' => ['shirt', '#7dd3fc', '#ffffff'],
            'T-shirts' => ['tshirt', '#ef4444', '#facc15'],
            'Shirts' => ['shirt', '#a7f3d0', '#ffffff'],
            'Panjabi' => ['panjabi', '#f8f5ec', '#b45309'],
            'Pants' => ['trousers', '#33508a', '#f5b81c'],
            'Women' => ['kurti', '#0d9488', '#facc15'],
            'Saree' => ['saree', '#c81e3a', '#e3b341'],
            'Salwar Kameez' => ['salwar', '#7e22ce', '#f472b6'],
            'Kurti' => ['kurti', '#ec4899', '#fde68a'],
            'Tops' => ['top', '#fbcfe8', '#ec2f8c'],
            'Kids' => ['kidsTshirt', '#38bdf8', '#facc15'],
            'Boys' => ['kidsTshirt', '#22c55e', '#facc15'],
            'Girls' => ['frock', '#f472b6', '#7e22ce'],
            'Shoes' => ['shoes', '#2563eb', '#f97316'],
            'Bags & Accessories' => ['handbag', '#9a5b34', '#e3b341'],
        ];
    }

    public function sizeCharts(): array
    {
        return [
            'Men’s clothes' => [['S', '38', '27'], ['M', '40', '28'], ['L', '42', '29'], ['XL', '44', '30'], ['XXL', '46', '31']],
            'Women’s clothes' => [['S', '34', '28', '40'], ['M', '36', '30', '41'], ['L', '38', '32', '42'], ['XL', '40', '34', '43']],
            'Children’s clothes' => [['2–3 years', '22', '16'], ['4–5 years', '24', '18'], ['6–7 years', '26', '20'], ['8–9 years', '28', '22']],
            'Shoes' => [['36', '22.5'], ['37', '23'], ['38', '24'], ['39', '24.5'], ['40', '25'], ['41', '26'], ['42', '26.5'], ['43', '27.5'], ['44', '28'], ['45', '29']],
        ];
    }

    public function products(): array
    {
        return [
            [
                'name' => 'Everyday Cotton T-shirt', 'sku' => 'TSH-DAY', 'brand' => 'Shutolipata', 'categories' => ['T-shirts'],
                'short' => 'A soft, breathable cotton T-shirt with a small chest pocket.', 'featured' => true, 'tags' => ['best-seller'],
                'intro' => 'The T-shirt you reach for every morning. Light enough for summer, strong enough for daily washing.',
                'points' => ['Soft combed cotton, 180 GSM', 'Collar keeps its shape after washing', 'Colour stays bright'],
                'price' => 45000, 'compare' => 55000, 'cost' => 27000, 'drawing' => 'tshirt', 'background' => ['#fefce8', '#fde68a'],
                'colours' => ['Black' => ['#2b2b2f', '#f97316'], 'Navy' => ['#1e2a5a', '#7dd3fc'], 'Maroon' => ['#7f1d1d', '#fcd34d'], 'White' => ['#ffffff', '#2563eb']],
                'sizes' => self::SIZES, 'stock' => 20, 'stock_for' => ['Black / XL' => 0, 'White / S' => 3],
                'details' => ['Fabric' => ['Cotton'], 'Fit' => ['Regular'], 'Occasion' => ['Everyday'], 'Washing' => 'Machine wash cold, dry in the shade'],
            ],
            [
                'name' => 'Classic Office Shirt', 'sku' => 'SHR-OFF', 'brand' => 'Shutolipata', 'categories' => ['Shirts'],
                'short' => 'A neat long-sleeve shirt that stays smooth through the working day.', 'featured' => true,
                'intro' => 'A clean collar, a chest pocket and an easy cut for the office and for meetings.',
                'points' => ['Cotton blend that irons quickly', 'Spare button inside', 'Curved hem, looks good tucked in or out'],
                'price' => 125000, 'compare' => 145000, 'cost' => 78000, 'drawing' => 'shirt', 'background' => ['#fff7ed', '#fed7aa'],
                'colours' => ['Sky Blue' => ['#93d5fa', '#ffffff'], 'White' => ['#ffffff', '#cbd5e1']],
                'sizes' => self::SIZES, 'stock' => 14,
                'details' => ['Fabric' => ['Mixed'], 'Fit' => ['Slim'], 'Occasion' => ['Office', 'Everyday'], 'Washing' => 'Machine wash, iron on medium heat'],
            ],
            [
                'name' => 'Festive Panjabi', 'sku' => 'PAN-FES', 'brand' => 'Meghrong', 'categories' => ['Panjabi'],
                'short' => 'A cotton panjabi with an embroidered placket for Eid and family days.', 'featured' => true, 'tags' => ['eid', 'best-seller'],
                'intro' => 'Comfortable cotton with neat embroidery on the collar, placket and cuffs.',
                'points' => ['Embroidered collar and placket', 'Side pockets', 'Light and airy for long days'],
                'price' => 185000, 'compare' => 220000, 'cost' => 118000, 'drawing' => 'panjabi', 'background' => ['#ecfdf5', '#a7f3d0'],
                'colours' => ['Off White' => ['#f8f5ec', '#b45309'], 'Maroon' => ['#7f1d1d', '#e3b341']],
                'sizes' => self::SIZES, 'stock' => 12,
                'details' => ['Fabric' => ['Cotton'], 'Fit' => ['Regular'], 'Occasion' => ['Eid', 'Party'], 'Washing' => 'Hand wash separately the first time'],
            ],
            [
                'name' => 'Comfort Denim Trousers', 'sku' => 'PNT-DEN', 'brand' => 'Shutolipata', 'categories' => ['Pants'],
                'short' => 'Five-pocket denim trousers with a little stretch.',
                'intro' => 'Strong denim that moves with you, for travel, class and the weekend.',
                'points' => ['Soft stretch denim', 'Strong double stitching', 'Deep front pockets'],
                'price' => 145000, 'cost' => 92000, 'drawing' => 'trousers', 'background' => ['#f5f5f4', '#d6d3d1'],
                'colours' => ['Dark Blue' => ['#2b4a86', '#f5b81c'], 'Khaki' => ['#c3b091', '#7b4a2b']],
                'sizes' => self::SIZES, 'stock' => 15,
                'details' => ['Fabric' => ['Denim'], 'Fit' => ['Slim'], 'Occasion' => ['Everyday'], 'Washing' => 'Wash inside out in cold water'],
            ],
            [
                'name' => 'Golden Border Saree', 'sku' => 'SAR-GLD', 'brand' => 'Meghrong', 'categories' => ['Saree'],
                'short' => 'A soft silk-blend saree with a golden border and a matching blouse piece.', 'featured' => true, 'tags' => ['eid', 'best-seller'],
                'intro' => 'Light to wear, easy to drape and bright enough for every celebration.',
                'points' => ['12 hands long', 'Blouse piece included', 'Golden border and tassels'],
                'price' => 285000, 'compare' => 340000, 'cost' => 190000, 'drawing' => 'saree', 'background' => ['#fffbeb', '#fde68a'],
                'colours' => ['Red' => ['#c81e3a', '#e3b341'], 'Bottle Green' => ['#0b5d45', '#e3b341'], 'Royal Blue' => ['#2546d8', '#f0c75e']],
                'stock' => 9, 'details' => ['Fabric' => ['Silk', 'Mixed'], 'Occasion' => ['Wedding', 'Party', 'Eid'], 'Washing' => 'Dry clean'],
            ],
            [
                'name' => 'Flower Print Kurti', 'sku' => 'KUR-FLW', 'brand' => 'Meghrong', 'categories' => ['Kurti'],
                'short' => 'An easy A-line kurti with a flower print and a bright border.', 'featured' => true,
                'intro' => 'Pretty enough for a visit, comfortable enough for a whole day outside.',
                'points' => ['Soft, breathable fabric', 'Three-quarter sleeves', 'Goes well with leggings or jeans'],
                'price' => 95000, 'compare' => 115000, 'cost' => 58000, 'drawing' => 'kurti', 'background' => ['#fdf2f8', '#fbcfe8'],
                'colours' => ['Teal' => ['#0d9488', '#facc15'], 'Purple' => ['#7e22ce', '#f9a8d4']],
                'sizes' => self::SIZES, 'stock' => 13,
                'details' => ['Fabric' => ['Cotton'], 'Fit' => ['Regular'], 'Occasion' => ['Everyday', 'Office'], 'Washing' => 'Machine wash cold'],
            ],
            [
                'name' => 'Three-Piece Salwar Kameez', 'sku' => 'SAL-3PC', 'brand' => 'Meghrong', 'categories' => ['Salwar Kameez'],
                'short' => 'Stitched kameez, salwar and a soft matching orna.',
                'intro' => 'A complete set, ready to wear from the first day.',
                'points' => ['Kameez, salwar and orna together', 'Soft georgette orna', 'Ready stitched'],
                'price' => 195000, 'compare' => 225000, 'cost' => 128000, 'drawing' => 'salwar', 'look' => ['#1d4ed8', '#fb7185'], 'background' => ['#eff6ff', '#bfdbfe'],
                'sizes' => self::SIZES, 'stock' => 8,
                'details' => ['Fabric' => ['Cotton', 'Georgette'], 'Fit' => ['Regular'], 'Occasion' => ['Party', 'Eid'], 'Washing' => 'Hand wash in cold water'],
            ],
            [
                'name' => 'Summer Flower Top', 'sku' => 'TOP-SUM', 'brand' => 'Meghrong', 'categories' => ['Tops'],
                'short' => 'A light top with soft frilled sleeves and a belt line.',
                'intro' => 'Cool and loose for hot days, with a cheerful print.',
                'points' => ['Light linen blend', 'Loose, easy cut', 'Dries fast'],
                'price' => 75000, 'cost' => 45000, 'drawing' => 'top', 'look' => ['#fbcfe8', '#ec2f8c'], 'background' => ['#f0fdfa', '#99f6e4'],
                'sizes' => ['S', 'M', 'L'], 'stock' => 16,
                'details' => ['Fabric' => ['Linen', 'Mixed'], 'Fit' => ['Loose'], 'Occasion' => ['Everyday'], 'Washing' => 'Machine wash cold'],
            ],
            [
                'name' => 'Boys’ Star T-shirt', 'sku' => 'KID-STR', 'brand' => 'Chotomoni Wear', 'categories' => ['Boys'],
                'short' => 'A soft T-shirt with a big star, made for running and playing.',
                'intro' => 'Bright, soft and strong enough for the playground.',
                'points' => ['Soft cotton that does not itch', 'Print does not crack', 'Easy to pull on'],
                'price' => 38000, 'compare' => 42000, 'cost' => 21000, 'drawing' => 'kidsTshirt', 'look' => ['#38bdf8', '#facc15'], 'background' => ['#fff7ed', '#fdba74'],
                'option' => 'Age', 'sizes' => ['2–3 years', '4–5 years', '6–7 years', '8–9 years'], 'stock' => 18,
                'details' => ['Fabric' => ['Cotton'], 'Occasion' => ['Everyday'], 'Washing' => 'Machine wash cold'],
            ],
            [
                'name' => 'Girls’ Party Frock', 'sku' => 'KID-FRK', 'brand' => 'Chotomoni Wear', 'categories' => ['Girls'],
                'short' => 'A twirly frock with puff sleeves and a big bow.', 'tags' => ['eid'],
                'intro' => 'A wide skirt for spinning and a soft lining for comfort.',
                'points' => ['Soft cotton lining', 'Bow is sewn on', 'Zip at the back'],
                'price' => 110000, 'compare' => 130000, 'cost' => 68000, 'drawing' => 'frock', 'look' => ['#f472b6', '#7e22ce'], 'background' => ['#f5f3ff', '#ddd6fe'],
                'option' => 'Age', 'sizes' => ['2–3 years', '4–5 years', '6–7 years', '8–9 years'], 'stock' => 10,
                'details' => ['Fabric' => ['Cotton', 'Georgette'], 'Occasion' => ['Party', 'Eid'], 'Washing' => 'Hand wash in cold water'],
            ],
            [
                'name' => 'Daily Walk Sneakers', 'sku' => 'SHO-WLK', 'brand' => 'Pothchola', 'categories' => ['Shoes'],
                'short' => 'Light sneakers with a soft sole for walking all day.', 'featured' => true,
                'intro' => 'A cushioned sole and a padded collar make long days easier on your feet.',
                'points' => ['Soft, light sole', 'Good grip on wet floors', 'Laces included'],
                'price' => 195000, 'compare' => 230000, 'cost' => 125000, 'drawing' => 'shoes', 'background' => ['#f0fdf4', '#bbf7d0'],
                'colours' => ['Blue' => ['#2563eb', '#f97316'], 'Black' => ['#33343a', '#ef4444']],
                'sizes' => ['39', '40', '41', '42', '43'], 'stock' => 8, 'stock_for' => ['Black / 43' => 2],
                'details' => [],
            ],
            [
                'name' => 'City Handbag', 'sku' => 'BAG-CTY', 'brand' => 'Pothchola', 'categories' => ['Bags & Accessories'],
                'short' => 'A neat handbag with a strong handle and a metal lock.',
                'intro' => 'Room for a phone, a purse, a water bottle and everything in between.',
                'points' => ['Three inside pockets', 'Easy to wipe clean', 'Strong stitched handle'],
                'price' => 165000, 'compare' => 190000, 'cost' => 104000, 'stock' => 4, 'drawing' => 'handbag', 'look' => ['#9a5b34', '#e3b341'], 'background' => ['#faf5ff', '#e9d5ff'],
                'details' => [],
            ],
            [
                'name' => 'School Star Backpack', 'sku' => 'BAG-SCH', 'brand' => 'Pothchola', 'categories' => ['Bags & Accessories'],
                'short' => 'A roomy backpack with padded straps and a front pocket.',
                'intro' => 'Books, tiffin box and umbrella all fit, and the straps stay soft on small shoulders.',
                'points' => ['Water-resistant fabric', 'Two bottle pockets', 'Smooth, strong zips'],
                'price' => 135000, 'cost' => 84000, 'stock' => 0, 'drawing' => 'backpack', 'look' => ['#2563eb', '#facc15'], 'background' => ['#fefce8', '#fef08a'],
                'details' => [],
            ],
            [
                'name' => 'Weekend Outfit Combo', 'sku' => 'CMB-WEEK', 'brand' => 'Shutolipata', 'categories' => ['Men'],
                'short' => 'Black cotton T-shirt (M) + khaki denim trousers (M) at a special price.', 'featured' => true, 'tags' => ['combo'],
                'intro' => 'Two everyday favourites that always look good together.',
                'points' => ['Save on the combo price', 'Both in size M', 'Delivered together'],
                'price' => 175000, 'compare' => 190000, 'cost' => 119000, 'drawing' => 'outfit', 'look' => ['#2b2b2f', '#c3b091'], 'background' => ['#ecfeff', '#a5f3fc'],
                'bundle' => [['TSH-DAY', 'Black / M', 1], ['PNT-DEN', 'Khaki / M', 1]],
                'details' => ['Fabric' => ['Cotton', 'Denim'], 'Fit' => ['Regular'], 'Occasion' => ['Everyday'], 'Washing' => 'Machine wash cold'],
            ],
        ];
    }

    public function reviews(): array
    {
        return [
            'everyday-cotton-t-shirt' => [
                ['Sample Customer A', 5, 'কাপড় নরম, কয়েকবার ধোয়ার পরও রং ঠিক আছে। সাইজও মিলেছে।', true],
                ['Sample Customer B', 4, 'Good fabric and fit. Delivery took one day longer than expected.', false],
            ],
            'festive-panjabi' => [
                ['Sample Customer C', 5, 'ঈদে পরেছি, সবাই পছন্দ করেছে। সেলাই খুব সুন্দর।', true],
                ['Sample Customer D', 4, 'Nice embroidery. I wish there were more colours.', false],
            ],
            'golden-border-saree' => [
                ['Sample Customer E', 5, 'Beautiful border and very easy to drape. Packed carefully.', true],
            ],
            'daily-walk-sneakers' => [
                ['Sample Customer F', 5, 'হালকা জুতা, সারাদিন হেঁটেও পায়ে ব্যথা হয়নি।', true],
                ['Sample Customer G', 3, 'Good quality but a bit pricey for me.', false],
            ],
            'flower-print-kurti' => [
                ['Sample Customer H', 4, 'ছবির মতোই রং, পরতে আরাম।', false],
            ],
        ];
    }

    public function marketing(): array
    {
        return [
            'page' => [
                'title' => 'উৎসবের পাঞ্জাবি — বিশেষ অফার',
                'slug' => 'festive-panjabi-offer',
                'seo_title' => 'কারুকাজ করা সুতি পাঞ্জাবি — ফ্রি ডেলিভারি',
                'seo_description' => 'আরামদায়ক সুতি কাপড়ে সূচিকর্ম করা পাঞ্জাবি। সারা দেশে ফ্রি ডেলিভারি, ক্যাশ অন ডেলিভারি।',
            ],
            'main' => ['PAN-FES', 'Off White / L', 165000],
            'side' => ['PNT-DEN', 'Khaki / L', 130000],
            'hero' => ['heading' => 'উৎসবের দিনে আরামের পাঞ্জাবি', 'subheading' => 'এখন মাত্র ৳১,৬৫০ — সারা দেশে ফ্রি ডেলিভারি। পণ্য হাতে পেয়ে টাকা দিন।'],
            'features' => ['heading' => 'কেন এই পাঞ্জাবি?', 'items' => [
                ['title' => 'আরামদায়ক সুতি', 'text' => 'হালকা কাপড়, সারাদিন পরেও স্বস্তি।'],
                ['title' => 'নিখুঁত সূচিকর্ম', 'text' => 'কলার, বুক আর হাতায় যত্নে করা কাজ।'],
                ['title' => 'ক্যাশ অন ডেলিভারি', 'text' => 'পণ্য দেখে তারপর টাকা দিন।'],
                ['title' => 'সাইজ বদলের সুবিধা', 'text' => 'সাইজ না মিললে আমরা বদলে দেব।'],
            ]],
            'combo' => ['Office combo: white shirt L + dark blue trousers L', [['SHR-OFF', 'White / L'], ['PNT-DEN', 'Dark Blue / L']], 245000],
            'tier' => ['Buy 3+ T-shirts: 10% off', 'TSH-%'],
            'own_design' => [
                'product' => ['SAR-GLD', 'Red', 265000], 'slug' => 'golden-border-saree-own-design',
                'title' => 'সোনালি পাড়ের শাড়ি — নিজের AI দিয়ে ডিজাইন করা পেজ',
                'words' => [
                    'সরাসরি বাগান থেকে, কোনো ভেজাল ছাড়া' => 'হালকা কাপড়, সোনালি পাড়, উৎসবের সাজ',
                    '১০০% খাঁটি, ল্যাব টেস্ট করা' => 'ব্লাউজ পিসসহ ১২ হাত শাড়ি',
                    'প্রতিটি দানা বাছাই করা' => 'প্রতিটি শাড়ি দেখে নেওয়া',
                    'আমরা নিজেরা বাছাই করে প্যাকেট করি' => 'আমরা নিজেরা দেখে প্যাকেট করি',
                ],
            ],
        ];
    }

    public function banners(): array
    {
        return [
            ['placement' => 'home_hero', 'title' => 'উৎসবের নতুন পোশাক', 'subtitle' => 'Panjabi and saree for every celebration', 'button' => 'এখনই কিনুন', 'link' => '/products/festive-panjabi',
                'size' => [1600, 600], 'background' => ['#14b8a6', '#0f766e'], 'items' => [['panjabi', '#f8f5ec', '#b45309', 1160, 30, 0.92], ['saree', '#c81e3a', '#e3b341', 1820, 30, 0.95]]],
            ['placement' => 'home_hero', 'title' => 'প্রতিদিনের আরাম', 'subtitle' => 'Soft cotton T-shirts and light sneakers', 'button' => 'দেখুন', 'link' => '/category/t-shirts',
                'size' => [1600, 600], 'background' => ['#fbbf24', '#ea580c'], 'items' => [['tshirt', '#1e2a5a', '#7dd3fc', 1130, 60, 0.9], ['shoes', '#2563eb', '#f97316', 1880, 230, 0.76]]],
            ['placement' => 'home_side', 'title' => 'ছোটদের জন্য', 'subtitle' => 'Bright, soft clothes for kids', 'button' => null, 'link' => '/category/kids',
                'size' => [800, 660], 'background' => ['#a78bfa', '#7c3aed'], 'items' => [['frock', '#f472b6', '#facc15', 206, 160, 0.8]]],
            ['placement' => 'home_middle', 'title' => 'ঘরে বসেই ফ্যাশন', 'subtitle' => 'Your size and colour, delivered across Bangladesh', 'button' => 'এখনই কিনুন', 'link' => '/shop',
                'size' => [1600, 400], 'background' => ['#fb7185', '#be123c'], 'items' => [['kurti', '#0d9488', '#facc15', 1900, 40, 0.92], ['handbag', '#9a5b34', '#e3b341', 2580, 110, 0.8], ['shirt', '#93d5fa', '#ffffff', 3180, 50, 0.9]]],
        ];
    }
}
