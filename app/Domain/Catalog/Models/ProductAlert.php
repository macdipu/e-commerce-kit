<?php

namespace App\Domain\Catalog\Models;

use App\Domain\Customers\Models\Customer;
use App\Domain\Landing\Models\LandingPage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Someone asked to be told about a product: "tell me when it is back" (back_in_stock) or the
 * pre-order waitlist (preorder_waitlist). One SMS when the product can be ordered, then done.
 *
 * @property int $id
 * @property int $product_id
 * @property int|null $customer_id
 * @property int|null $landing_page_id
 * @property string $kind
 * @property string|null $name
 * @property string $phone
 * @property Carbon|null $notified_at
 * @property Carbon $created_at
 */
class ProductAlert extends Model
{
    public const BACK_IN_STOCK = 'back_in_stock';

    public const WAITLIST = 'preorder_waitlist';

    protected $fillable = ['product_id', 'customer_id', 'landing_page_id', 'kind', 'name', 'phone'];

    protected function casts(): array
    {
        return ['notified_at' => 'datetime'];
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

    /** @return BelongsTo<LandingPage, $this> */
    public function landingPage(): BelongsTo
    {
        return $this->belongsTo(LandingPage::class);
    }
}
