<?php

namespace App\Domain\Reviews\Models;

use App\Domain\Catalog\Models\Product;
use App\Domain\Customers\Models\Customer;
use App\Domain\Orders\Models\Order;
use App\Domain\Reviews\Enums\FeedbackSource;
use App\Domain\Settings\AppMode;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * A customer review. Created only through ReviewService (guarded model).
 *
 * @property int $id
 * @property int $product_id
 * @property-read Product $product
 * @property int $rating
 * @property string $status
 * @property bool $is_verified
 * @property bool $is_demo
 * @property list<array{thumb: string, large: string}>|null $images
 * @property array{thumb: string, large: string}|null $screenshot
 * @property string|null $avatar_path
 * @property FeedbackSource|null $source empty = written on the website
 * @property string|null $source_link
 * @property int|null $added_by
 */
class Review extends Model
{
    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'images' => 'array',
            'screenshot' => 'array',
            'source' => FeedbackSource::class,
            'is_verified' => 'boolean',
            'is_demo' => 'boolean',
            'moderated_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<User, $this> */
    public function moderator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'moderated_by');
    }

    /** The staff member who copied it in from outside the website. @return BelongsTo<User, $this> */
    public function adder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by');
    }

    /** The profile photo saved with the review, else the customer's own account photo. */
    public function avatarUrl(): ?string
    {
        if ($this->avatar_path) {
            return Storage::disk(config('hellosquare.media_disk'))->url($this->avatar_path);
        }

        return $this->customer_id ? $this->customer?->avatarUrl() : null;
    }

    /** @return array{thumb: string, large: string}|null */
    public function screenshotUrls(): ?array
    {
        if (! $this->screenshot) {
            return null;
        }
        $disk = Storage::disk(config('hellosquare.media_disk'));

        return ['thumb' => $disk->url($this->screenshot['thumb']), 'large' => $disk->url($this->screenshot['large'])];
    }

    /** Approved reviews customers may see. Sample (demo) reviews never appear in production. */
    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', self::APPROVED)
            ->when(AppMode::isProduction(), fn ($q) => $q->where('is_demo', false));
    }

    /** @return list<array{thumb: string, large: string}> */
    public function imageUrls(): array
    {
        $disk = Storage::disk(config('hellosquare.media_disk'));

        return array_map(fn ($i) => ['thumb' => $disk->url($i['thumb']), 'large' => $disk->url($i['large'])], $this->images ?? []);
    }
}
