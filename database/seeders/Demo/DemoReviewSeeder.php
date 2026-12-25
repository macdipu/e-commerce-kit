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
    public function run(ReviewService $reviews): void
    {
        AppMode::assertDemo('Demo reviews');

        foreach (DemoShop::reviews() as $sku => $items) {
            $product = Product::query()->where('sku', $sku)->first();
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
