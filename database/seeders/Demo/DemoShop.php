<?php

namespace Database\Seeders\Demo;

/**
 * The demo shop: a small copy of Kiddoze, a toy and children's book shop in Bangladesh.
 * Product names, codes and prices come from its catalogue (2026-12-25). Stock, cost prices, customers,
 * orders and reviews are made up, and the pictures are drawn (DemoDrawings), so no photos are shipped.
 */
class DemoShop
{
    /** Drawing, main colour, second colour, background. Products with the same look share one picture. */
    private const LOOKS = [
        'blocks' => ['blocks', '#ef4444', '#a855f7', ['#fefce8', '#fde68a']],
        'blocks-blue' => ['blocks', '#0ea5e9', '#f97316', ['#eff6ff', '#bfdbfe']],
        'car' => ['car', '#e02424', '#facc15', ['#eff6ff', '#bfdbfe']],
        'car-blue' => ['car', '#2563eb', '#facc15', ['#fff7ed', '#fed7aa']],
        'car-yellow' => ['car', '#facc15', '#ef4444', ['#ecfeff', '#a5f3fc']],
        'train' => ['train', '#3b82f6', '#ef4444', ['#f0fdf4', '#bbf7d0']],
        'doll' => ['doll', '#ec4899', '#7c3aed', ['#fdf2f8', '#fbcfe8']],
        'doll-blue' => ['doll', '#38bdf8', '#facc15', ['#faf5ff', '#e9d5ff']],
        'rings' => ['rings', '#ef4444', '#3b82f6', ['#fff7ed', '#fed7aa']],
        'rattle' => ['rattle', '#f9a8d4', '#38bdf8', ['#fdf2f8', '#fbcfe8']],
        'rattle-green' => ['rattle', '#86efac', '#f97316', ['#f0fdf4', '#bbf7d0']],
        'robot' => ['robot', '#38bdf8', '#facc15', ['#f5f3ff', '#ddd6fe']],
        'robot-orange' => ['robot', '#fb923c', '#22c55e', ['#f0f9ff', '#bae6fd']],
        'ludo' => ['ludo', '#b45309', '#22c55e', ['#f0f9ff', '#bae6fd']],
        'puzzle' => ['puzzle', '#38bdf8', '#f472b6', ['#faf5ff', '#e9d5ff']],
        'puzzle-green' => ['puzzle', '#4ade80', '#fb923c', ['#fefce8', '#fef08a']],
        'cube' => ['cube', '#ef4444', '#3b82f6', ['#f0f9ff', '#bae6fd']],
        'teapot' => ['teapot', '#f472b6', '#facc15', ['#fff1f2', '#fecdd3']],
        'teapot-blue' => ['teapot', '#38bdf8', '#fb7185', ['#ecfdf5', '#a7f3d0']],
        'crayons' => ['crayons', '#22c55e', '#3b82f6', ['#fefce8', '#fef08a']],
        'crayons-pink' => ['crayons', '#ec4899', '#a855f7', ['#eff6ff', '#bfdbfe']],
        'ball' => ['ball', '#ef4444', '#3b82f6', ['#ecfeff', '#a5f3fc']],
        'guitar' => ['guitar', '#f59e0b', '#ef4444', ['#ecfdf5', '#a7f3d0']],
        'teddy' => ['teddy', '#b9783f', '#e02424', ['#fff1f2', '#fecdd3']],
        'teddy-grey' => ['teddy', '#94a3b8', '#38bdf8', ['#f0fdf4', '#bbf7d0']],
        'book' => ['book', '#6d28d9', '#f59e0b', ['#fefce8', '#fde68a']],
        'book-green' => ['book', '#16a34a', '#facc15', ['#eff6ff', '#bfdbfe']],
        'giftbox' => ['giftbox', '#fb7185', '#facc15', ['#ecfdf5', '#a7f3d0']],
    ];

    private const BABY = ['0–2 years'];

    private const SMALL = ['3–5 years'];

    private const KIDS = ['3–5 years', '6–8 years'];

    private const BIG = ['6–8 years', '9–12 years'];

    /** @return array<string, string> setting => text, used only where the owner has none */
    public static function settings(): array
    {
        return [
            'business.name' => 'Kiddoze',
            'business.site_name' => 'Kiddoze',
            'business.tagline' => 'Play. Learn. Grow.',
            'business.primary_color' => '#6d28d9',
            'business.accent_color' => '#f59e0b',
            'business.phone' => '01700000000',
            'business.whatsapp' => '01700000000',
            'business.address' => 'Dhaka, Bangladesh',
            'storefront.hero_title' => 'Play. Learn. Grow.',
            'storefront.hero_subtitle' => 'Toys, picture books and art supplies for curious kids.',
        ];
    }

    /** @return list<array{0: string, 1: string, 2: string, 3: string, 4?: string}> name, drawing, main colour, second colour, main category */
    public static function categories(): array
    {
        return [
            ['Gift Bundles', 'giftbox', '#fb7185', '#facc15'],
            ['Books', 'book', '#6d28d9', '#f59e0b'],
            ['ABC & Alphabet', 'blocks', '#3b82f6', '#ef4444', 'Books'],
            ['Numbers & Counting', 'cube', '#22c55e', '#facc15', 'Books'],
            ['Pre-school Boxes', 'giftbox', '#38bdf8', '#ef4444', 'Books'],
            ['First Words & Picture Books', 'book', '#0ea5e9', '#facc15', 'Books'],
            ['Nursery Rhymes', 'guitar', '#ec4899', '#facc15', 'Books'],
            ['Cars & Vehicles', 'car', '#ef4444', '#facc15'],
            ['Dolls & Dollhouses', 'doll', '#ec4899', '#7c3aed'],
            ['Baby & Toddler', 'rattle', '#f9a8d4', '#38bdf8'],
            ['Blocks & Building', 'blocks', '#ef4444', '#a855f7'],
            ['Figures, Robots & Dinos', 'robot', '#38bdf8', '#facc15'],
            ['Remote Control', 'car', '#2563eb', '#facc15'],
            ['Games & Puzzles', 'puzzle', '#38bdf8', '#f472b6'],
            ['Pretend Play', 'teapot', '#f472b6', '#facc15'],
            ['Art & Stationery', 'crayons', '#22c55e', '#3b82f6'],
            ['Outdoor & Sports', 'ball', '#ef4444', '#3b82f6'],
            ['Music & Fun', 'guitar', '#f59e0b', '#ef4444'],
            ['Learning & Science', 'rings', '#ef4444', '#3b82f6'],
            ['Soft Toys', 'teddy', '#c68642', '#ef4444'],
            ['Damaged Box Deals', 'giftbox', '#94a3b8', '#ef4444'],
        ];
    }

    /**
     * Money is in poisha. Keys: sku, name, categories, brand, price, compare?, stock, look, short, details
     * (name => choice labels, true/false or text), featured?, tags?, and for some:
     *   colours: name => [main colour, second colour], a picture per colour, with stock per variation;
     *   sizes: name => price, with option: what to call them;
     *   bundle: list of codes of the products inside.
     *
     * @return list<array<string, mixed>>
     */
    public static function products(): array
    {
        return [
            // Blocks & Building
            self::toy('KDZ-N0055', 'Big Building Blocks – 82 Pieces', 'Blocks & Building', 2780, 40, 'blocks', 'Large blocks that small hands can stack, sort and take apart.', self::SMALL, ['featured' => true, 'tags' => ['best-seller']]),
            self::toy('KDZ-N0210', 'Panlos Fruit Cart 12-in-1 Building Blocks – 551 Pcs', 'Blocks & Building', 1650, 25, 'blocks-blue', 'One box of small bricks, twelve models to build.', self::BIG, ['small' => true, 'featured' => true]),
            self::toy('KDZ-N0100', 'House Building Blocks – 152 Pieces', 'Blocks & Building', 950, 30, 'blocks', 'Build a little house, then change it into something new.', self::KIDS, ['small' => true]),
            self::toy('KDZ-N0164', 'Marble Run Building Blocks – 167 Pieces', 'Blocks & Building', 1550, 18, 'blocks-blue', 'Build a track and watch the marbles race down.', self::BIG, ['small' => true]),
            self::toy('KDZ-0031', 'Funskool Learning Blocks', 'Blocks & Building', 1343, 22, 'blocks', 'Blocks for learning letters and pictures while playing.', self::SMALL, ['brand' => 'Funskool']),
            self::toy('KDZ-0950', 'Zephyr 04008 Alpha Numero Jar Magnetic', 'Blocks & Building', 849, 26, 'blocks-blue', 'A jar of magnetic letters and numbers.', self::KIDS, ['brand' => 'Zephyr', 'small' => true]),

            // Cars & Vehicles
            self::toy('KDZ-N0001', '10-Piece Die-Cast Car Set', 'Cars & Vehicles', 1190, 35, 'car', 'Ten small metal cars for a whole garage in one go.', self::KIDS, ['material' => ['Metal'], 'featured' => true, 'tags' => ['best-seller']]),
            self::toy('KDZ-N0177', 'Mini Die-Cast Car Box Set – 1:64 (10 Pcs)', 'Cars & Vehicles', 1090, 28, 'car-blue', 'Ten 1:64 cars together in a box, ready to give.', self::KIDS, ['compare' => 1280, 'material' => ['Metal']]),
            self::toy('KDZ-N0159', 'Magnetic Number Train – 21 Pieces', 'Cars & Vehicles', 750, 32, 'train', 'Wagons with numbers that click together with magnets.', self::SMALL, ['featured' => true]),
            self::toy('KDZ-N0074', 'Cartoon Train Track Set – 11 Pcs', 'Cars & Vehicles', 1990, 14, 'train', 'A cheerful train with its own track to put together.', self::KIDS),
            self::toy('KDZ-N0392', 'Dump Truck', 'Cars & Vehicles', 980, 20, 'car-yellow', 'A strong truck for sand, stones and big plans.', self::SMALL),
            self::toy('KDZ-N0473', "Hot Wheels '70 Chevelle SS Wagon", 'Cars & Vehicles', 350, 45, 'car', 'A small collector car for racing and for the shelf.', self::KIDS, ['compare' => 450, 'brand' => 'Hot Wheels', 'material' => ['Metal']]),

            // Dolls & Dollhouses
            self::toy('KDZ-N0239', 'Princess Doll in Blue Gown – Leisure Girl', 'Dolls & Dollhouses', 640, 24, 'doll-blue', 'A princess in a long blue gown.', self::KIDS),
            self::toy('KDZ-N0238', 'Princess Doll House Villa', 'Dolls & Dollhouses', 2680, 12, 'doll', 'A villa with rooms to furnish and stories to play.', self::KIDS, ['small' => true]),
            self::toy('KDZ-N0409', 'Fashion Doll Dressing Set with Wardrobe', 'Dolls & Dollhouses', 1090, 16, 'doll', 'A doll, a wardrobe and clothes to mix and match.', self::KIDS, ['small' => true]),

            // Baby & Toddler
            self::toy('KDZ-N0254', 'Rainbow Ring Tower – Duck Stacking Toy', 'Baby & Toddler', 450, 48, 'rings', 'Rainbow rings to stack, with a little duck on top.', self::BABY, ['featured' => true, 'tags' => ['best-seller']]),
            self::toy('KDZ-N0191', 'Mushroom Baby Rattle Set – 3 Pieces', 'Baby & Toddler', 480, 4, 'rattle', 'Three light rattles that are easy to hold.', self::BABY),
            self::toy('KDZ-N0020', 'Animal Baby Rattle Set – 10 Pieces', 'Baby & Toddler', 1040, 20, 'rattle-green', 'Ten rattles with friendly animal faces.', self::BABY, ['tags' => ['gift']]),
            self::toy('KDZ-N0303', 'Stacking Learning Cups', 'Baby & Toddler', 350, 38, 'rings', 'Cups to stack high, hide things in and take into the bath.', self::BABY),
            self::toy('KDZ-N0193', 'Musical Crib Mobile – 20 Melodies', 'Baby & Toddler', 1490, 15, 'rattle', 'Turns slowly over the bed and plays soft melodies.', self::BABY, ['batteries' => true]),

            // Figures, Robots & Dinos
            self::toy('KDZ-N0175', 'Mini Dancing Robot – Wind-Up Clockwork Toy', 'Figures, Robots & Dinos', 390, 36, 'robot', 'Wind it up and it dances, no batteries needed.', self::KIDS),
            self::toy('KDZ-N0368', 'Yellow Robot Car – Bump & Go', 'Figures, Robots & Dinos', 750, 0, 'robot-orange', 'Bumps into something, turns around and drives on.', self::SMALL, ['batteries' => true]),

            // Remote Control
            self::toy('KDZ-N0260', 'RC Sports Car with Opening Doors', 'Remote Control', 1550, 18, 'car', 'A remote control sports car with doors that open.', self::BIG, ['batteries' => true, 'featured' => true]),
            self::toy('KDZ-N0258', 'RC School Bus 1:30 with LED Lights', 'Remote Control', 2080, 12, 'car-yellow', 'A yellow school bus with lights, driven by remote control.', self::BIG, ['batteries' => true]),
            self::toy('KDZ-N0003', '2-in-1 Transforming RC Robot Car', 'Remote Control', 1760, 16, 'robot-orange', 'A car that turns into a robot and back again.', self::BIG, ['batteries' => true]),

            // Games & Puzzles
            self::toy('KDZ-N0144', 'Ludo & Snakes and Ladders Board – 14 Inch', 'Games & Puzzles', 460, 42, 'ludo', 'Two family favourites on one board.', self::BIG, ['small' => true, 'featured' => true, 'players' => '2 to 4 players', 'tags' => ['best-seller']]),
            // Three sizes that are separate products in the shop (KDZ-N0463, KDZ-N0464, KDZ-N0465), shown here as one.
            self::toy('KDZ-N0463', 'Happy Speed Cube', 'Games & Puzzles', 260, 60, 'cube', 'A smooth, quick cube. Start with 3x3, then try a bigger one.', self::BIG, ['option' => 'Size', 'sizes' => ['3x3' => 260, '4x4' => 520, '6x6' => 1120]]),
            // Three designs that are separate products in the shop (KDZ-N0403, KDZ-N0404, KDZ-N0405), shown here as one.
            self::toy('KDZ-N0403', 'Fanxin Fruit Cube 3x3', 'Games & Puzzles', 390, 20, 'cube', 'A 3x3 cube puzzle in the colours of your favourite fruit.', self::BIG, ['colours' => ['Apple' => ['#dc2626', '#16a34a'], 'Orange' => ['#f97316', '#22c55e'], 'Peach' => ['#fda4af', '#4ade80']]]),
            self::toy('KDZ-N0080', 'Colorful Wooden Jenga – 54 Blocks', 'Games & Puzzles', 1090, 22, 'blocks', 'Pull out a block, put it on top, and keep the tower standing.', self::BIG, ['material' => ['Wood'], 'small' => true]),
            self::toy('KDZ-N0335', 'Vegetables Puzzle – 20 Pieces', 'Games & Puzzles', 420, 34, 'puzzle-green', 'Twenty pieces and a plate full of vegetables to name.', self::SMALL),
            self::toy('KDZ-N0346', 'Wooden Animal Puzzle', 'Games & Puzzles', 380, 30, 'puzzle', 'Lift the animals out and find the right place again.', self::SMALL, ['material' => ['Wood']]),
            self::toy('KDZ-N0350', 'Wooden Dinosaur Puzzle', 'Games & Puzzles', 390, 28, 'puzzle-green', 'A friendly dinosaur in thick wooden pieces.', self::SMALL, ['material' => ['Wood']]),
            self::toy('KDZ-0621', 'Funskool Play and Learn Animals & Their Babies Puzzle', 'Games & Puzzles', 842, 20, 'puzzle', 'Match every animal with its baby.', self::SMALL, ['brand' => 'Funskool']),
            self::toy('KDZ-0054', 'UNO W2087 Wild Card Game', 'Games & Puzzles', 722, 40, 'ludo', 'The quick card game for the whole family.', self::BIG, ['brand' => 'UNO', 'material' => ['Paper']]),
            self::toy('KDZ-0008', 'Toybliss Magic Cube (8812-4), Ages 3+', 'Games & Puzzles', 468, 30, 'cube', 'A colourful cube to twist and solve.', self::KIDS, ['brand' => 'Toybliss']),
            self::toy('KDZ-0091', 'Funskool 9632100 Travel Chess And Draught Board Game, Ages 7+', 'Games & Puzzles', 575, 26, 'ludo', 'Chess and draughts in a set for the journey.', self::BIG, ['brand' => 'Funskool', 'small' => true, 'players' => '2 players']),

            // Pretend Play
            self::toy('KDZ-N0324', 'Tea Party Play Set', 'Pretend Play', 980, 60, 'teapot', 'Cups, plates and a teapot for the best guests.', self::KIDS, ['featured' => true]),
            self::toy('KDZ-N0384', 'Doctor Play Set', 'Pretend Play', 560, 25, 'teapot-blue', 'Everything a young doctor needs for a teddy with a cold.', self::KIDS),
            self::toy('KDZ-1039', 'Toybliss Dream Kitchen 13pcs Set (28T-2), Ages 3+', 'Pretend Play', 679, 24, 'teapot', 'Thirteen pieces for a first kitchen.', self::KIDS, ['brand' => 'Toybliss']),
            self::toy('KDZ-1048', 'Toybliss Fruit Cutting Playset (K-815), Ages 3+', 'Pretend Play', 638, 24, 'teapot-blue', 'Fruit that can be cut and put together again.', self::KIDS, ['brand' => 'Toybliss']),
            self::toy('KDZ-1031', 'Toybliss Bakery 8pcs Playset (A35-4), Ages 3+', 'Pretend Play', 679, 22, 'teapot', 'Open a little bakery at home.', self::KIDS, ['brand' => 'Toybliss']),

            // Art & Stationery
            self::toy('KDZ-N0226', 'Play Dough Set – 12 Colors with Tools', 'Art & Stationery', 380, 55, 'crayons-pink', 'Twelve colours of dough with tools to cut and shape.', self::KIDS, ['material' => [], 'tags' => ['best-seller']]),
            self::toy('KDZ-N0015', '72-Color Pencil Set with Case', 'Art & Stationery', 1360, 20, 'crayons', 'Seventy-two colours, kept tidy in a case.', self::BIG, ['material' => ['Wood']]),
            self::toy('KDZ-N0021', 'Art Color Set – 145 Pieces', 'Art & Stationery', 1680, 18, 'crayons-pink', 'Pencils, crayons and paints in one big set.', self::BIG, ['material' => [], 'tags' => ['gift']]),
            self::toy('KDZ-N0115', 'Joytiti Soft Pastels – 24 Colors', 'Art & Stationery', 250, 44, 'crayons', 'Soft pastels for bright pictures.', self::BIG, ['material' => []]),

            // Outdoor & Sports
            self::toy('KDZ-N0119', 'Kids Cricket Bat & Ball Set – 24 Inch', 'Outdoor & Sports', 490, 30, 'ball', 'A light bat and a ball for the yard or the roof.', self::BIG),
            self::toy('KDZ-N0172', 'Mini Bowling Set – 10 Pins & 2 Balls', 'Outdoor & Sports', 550, 26, 'ball', 'Ten pins, two balls and a strike in the living room.', self::KIDS),
            self::toy('KDZ-N0124', 'Kids Football Goal Post Set with Net', 'Outdoor & Sports', 1780, 10, 'ball', 'A goal with a net, for matches at home.', self::BIG),

            // Music & Fun
            self::toy('KDZ-N0131', 'Kids Toy Guitar – 4 Strings', 'Music & Fun', 590, 24, 'guitar', 'A small guitar with four strings for first songs.', self::KIDS),
            self::toy('KDZ-N0096', '2-in-1 Xylophone & Piano Toy', 'Music & Fun', 1380, 16, 'guitar', 'A xylophone and a piano in one toy.', self::SMALL),
            self::toy('KDZ-N0378', 'Dinosaur Pop-It Fidget Toy', 'Music & Fun', 210, 90, 'puzzle-green', 'Pop the bubbles, turn it over and start again.', self::KIDS, ['featured' => true]),

            // Learning & Science
            self::toy('KDZ-N0343', 'Wooden Abacus for Kids – 55 Beads', 'Learning & Science', 560, 28, 'rings', 'Slide the beads and learn to count, add and take away.', self::KIDS, ['material' => ['Wood']]),
            self::toy('KDZ-N0048', 'Bangladesh Map Puzzle – Districts & Divisions', 'Learning & Science', 720, 24, 'puzzle', 'Put the districts and divisions of Bangladesh in place.', self::BIG, ['small' => true]),
            self::toy('KDZ-N0045', 'Bangla Alphabet Puzzle Board', 'Learning & Science', 220, 50, 'puzzle-green', 'The Bangla letters, one piece at a time.', self::SMALL),
            self::toy('KDZ-1024', 'Toybliss Intelligent Phone with Sounds (HE0508), Ages 1+', 'Learning & Science', 892, 20, 'robot', 'A toy phone with sounds for little talkers.', self::BABY, ['brand' => 'Toybliss', 'batteries' => true]),

            // Soft Toys
            self::toy('KDZ-1097', 'Premium 1055 Dalmatian Soft Toy', 'Soft Toys', 2533, 12, 'teddy-grey', 'A soft dog to hug.', self::KIDS, ['material' => ['Fabric'], 'tags' => ['gift']]),
            self::toy('KDZ-1096', 'Premium 1056 Sitting Elephant Soft Toy', 'Soft Toys', 2533, 14, 'teddy', 'A soft elephant that likes to sit next to you.', self::KIDS, ['material' => ['Fabric'], 'tags' => ['gift']]),

            // Books
            self::book('BOOK-573168', 'কিডস বিগ পিকচার বুক বর্নমালা', 'ABC & Alphabet', 156, 70, 'book', 'বড় ছবিতে বাংলা বর্ণমালা।'),
            self::book('BOOK-573176', 'কিডস বিগ পিকচার বুক এ বি সি', 'ABC & Alphabet', 156, 70, 'book-green', 'বড় ছবিতে ইংরেজি বর্ণমালা।'),
            self::book('BOOK-215235', 'বর্ণমালা', 'ABC & Alphabet', 69, 80, 'book', 'ছোটদের প্রথম বর্ণমালার বই।'),
            self::book('BOOK-573179', 'কিডস বিগ পিকচার বুক নাম্বার ও সংখ্যা', 'Numbers & Counting', 156, 60, 'book-green', 'ছবি দেখে গোনা শেখা।'),
            self::book('BOOK-573172', 'কিডস বিগ পিকচার বুক এনিমেল', 'First Words & Picture Books', 156, 60, 'book', 'বড় ছবিতে চেনা পশু।'),
            self::book('BOOK-394743', 'Kids Foam Book Series Rhymes', 'Nursery Rhymes', 239, 40, 'book-green', 'Favourite rhymes in a soft foam book.'),
            self::book('BOOK-395339', 'কিডস প্রি স্কুল বক্স ১২ টি বই', 'Pre-school Boxes', 619, 25, 'book', 'স্কুলের আগে পড়ার জন্য ১২টি বই এক বাক্সে।'),

            // Damaged Box Deals
            self::toy('KDZ-0250', 'Barbie HCD29 Color Reveal Tie Dye Fashion Maker, Ages 3+ (Damage Box)', 'Dolls & Dollhouses', 5540, 11, 'doll', 'The box is damaged, so it costs much less.', self::KIDS, ['compare' => 13850, 'brand' => 'Barbie', 'small' => true, 'also' => ['Damaged Box Deals']]),
            self::toy('KDZ-0104', 'Hot Wheels DLB45 Pop Culture Car Asst, Ages 3+ (Damage Box)', 'Cars & Vehicles', 359, 30, 'car-blue', 'The box is damaged, so it costs much less.', self::KIDS, ['compare' => 899, 'brand' => 'Hot Wheels', 'material' => ['Metal'], 'also' => ['Damaged Box Deals']]),

            // Gift Bundles
            self::bundle('KDZ-B10', 'Learn & Play Bundle', 2320, 2583, ['KDZ-0621', 'KDZ-1024', 'KDZ-0950'], 'An animal puzzle, a toy phone and a jar of magnetic letters.', self::SMALL),
            self::bundle('KDZ-B09', 'Family Game Night Bundle', 1580, 1765, ['KDZ-0054', 'KDZ-0008', 'KDZ-0091'], 'Cards, a cube and a board game for one evening.', self::BIG),
            self::bundle('KDZ-B04', 'Little Chef Bundle', 1790, 1996, ['KDZ-1039', 'KDZ-1048', 'KDZ-1031'], 'A kitchen, fruit to cut and a bakery.', self::KIDS),
            self::bundle('KDZ-TB02', 'Bangla Bornomala Bundle', 1410, 1568, ['BOOK-573168', 'BOOK-215235', 'KDZ-0031'], 'Two books of Bangla letters and a set of blocks.', self::SMALL),
        ];
    }

    /** @return array<string, list<array{0: string, 1: int, 2: string, 3: bool}>> product code => name, stars, text, verified */
    public static function reviews(): array
    {
        return [
            'KDZ-N0001' => [
                ['Sample Customer A', 5, 'আমার ছেলে সারাদিন এই গাড়িগুলো নিয়ে খেলে। রং সুন্দর, চাকা ভালো ঘোরে।', true],
                ['Sample Customer B', 4, 'Strong little cars. Delivery took one day longer than expected.', false],
            ],
            'KDZ-N0055' => [
                ['Sample Customer C', 5, 'Big pieces, easy for my daughter to hold. Packed carefully.', true],
                ['Sample Customer D', 4, 'ব্লকগুলো বড় আর মজবুত, তবে বাক্সটা একটু বড় জায়গা নেয়।', false],
            ],
            'KDZ-N0144' => [
                ['Sample Customer E', 5, 'ছুটির দিনে সবাই মিলে খেলি। দুই পাশে দুই খেলা, দারুণ।', true],
                ['Sample Customer F', 3, 'Good board, but the pieces are quite small.', false],
            ],
            'KDZ-N0254' => [
                ['Sample Customer G', 5, 'রংগুলো উজ্জ্বল, বাচ্চা নিজে নিজে সাজাতে শিখে গেছে।', true],
            ],
            'KDZ-N0324' => [
                ['Sample Customer H', 5, 'We have tea every afternoon now!', true],
                ['Sample Customer I', 4, 'কাপ আর প্লেট সুন্দর, মেয়ে খুব খুশি।', false],
            ],
            'KDZ-N0463' => [
                ['Sample Customer J', 4, 'Turns smoothly. Bought the 3x3 first, now we want the 4x4.', true],
            ],
            'BOOK-573168' => [
                ['Sample Customer K', 5, 'বড় বড় ছবি, অক্ষর চেনাতে খুব কাজে দেয়।', true],
            ],
            'KDZ-B10' => [
                ['Sample Customer L', 5, 'A ready birthday gift, and cheaper than buying one by one.', true],
            ],
        ];
    }

    /** Products are [code, variation title or null, offer price in poisha]. @return array<string, mixed> */
    public static function marketing(): array
    {
        return [
            'page' => [
                'title' => 'বিগ বিল্ডিং ব্লক ৮২ পিস — বিশেষ অফার',
                'slug' => 'big-building-blocks-offer',
                'seo_title' => 'বিগ বিল্ডিং ব্লক ৮২ পিস — ফ্রি ডেলিভারি',
                'seo_description' => 'ছোট হাতের জন্য ৮২টি বড় ব্লক। সারা দেশে ফ্রি ডেলিভারি, ক্যাশ অন ডেলিভারি।',
            ],
            'main' => ['KDZ-N0055', null, 250000],
            'side' => ['KDZ-N0335', null, 38000],
            'hero' => ['heading' => 'খেলতে খেলতে শেখার বিল্ডিং ব্লক', 'subheading' => '৮২ পিস এখন মাত্র ৳২,৫০০ — সারা দেশে ফ্রি ডেলিভারি। পণ্য হাতে পেয়ে টাকা দিন।'],
            'features' => ['heading' => 'কেন এই ব্লক?', 'items' => [
                ['title' => 'বড় বড় ব্লক', 'text' => 'ছোট হাতে ধরা সহজ, সাজানোও সহজ।'],
                ['title' => 'রং ও আকার শেখা', 'text' => 'খেলতে খেলতেই শিশু রং, আকার আর গোনা শেখে।'],
                ['title' => 'ক্যাশ অন ডেলিভারি', 'text' => 'পণ্য দেখে তারপর টাকা দিন।'],
                ['title' => 'রিটার্ন সুবিধা', 'text' => 'সমস্যা হলে আমরা বদলে দেব।'],
            ]],
            'combo' => ['Playtime combo: ring tower + bowling set', [['KDZ-N0254', null], ['KDZ-N0172', null]], 90000],
            'tier' => ['Buy 3+ children\'s books: 10% off', 'BOOK-%'], // which products: code pattern
            'own_design' => [
                'product' => ['KDZ-1096', null, 230000], 'slug' => 'elephant-own-design',
                'title' => 'তুলতুলে হাতি — নিজের AI দিয়ে ডিজাইন করা পেজ',
                'words' => [ // texts of the sample file to change
                    'সরাসরি বাগান থেকে, কোনো ভেজাল ছাড়া' => 'নরম, তুলতুলে আর জড়িয়ে ধরার জন্য তৈরি',
                    '১০০% খাঁটি, ল্যাব টেস্ট করা' => 'নরম কাপড়ে তৈরি',
                    'প্রতিটি দানা বাছাই করা' => 'প্রতিটি পুতুল দেখে নেওয়া',
                    'আমরা নিজেরা বাছাই করে প্যাকেট করি' => 'আমরা নিজেরা দেখে প্যাকেট করি',
                ],
            ],
        ];
    }

    /** @return list<array<string, mixed>> */
    public static function banners(): array
    {
        return [
            ['placement' => 'home_hero', 'title' => 'খেলায় খেলায় শেখা', 'subtitle' => 'Toys, picture books and art supplies for curious kids', 'button' => 'এখনই কিনুন', 'link' => '/shop',
                'size' => [1600, 600], 'background' => ['#a78bfa', '#6d28d9'], 'items' => [['blocks', '#ef4444', '#f59e0b', 1180, 60, 0.95], ['teddy', '#c68642', '#ef4444', 1880, 160, 0.84]]],
            ['placement' => 'home_hero', 'title' => 'ছোটদের গাড়ির মেলা', 'subtitle' => 'Cars, trains and race tracks', 'button' => 'দেখুন', 'link' => '/category/cars-vehicles',
                'size' => [1600, 600], 'background' => ['#fbbf24', '#f97316'], 'items' => [['train', '#3b82f6', '#ef4444', 1160, 20, 0.95], ['car', '#e02424', '#facc15', 1900, 290, 0.72]]],
            ['placement' => 'home_side', 'title' => 'উপহারের জন্য তৈরি', 'subtitle' => 'Gift bundles that cost less than the parts', 'button' => null, 'link' => '/category/gift-bundles',
                'size' => [800, 660], 'background' => ['#f9a8d4', '#db2777'], 'items' => [['giftbox', '#fb7185', '#facc15', 206, 160, 0.8]]],
            ['placement' => 'home_middle', 'title' => 'ঘরে বসেই খেলনা', 'subtitle' => 'Toys for every age, delivered across Bangladesh', 'button' => 'এখনই কিনুন', 'link' => '/shop',
                'size' => [1600, 400], 'background' => ['#34d399', '#059669'], 'items' => [['ball', '#ef4444', '#3b82f6', 1900, 120, 0.8], ['rings', '#ef4444', '#3b82f6', 2560, 60, 0.88], ['robot', '#38bdf8', '#facc15', 3200, 40, 0.86]]],
        ];
    }

    /**
     * One toy. Prices are in taka here. More: compare, brand, material (default plastic), batteries, small (contains
     * small parts), players, featured, tags, also (more categories), sizes, colours, option.
     *
     * @param  list<string>  $ages
     * @param  array<string, mixed>  $more
     * @return array<string, mixed>
     */
    private static function toy(string $sku, string $name, string $category, int $price, int $stock, string $look, string $short, array $ages, array $more = []): array
    {
        $details = array_filter(['Age' => $ages, 'Material' => $more['material'] ?? ['Plastic'], 'Players' => $more['players'] ?? null])
            + ['Needs batteries' => $more['batteries'] ?? false, 'Contains small parts' => $more['small'] ?? false];

        return self::product($sku, $name, [$category, ...($more['also'] ?? [])], $price, $stock, $look, $short, $details, $more);
    }

    /** @return array<string, mixed> */
    private static function book(string $sku, string $name, string $category, int $price, int $stock, string $look, string $short): array
    {
        return self::product($sku, $name, ['Books', $category], $price, $stock, $look, $short,
            ['Age' => self::KIDS, 'Material' => ['Paper']], ['brand' => 'Kids Books']);
    }

    /**
     * @param  list<string>  $parts  codes of the products inside
     * @param  list<string>  $ages
     * @return array<string, mixed>
     */
    private static function bundle(string $sku, string $name, int $price, int $compare, array $parts, string $short, array $ages): array
    {
        return self::product($sku, $name, ['Gift Bundles'], $price, 0, 'giftbox', $short, ['Age' => $ages],
            ['compare' => $compare, 'bundle' => $parts, 'featured' => true, 'tags' => ['combo', 'gift']]);
    }

    /**
     * @param  list<string>  $categories
     * @param  array<string, mixed>  $details
     * @param  array<string, mixed>  $more
     * @return array<string, mixed>
     */
    private static function product(string $sku, string $name, array $categories, int $price, int $stock, string $look, string $short, array $details, array $more): array
    {
        return [
            'sku' => $sku, 'name' => $name, 'categories' => $categories, 'brand' => $more['brand'] ?? null,
            'price' => $price * 100, 'compare' => isset($more['compare']) ? $more['compare'] * 100 : null, 'stock' => $stock,
            'look' => self::LOOKS[$look], 'short' => $short, 'details' => $details,
            'sizes' => array_map(fn (int $taka) => $taka * 100, $more['sizes'] ?? []),
        ] + array_intersect_key($more, array_flip(['featured', 'tags', 'colours', 'option', 'bundle']));
    }
}
