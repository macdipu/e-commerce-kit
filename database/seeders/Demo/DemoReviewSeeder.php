<?php

namespace Database\Seeders\Demo;

use App\Domain\Catalog\Models\Product;
use App\Domain\Reviews\Models\Review;
use App\Domain\Reviews\ReviewService;
use App\Domain\Settings\AppMode;
use Illuminate\Database\Seeder;

/**
 * Sample reviews, written for the demo store. Every one is flagged is_demo,
 * shows a "Sample review" badge and is hidden automatically in production.
 */
class DemoReviewSeeder extends Seeder
{
    private const SAMPLES = [
        'cold-pressed-mustard-oil' => [
            ['Sample Customer A', 5, 'ঝাঁঝ একদম ঠিকঠাক, ভর্তা আর মাছ ভাজায় দারুণ লেগেছে। প্যাকেট ভালোভাবে এসেছে।', true],
            ['Sample Customer B', 4, 'Good smell and colour. Delivery took one day longer than expected.', false],
        ],
        'sundarbans-wild-honey' => [
            ['Sample Customer C', 5, 'ঘন মধু, চায়ে আর গরম পানিতে নিয়মিত খাচ্ছি। আবার অর্ডার করব।', true],
            ['Sample Customer D', 4, 'Nice taste. I wish there was a larger jar option.', false],
        ],
        'pure-cow-ghee' => [
            ['Sample Customer E', 5, 'Fresh aroma, perfect for polao. Packed carefully.', true],
        ],
        'premium-medjool-dates' => [
            ['Sample Customer F', 5, 'খেজুরগুলো বড় আর নরম। ইফতারে সবার পছন্দ হয়েছে।', true],
            ['Sample Customer G', 3, 'Good quality but a bit pricey for me.', false],
        ],
        'turmeric-powder' => [
            ['Sample Customer H', 4, 'রং আর গন্ধ ভালো, রান্নায় অল্পতেই হয়।', false],
        ],
    ];

    public function run(ReviewService $reviews): void
    {
        AppMode::assertDemo('Demo reviews');

        foreach (DemoShop::current()?->reviews() ?? self::SAMPLES as $slug => $items) {
            $product = Product::query()->where('slug', $slug)->first();
            if (! $product || Review::query()->where('product_id', $product->id)->where('is_demo', true)->exists()) {
                continue;
            }
            foreach ($items as $i => [$name, $rating, $body, $verified]) {
                (new Review)->forceFill([
                    'product_id' => $product->id,
                    'name' => $name,
                    'rating' => $rating,
                    'body' => $body,
                    'status' => Review::APPROVED,
                    'is_verified' => $verified,
                    'is_demo' => true,
                    'created_at' => now()->subDays(3 + $i * 4),
                    'updated_at' => now()->subDays(3 + $i * 4),
                ])->save();
            }
            $reviews->refreshRating($product);
        }
    }
}
