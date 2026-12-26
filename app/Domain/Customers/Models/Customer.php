<?php

namespace App\Domain\Customers\Models;

use App\Domain\Orders\Models\Order;
use App\Domain\Wholesale\Models\CustomerGroup;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * A shopper, identified by mobile number (guest checkout creates one automatically).
 * Shoppers can also sign in (SMS code, password or Google: Settings → Customer sign-in).
 *
 * @property int $id
 * @property string|null $phone
 * @property string|null $google_id
 * @property string|null $name
 * @property string|null $email
 * @property string|null $avatar_path profile picture on the media disk
 * @property bool $is_blocked
 * @property string|null $blocked_reason
 * @property string|null $notes
 * @property int $orders_count
 * @property int $delivered_count
 * @property int $cancelled_count
 * @property int $returned_count
 * @property int $total_spent
 * @property Carbon|null $last_order_at
 * @property Carbon|null $phone_verified_at
 * @property int|null $customer_group_id whose prices they get (Wholesale)
 * @property int|null $credit_limit poisha they may owe; empty = may not buy on account (CustomerCredit)
 */
class Customer extends Authenticatable
{
    /** @use HasApiTokens<PersonalAccessToken> */
    use HasApiTokens; // signed-in phones (App\Domain\CustomerApi\AppTokens)

    protected $fillable = ['phone', 'name', 'email'];

    protected $hidden = ['password', 'remember_token', 'google_id'];

    /** A new shopper has no "keep me signed in" token or picture yet (pages read both). */
    protected $attributes = ['remember_token' => null, 'avatar_path' => null, 'customer_group_id' => null, 'credit_limit' => null];

    protected function casts(): array
    {
        return [
            'is_blocked' => 'boolean',
            'phone_verified_at' => 'datetime',
            'last_order_at' => 'datetime',
            'orders_count' => 'integer',
            'delivered_count' => 'integer',
            'cancelled_count' => 'integer',
            'returned_count' => 'integer',
            'total_spent' => 'integer',
            'credit_limit' => 'integer',
            'password' => 'hashed',
        ];
    }

    /**
     * The customer with this (normalised) number, made when new, and locked for the transaction
     * that asks. Two orders from a new number at the same moment end up on one customer.
     */
    public static function lockByPhone(string $phone): self
    {
        $find = fn (): ?self => self::query()->where('phone', $phone)->lockForUpdate()->first();
        if ($found = $find()) {
            return $found;
        }
        self::query()->insertOrIgnore(['phone' => $phone, 'created_at' => now(), 'updated_at' => now()]);

        return $find() ?? throw (new ModelNotFoundException)->setModel(self::class);
    }

    /** @return BelongsTo<CustomerGroup, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(CustomerGroup::class, 'customer_group_id');
    }

    /** @return HasMany<Order, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class)->latest('placed_at');
    }

    /** @return HasMany<WishlistItem, $this> */
    public function wishlistItems(): HasMany
    {
        return $this->hasMany(WishlistItem::class);
    }

    /** @return HasMany<CustomerAddress, $this> */
    public function addresses(): HasMany
    {
        return $this->hasMany(CustomerAddress::class);
    }

    /** Share of finished orders that were delivered (null if none finished yet). */
    public function deliverySuccessRate(): ?int
    {
        $finished = $this->delivered_count + $this->returned_count;

        return $finished === 0 ? null : (int) round($this->delivered_count * 100 / $finished);
    }

    /** Share of finished orders that came back (returned or failed delivery); null if none finished yet. */
    public function returnRate(): ?int
    {
        $finished = $this->delivered_count + $this->returned_count;

        return $finished === 0 ? null : (int) round($this->returned_count * 100 / $finished);
    }

    /** low | med | high from the return rate, none without history (matches the `.risk` classes). */
    public function riskLevel(): string
    {
        $rate = $this->returnRate();

        return match (true) {
            $rate === null => 'none',
            $rate < 10 => 'low',
            $rate < 30 => 'med',
            default => 'high',
        };
    }

    /** Up to two letters for the avatar circle. */
    public function initials(): string
    {
        $words = preg_split('/\s+/u', trim((string) $this->name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $letters = array_map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)), array_slice($words, 0, 2));

        return implode('', $letters) ?: '?';
    }

    /** Public URL of the profile picture, or null to show the initial. */
    public function avatarUrl(): ?string
    {
        return $this->avatar_path ? Storage::disk(config('ecom.media_disk'))->url($this->avatar_path) : null;
    }
}
