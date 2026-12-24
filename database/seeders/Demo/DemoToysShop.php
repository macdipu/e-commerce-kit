<?php

namespace Database\Seeders\Demo;

/** DEMO_SHOP=toys. Names, brands, texts and drawings are made up for this demo. */
class DemoToysShop extends DemoShop
{
    public function type(): string
    {
        return 'toys';
    }

    public function settings(): array
    {
        return [
            'business.name' => 'E-Commerce Kit Toys Demo',
            'business.site_name' => 'E-Commerce Kit Toys Demo',
            'business.tagline' => 'Happy toys for every age, delivered across Bangladesh',
            'storefront.hero_title' => 'Toys that make them smile',
            'storefront.hero_subtitle' => 'Cars, blocks, puzzles and soft toys for every age, delivered to your door.',
        ];
    }

    public function categoryPictures(): array
    {
        return [
            'Baby Toys' => ['rattle', '#f9a8d4', '#38bdf8'],
            'Cars & Vehicles' => ['car', '#ef4444', '#facc15'],
            'Dolls & Soft Toys' => ['teddy', '#c68642', '#ef4444'],
            'Building Blocks' => ['blocks', '#ef4444', '#a855f7'],
            'Learning Toys' => ['rings', '#ef4444', '#3b82f6'],
            'Puzzles' => ['puzzle', '#38bdf8', '#f472b6'],
            'Books & Drawing' => ['crayons', '#22c55e', '#3b82f6'],
            'Board Games' => ['ludo', '#b45309', '#22c55e'],
            'Outdoor & Sports' => ['ball', '#ef4444', '#3b82f6'],
        ];
    }

    public function products(): array
    {
        return [
            [
                'name' => 'Little Racer Toy Car', 'sku' => 'CAR-RAC', 'brand' => 'Jhumko Toys', 'categories' => ['Cars & Vehicles'],
                'short' => 'A chunky push-along car with smooth wheels, in three bright colours.', 'featured' => true, 'tags' => ['best-seller'],
                'intro' => 'A strong little car made for small hands. Push it and it rolls straight across the floor.',
                'points' => ['Rounded edges, nothing sharp', 'No batteries needed', 'Wheels do not scratch the floor'],
                'price' => 45000, 'compare' => 52000, 'cost' => 27000, 'drawing' => 'car', 'background' => ['#eff6ff', '#bfdbfe'],
                'colours' => ['Red' => ['#e02424', '#facc15'], 'Blue' => ['#2563eb', '#facc15'], 'Yellow' => ['#facc15', '#ef4444']],
                'stock' => 30, 'stock_for' => ['Yellow' => 18],
                'details' => ['Age' => ['3–5 years', '6–8 years'], 'Material' => ['Plastic'], 'Needs batteries' => false, 'Contains small parts' => false],
            ],
            [
                'name' => 'Cuddly Teddy Bear', 'sku' => 'SFT-TED', 'brand' => 'Tulomegh', 'categories' => ['Dolls & Soft Toys'],
                'short' => 'A soft 14-inch teddy with a neat bow tie, ready for hugs.', 'featured' => true, 'tags' => ['gift', 'best-seller'],
                'intro' => 'Soft fabric and light filling make this teddy easy to carry, hug and sleep with.',
                'points' => ['14 inches tall when sitting', 'Eyes and nose are stitched, not glued', 'Hand wash with mild soap'],
                'price' => 85000, 'compare' => 95000, 'cost' => 52000, 'drawing' => 'teddy', 'background' => ['#fff1f2', '#fecdd3'],
                'colours' => ['Brown' => ['#b9783f', '#e02424'], 'Pink' => ['#f9a8c9', '#7e22ce']],
                'stock' => 22, 'details' => ['Age' => ['0–2 years', '3–5 years', '6–8 years'], 'Material' => ['Fabric'], 'Needs batteries' => false, 'Contains small parts' => false],
            ],
            [
                'name' => 'Wooden Building Blocks (50 pieces)', 'sku' => 'BLK-WOD-50', 'brand' => 'Kathkhela', 'categories' => ['Building Blocks', 'Learning Toys'],
                'short' => 'Fifty smooth wooden blocks with shapes to stack, sort and build.', 'featured' => true, 'tags' => ['best-seller'],
                'intro' => 'Build a tower, a bridge or a whole town. Every block has a colour and a shape to learn.',
                'points' => ['Sanded smooth with rounded corners', 'Helps with colours, shapes and counting', 'Comes in a cotton storage bag'],
                'price' => 125000, 'compare' => 145000, 'cost' => 80000, 'stock' => 40, 'drawing' => 'blocks', 'look' => ['#ef4444', '#a855f7'], 'background' => ['#fefce8', '#fde68a'],
                'details' => ['Age' => ['3–5 years', '6–8 years'], 'Material' => ['Wood'], 'Needs batteries' => false, 'Contains small parts' => false],
            ],
            [
                'name' => 'Rainbow Beach Ball', 'sku' => 'OUT-BAL', 'brand' => 'Rongdhonu Play', 'categories' => ['Outdoor & Sports'],
                'short' => 'A light, bouncy ball for the park, the roof or the beach.',
                'intro' => 'Easy to throw, easy to catch and gentle if it hits you.',
                'points' => ['Light enough for small children', 'Folds flat when the air is out', 'Wipes clean'],
                'price' => 25000, 'cost' => 13000, 'stock' => 90, 'drawing' => 'ball', 'look' => ['#ef4444', '#3b82f6'], 'background' => ['#ecfeff', '#a5f3fc'],
                'details' => ['Age' => ['3–5 years', '6–8 years', '9–12 years'], 'Material' => ['Plastic'], 'Needs batteries' => false, 'Contains small parts' => false],
            ],
            [
                'name' => 'Musical Toy Train', 'sku' => 'CAR-TRN', 'brand' => 'Jhumko Toys', 'categories' => ['Cars & Vehicles'],
                'short' => 'A little engine that plays happy tunes as it rolls along.', 'featured' => true,
                'intro' => 'Press the chimney and the train sings while its big wheels turn.',
                'points' => ['Six short tunes with a volume switch', 'Needs 2 AA batteries (not included)', 'Battery cover closes with a screw'],
                'price' => 165000, 'compare' => 185000, 'cost' => 108000, 'stock' => 16, 'drawing' => 'train', 'look' => ['#3b82f6', '#ef4444'], 'background' => ['#f0fdf4', '#bbf7d0'],
                'details' => ['Age' => ['3–5 years'], 'Material' => ['Plastic', 'Metal'], 'Needs batteries' => true, 'Contains small parts' => true],
            ],
            [
                'name' => 'Happy Shapes Jigsaw Puzzle', 'sku' => 'PUZ-SHP-24', 'brand' => 'Kathkhela', 'categories' => ['Puzzles'],
                'short' => 'A 24-piece floor puzzle with big, thick pieces.',
                'intro' => 'Large pieces that small fingers can hold, with a cheerful picture to finish.',
                'points' => ['24 thick pieces', 'Builds patience and memory', 'Picture guide on the box'],
                'price' => 45000, 'cost' => 26000, 'stock' => 55, 'drawing' => 'puzzle', 'look' => ['#38bdf8', '#f472b6'], 'background' => ['#faf5ff', '#e9d5ff'],
                'details' => ['Age' => ['3–5 years', '6–8 years'], 'Material' => ['Paper', 'Wood'], 'Needs batteries' => false, 'Contains small parts' => true],
            ],
            [
                'name' => 'Stacking Rings Tower', 'sku' => 'BAB-RNG', 'brand' => 'Rongdhonu Play', 'categories' => ['Baby Toys', 'Learning Toys'],
                'short' => 'Five colourful rings to stack from big to small.',
                'intro' => 'A classic first toy: take the rings off, mix them up and stack them again.',
                'points' => ['Teaches size and colour', 'Smooth rings that are easy to grip', 'Wide base that does not tip'],
                'price' => 38000, 'compare' => 42000, 'cost' => 21000, 'stock' => 48, 'drawing' => 'rings', 'look' => ['#ef4444', '#3b82f6'], 'background' => ['#fff7ed', '#fed7aa'],
                'details' => ['Age' => ['0–2 years'], 'Material' => ['Plastic', 'Wood'], 'Needs batteries' => false, 'Contains small parts' => false],
            ],
            [
                'name' => 'Baby Rattle', 'sku' => 'BAB-RAT', 'brand' => 'Tulomegh', 'categories' => ['Baby Toys'],
                'short' => 'A light rattle with a soft sound and an easy ring to hold.',
                'intro' => 'A gentle sound that babies love to follow.',
                'points' => ['Very light', 'Sealed ball, the beads cannot come out', 'Easy to wash'],
                'price' => 18000, 'cost' => 9000, 'stock' => 4, 'drawing' => 'rattle', 'look' => ['#f9a8d4', '#38bdf8'], 'background' => ['#fdf2f8', '#fbcfe8'],
                'details' => ['Age' => ['0–2 years'], 'Material' => ['Plastic'], 'Needs batteries' => false, 'Contains small parts' => false],
            ],
            [
                'name' => 'Family Ludo Board', 'sku' => 'GAM-LUD', 'brand' => 'Kathkhela', 'categories' => ['Board Games'],
                'short' => 'The game every family knows, on a strong wooden board.', 'featured' => true,
                'intro' => 'Roll a six and start! A big, clear board for evenings with the whole family.',
                'points' => ['Wooden frame that lasts for years', '16 pawns and 2 dice', 'Pieces store inside the board'],
                'price' => 65000, 'compare' => 75000, 'cost' => 39000, 'stock' => 35, 'drawing' => 'ludo', 'look' => ['#b45309', '#22c55e'], 'background' => ['#f0f9ff', '#bae6fd'],
                'details' => ['Age' => ['6–8 years', '9–12 years', '13 years and up'], 'Material' => ['Wood', 'Paper'], 'Needs batteries' => false, 'Contains small parts' => true, 'Players' => '2 to 4 players'],
            ],
            [
                'name' => 'Drawing Book and Crayons', 'sku' => 'DRW-CRY', 'brand' => 'Rongdhonu Play', 'categories' => ['Books & Drawing'],
                'short' => 'A thick drawing book with 12 smooth crayons.',
                'intro' => 'Everything a young artist needs to fill a rainy afternoon.',
                'points' => ['60 thick pages', '12 crayons that do not break easily', 'Colours wash off hands with soap'],
                'price' => 32000, 'cost' => 18000, 'stock' => 70, 'drawing' => 'crayons', 'look' => ['#22c55e', '#3b82f6'], 'background' => ['#fefce8', '#fef08a'],
                'details' => ['Age' => ['3–5 years', '6–8 years', '9–12 years'], 'Material' => ['Paper'], 'Needs batteries' => false, 'Contains small parts' => true],
            ],
            [
                'name' => 'Colourful Diamond Kite', 'sku' => 'OUT-KIT', 'brand' => 'Rongdhonu Play', 'categories' => ['Outdoor & Sports'],
                'short' => 'A light kite that climbs quickly in a soft breeze.', 'tags' => ['seasonal'],
                'intro' => 'Bright panels and a ribbon tail, ready for a windy winter afternoon.',
                'points' => ['Comes with 50 metres of cotton string', 'Strong bamboo frame', 'Fly it away from power lines'],
                'price' => 22000, 'cost' => 11000, 'stock' => 0, 'drawing' => 'kite', 'look' => ['#ef4444', '#22c55e'], 'background' => ['#bae6fd', '#e0f2fe'],
                'details' => ['Age' => ['6–8 years', '9–12 years', '13 years and up'], 'Material' => ['Paper', 'Wood'], 'Needs batteries' => false, 'Contains small parts' => false],
            ],
            [
                'name' => 'Little Learner Gift Box', 'sku' => 'CMB-LEARN', 'brand' => 'Kathkhela', 'categories' => ['Learning Toys', 'Building Blocks'],
                'short' => 'Building blocks + jigsaw puzzle + drawing book with crayons at a special price.', 'featured' => true, 'tags' => ['combo', 'gift'],
                'intro' => 'Three favourite learning toys in one box with a ribbon.',
                'points' => ['Save on the combo price', 'A ready birthday gift', 'Delivered together'],
                'price' => 185000, 'compare' => 202000, 'cost' => 124000, 'drawing' => 'giftbox', 'look' => ['#fb7185', '#facc15'], 'background' => ['#ecfdf5', '#a7f3d0'],
                'bundle' => [['BLK-WOD-50', null, 1], ['PUZ-SHP-24', null, 1], ['DRW-CRY', null, 1]],
                'details' => ['Age' => ['3–5 years', '6–8 years'], 'Material' => ['Wood', 'Paper'], 'Needs batteries' => false, 'Contains small parts' => true],
            ],
        ];
    }

    public function reviews(): array
    {
        return [
            'little-racer-toy-car' => [
                ['Sample Customer A', 5, 'আমার ছেলে সারাদিন এই গাড়ি নিয়ে খেলে। রং সুন্দর, চাকা ভালো ঘোরে।', true],
                ['Sample Customer B', 4, 'Strong and well made. Delivery took one day longer than expected.', false],
            ],
            'cuddly-teddy-bear' => [
                ['Sample Customer C', 5, 'খুব নরম, মেয়ে এটা ছাড়া ঘুমাতে চায় না।', true],
                ['Sample Customer D', 4, 'Very soft. I wish there was a bigger size too.', false],
            ],
            'wooden-building-blocks-50-pieces' => [
                ['Sample Customer E', 5, 'Smooth blocks with no sharp corners. Packed carefully.', true],
            ],
            'family-ludo-board' => [
                ['Sample Customer F', 5, 'বোর্ডটা মজবুত, ছুটির দিনে সবাই মিলে খেলি।', true],
                ['Sample Customer G', 3, 'Good quality but a bit pricey for me.', false],
            ],
            'stacking-rings-tower' => [
                ['Sample Customer H', 4, 'রংগুলো উজ্জ্বল, বাচ্চা নিজে নিজে সাজাতে শিখে গেছে।', false],
            ],
        ];
    }

    public function marketing(): array
    {
        return [
            'page' => [
                'title' => 'কাঠের বিল্ডিং ব্লক ৫০ পিস — বিশেষ অফার',
                'slug' => 'wooden-blocks-offer',
                'seo_title' => 'কাঠের বিল্ডিং ব্লক ৫০ পিস — ফ্রি ডেলিভারি',
                'seo_description' => 'মসৃণ কাঠের ৫০টি রঙিন ব্লক। সারা দেশে ফ্রি ডেলিভারি, ক্যাশ অন ডেলিভারি।',
            ],
            'main' => ['BLK-WOD-50', null, 115000],
            'side' => ['PUZ-SHP-24', null, 40000],
            'hero' => ['heading' => 'খেলতে খেলতে শেখার কাঠের ব্লক', 'subheading' => '৫০ পিস এখন মাত্র ৳১,১৫০ — সারা দেশে ফ্রি ডেলিভারি। পণ্য হাতে পেয়ে টাকা দিন।'],
            'features' => ['heading' => 'কেন এই ব্লক?', 'items' => [
                ['title' => 'মসৃণ কোনা', 'text' => 'প্রতিটি ব্লক ঘষে মসৃণ করা, কোনো ধারালো কোনা নেই।'],
                ['title' => 'রং ও আকার শেখা', 'text' => 'খেলতে খেলতেই শিশু রং, আকার আর গোনা শেখে।'],
                ['title' => 'ক্যাশ অন ডেলিভারি', 'text' => 'পণ্য দেখে তারপর টাকা দিন।'],
                ['title' => 'রিটার্ন সুবিধা', 'text' => 'সমস্যা হলে আমরা বদলে দেব।'],
            ]],
            'combo' => ['Playtime combo: beach ball + stacking rings', [['OUT-BAL', null], ['BAB-RNG', null]], 56000],
            'tier' => ['Buy 3+ cars and trains: 10% off', 'CAR-%'],
            'own_design' => [
                'product' => ['SFT-TED', 'Brown', 78000], 'slug' => 'teddy-bear-own-design',
                'title' => 'তুলতুলে টেডি বিয়ার — নিজের AI দিয়ে ডিজাইন করা পেজ',
                'words' => [
                    'সরাসরি বাগান থেকে, কোনো ভেজাল ছাড়া' => 'নরম, তুলতুলে আর জড়িয়ে ধরার জন্য তৈরি',
                    '১০০% খাঁটি, ল্যাব টেস্ট করা' => 'নরম কাপড়, সেলাই করা চোখ ও নাক',
                    'প্রতিটি দানা বাছাই করা' => 'প্রতিটি সেলাই দেখে নেওয়া',
                    'আমরা নিজেরা বাছাই করে প্যাকেট করি' => 'আমরা নিজেরা দেখে প্যাকেট করি',
                ],
            ],
        ];
    }

    public function banners(): array
    {
        return [
            ['placement' => 'home_hero', 'title' => 'খেলায় খেলায় শেখা', 'subtitle' => 'Blocks, puzzles and more for curious little minds', 'button' => 'এখনই কিনুন', 'link' => '/products/wooden-building-blocks-50-pieces',
                'size' => [1600, 600], 'background' => ['#38bdf8', '#0284c7'], 'items' => [['blocks', '#ef4444', '#a855f7', 1180, 60, 0.95], ['teddy', '#c68642', '#ef4444', 1880, 160, 0.84]]],
            ['placement' => 'home_hero', 'title' => 'ছোটদের গাড়ির মেলা', 'subtitle' => 'Bright cars and a singing train', 'button' => 'দেখুন', 'link' => '/category/cars-vehicles',
                'size' => [1600, 600], 'background' => ['#fbbf24', '#f97316'], 'items' => [['train', '#3b82f6', '#ef4444', 1160, 20, 0.95], ['car', '#e02424', '#facc15', 1900, 290, 0.72]]],
            ['placement' => 'home_side', 'title' => 'উপহারের জন্য তৈরি', 'subtitle' => 'Gift box with three learning toys', 'button' => null, 'link' => '/products/little-learner-gift-box',
                'size' => [800, 660], 'background' => ['#a78bfa', '#7c3aed'], 'items' => [['giftbox', '#fb7185', '#facc15', 206, 160, 0.8]]],
            ['placement' => 'home_middle', 'title' => 'ঘরে বসেই খেলনা', 'subtitle' => 'Toys for every age, delivered across Bangladesh', 'button' => 'এখনই কিনুন', 'link' => '/shop',
                'size' => [1600, 400], 'background' => ['#34d399', '#059669'], 'items' => [['ball', '#ef4444', '#3b82f6', 1900, 120, 0.8], ['rings', '#ef4444', '#3b82f6', 2560, 60, 0.88], ['kite', '#ef4444', '#facc15', 3200, 20, 0.9]]],
        ];
    }
}
