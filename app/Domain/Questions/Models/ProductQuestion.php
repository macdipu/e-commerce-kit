<?php

namespace App\Domain\Questions\Models;

use App\Domain\Catalog\Models\Product;
use App\Domain\Customers\Models\Customer;
use App\Domain\Reviews\Enums\FeedbackSource;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A question a signed-in shopper asked about a product, or one a customer asked elsewhere
 * (Facebook, WhatsApp...) that the shop copied in, with where it came from. Everyone sees it once the shop answers
 * (unless hidden); the shopper who asked also sees it while it waits.
 *
 * @property int $id
 * @property int $product_id
 * @property int|null $customer_id empty when the question was asked outside the website
 * @property string|null $asker_name name typed in by staff for a question asked outside the website
 * @property FeedbackSource|null $source
 * @property int|null $added_by
 * @property string $question
 * @property string|null $answer
 * @property int|null $answered_by
 * @property Carbon|null $answered_at
 * @property bool $is_hidden
 * @property Carbon $created_at
 */
class ProductQuestion extends Model
{
    protected $fillable = ['product_id', 'customer_id', 'question'];

    protected function casts(): array
    {
        return ['answered_at' => 'datetime', 'is_hidden' => 'boolean', 'source' => FeedbackSource::class];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<User, $this> */
    public function answerer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'answered_by');
    }

    /** Full name for the admin list: the customer account, else the name staff typed in. */
    public function askerFullName(): string
    {
        return trim((string) ($this->customer?->name ?: $this->asker_name)) ?: __('Customer');
    }

    /** @return BelongsTo<User, $this> */
    public function adder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by');
    }

    /** Answered and not hidden: shown to everyone. @param Builder<self> $query */
    public function scopePublished(Builder $query): void
    {
        $query->where('is_hidden', false)->whereNotNull('answered_at');
    }

    public function isAnswered(): bool
    {
        return $this->answered_at !== null && filled($this->answer);
    }

    /** First name only, for the public list ("Rahim"). */
    public function askerName(): string
    {
        $name = trim((string) ($this->customer?->name ?: $this->asker_name));

        return $name !== '' ? explode(' ', $name)[0] : __('Customer');
    }
}
