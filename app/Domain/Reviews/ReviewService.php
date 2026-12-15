<?php

namespace App\Domain\Reviews;

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Services\ImageProcessor;
use App\Domain\Customers\Models\Customer;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Reviews\Enums\FeedbackSource;
use App\Domain\Reviews\Models\Review;
use App\Domain\Settings\AppMode;
use App\Domain\Support\Phone;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;

/**
 * Settings ("reviews.*"): enabled (true), require_purchase (false),
 * auto_approve_verified (false).
 *
 * Every review waits for moderation unless it is a verified purchase and
 * auto-approval is switched on. Ratings shown on cards come from approved,
 * real (non-sample) reviews only.
 */
class ReviewService
{
    public const IMAGE_SIZES = ['thumb' => 200, 'large' => 1000];

    /** A screenshot of the original review (Facebook comment, chat): wide enough to read. */
    public const SCREENSHOT_SIZES = ['thumb' => 240, 'large' => 1400];

    public const AVATAR_SIZES = ['avatar' => 160];

    public function __construct(private ImageProcessor $images) {}

    /**
     * @param  list<UploadedFile>  $photos
     *
     * @throws ReviewException
     */
    public function submit(Product $product, string $name, string $phone, int $rating, string $body, array $photos = [], ?string $ip = null): Review
    {
        if (! settings('reviews.enabled', true)) {
            throw new ReviewException(__('Reviews are switched off.'));
        }
        $phone = Phone::normalize($phone) ?? throw new ReviewException(__('Please enter a valid Bangladeshi mobile number.'));

        $key = 'review:'.$phone;
        if (RateLimiter::tooManyAttempts($key, 3) || ($ip && RateLimiter::tooManyAttempts('review-ip:'.$ip, 10))) {
            throw new ReviewException(__('Too many reviews. Please try again later.'));
        }
        if (Review::query()->where('product_id', $product->id)->where('phone', $phone)->where('status', '!=', Review::REJECTED)->exists()) {
            throw new ReviewException(__('You have already reviewed this product. Thank you!'));
        }

        $order = $this->deliveredOrderFor($product, $phone);
        if (! $order && settings('reviews.require_purchase', false)) {
            throw new ReviewException(__('Only customers who received this product can review it. Use the phone number you ordered with.'));
        }

        RateLimiter::hit($key, 86400);
        if ($ip) {
            RateLimiter::hit('review-ip:'.$ip, 3600);
        }

        $stored = [];
        foreach (array_slice($photos, 0, 3) as $photo) {
            $s = $this->images->store($photo, 'reviews', self::IMAGE_SIZES, 75);
            $stored[] = ['thumb' => $s['sizes']['thumb'], 'large' => $s['sizes']['large']];
        }

        $autoApprove = $order && settings('reviews.auto_approve_verified', false);

        $review = (new Review)->forceFill([
            'product_id' => $product->id,
            'order_id' => $order?->id,
            'customer_id' => Customer::query()->where('phone', $phone)->value('id'),
            'name' => mb_substr(trim(strip_tags($name)), 0, 80),
            'phone' => $phone,
            'rating' => max(1, min(5, $rating)),
            'body' => trim(strip_tags($body)),
            'images' => $stored ?: null,
            'status' => $autoApprove ? Review::APPROVED : Review::PENDING,
            'is_verified' => (bool) $order,
            'ip' => $ip,
        ]);
        $review->save();

        if ($autoApprove) {
            $this->refreshRating($product);
        }

        return $review;
    }

    /**
     * A real review the customer gave outside the website (a Facebook comment, a WhatsApp message,
     * a call), typed in by staff. It is published at once (staff are the moderators), always carries
     * where it came from, and gets "Verified purchase" only when the phone number matches a
     * delivered order with this product.
     *
     * @param  array{name: string, rating: int, body: string, source: FeedbackSource, source_link?: string|null, phone?: string|null, given_on?: CarbonInterface|null}  $data
     * @param  list<UploadedFile>  $photos  photos the customer shared (3 at most)
     */
    public function addFromOutside(Product $product, array $data, User $by, array $photos = [], ?UploadedFile $screenshot = null, ?UploadedFile $avatar = null): Review
    {
        $phone = filled($data['phone'] ?? null) ? Phone::normalize((string) $data['phone']) : null;
        $order = $phone ? $this->deliveredOrderFor($product, $phone) : null;

        $stored = [];
        foreach (array_slice($photos, 0, 3) as $photo) {
            $s = $this->images->store($photo, 'reviews', self::IMAGE_SIZES, 75);
            $stored[] = ['thumb' => $s['sizes']['thumb'], 'large' => $s['sizes']['large']];
        }
        $shot = $screenshot ? $this->images->store($screenshot, 'reviews/screenshots', self::SCREENSHOT_SIZES, 80)['sizes'] : null;
        $face = $avatar ? $this->images->store($avatar, 'reviews/avatars', self::AVATAR_SIZES, 80)['sizes']['avatar'] : null;

        $givenOn = $data['given_on'] ?? null;
        $at = $givenOn && $givenOn->isPast() && ! $givenOn->isToday() ? $givenOn->copy()->setTime(12, 0) : now();

        $review = (new Review)->forceFill([
            'product_id' => $product->id,
            'order_id' => $order?->id,
            'customer_id' => $phone ? Customer::query()->where('phone', $phone)->value('id') : null,
            'name' => mb_substr(trim(strip_tags($data['name'])), 0, 80),
            'avatar_path' => $face,
            'phone' => $phone,
            'rating' => max(1, min(5, (int) $data['rating'])),
            'body' => trim(strip_tags($data['body'])),
            'images' => $stored ?: null,
            'screenshot' => $shot ? ['thumb' => $shot['thumb'], 'large' => $shot['large']] : null,
            'status' => Review::APPROVED,
            'is_verified' => (bool) $order,
            'source' => $data['source'],
            'source_link' => filled($data['source_link'] ?? null) ? (string) $data['source_link'] : null,
            'added_by' => $by->id,
            'moderated_by' => $by->id,
            'moderated_at' => now(),
            'created_at' => $at,
            'updated_at' => now(),
        ]);
        $review->save();
        $this->refreshRating($product);

        return $review;
    }

    /** A delivered order with this phone that contains the product (proves the purchase). */
    public function deliveredOrderFor(Product $product, string $phone): ?Order
    {
        return Order::query()
            ->where('shipping_phone', $phone)
            ->where('status', OrderStatus::Delivered)
            ->whereHas('items', fn ($q) => $q->where('product_id', $product->id))
            ->latest('id')
            ->first();
    }

    public function approve(Review $review, User $by): void
    {
        $this->moderate($review, Review::APPROVED, $by);
    }

    public function reject(Review $review, User $by): void
    {
        $this->moderate($review, Review::REJECTED, $by);
    }

    public function reply(Review $review, ?string $reply, User $by): void
    {
        $review->forceFill(['reply' => filled($reply) ? trim(strip_tags((string) $reply)) : null, 'moderated_by' => $by->id, 'moderated_at' => now()])->save();
    }

    public function delete(Review $review): void
    {
        $disk = Storage::disk(config('hellosquare.media_disk'));
        foreach ($review->images ?? [] as $image) {
            $disk->delete(array_values($image));
        }
        if ($review->screenshot) {
            $disk->delete(array_values($review->screenshot));
        }
        if ($review->avatar_path) {
            $disk->delete($review->avatar_path);
        }
        $product = $review->product;
        $review->delete();
        $this->refreshRating($product);
    }

    /** Recalculate the cached average and count shown on product cards. */
    public function refreshRating(Product $product): void
    {
        $stats = Review::query()
            ->where('product_id', $product->id)
            ->where('status', Review::APPROVED)
            ->when(AppMode::isProduction(), fn ($q) => $q->where('is_demo', false))
            ->toBase()
            ->selectRaw('COUNT(*) as c, AVG(rating) as a')
            ->first();

        DB::table('products')->where('id', $product->id)->update([
            'review_count' => (int) $stats->c,
            'rating_avg' => (int) round(((float) $stats->a) * 100),
        ]);
    }

    private function moderate(Review $review, string $status, User $by): void
    {
        $review->forceFill(['status' => $status, 'moderated_by' => $by->id, 'moderated_at' => now()])->save();
        $this->refreshRating($review->product);
    }
}
