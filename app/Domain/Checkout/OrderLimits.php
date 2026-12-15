<?php

namespace App\Domain\Checkout;

use App\Domain\Orders\Models\Order;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Limits on orders placed by shoppers (checkout page and landing-page order form), so a script
 * cannot create thousands of fake orders and make the shop pay for an SMS to a stranger each time.
 *
 * These are on top of the short "30 tries a minute" burst limit in the order forms.
 * Orders created by staff in the admin panel never pass through here.
 */
final class OrderLimits
{
    /**
     * Starting values. Many Bangladeshi mobile users share one carrier IP address,
     * so the per-connection numbers are deliberately not lower than this.
     */
    public const DEFAULTS = [
        'per_ip_hour' => 10,    // orders from one internet connection in an hour
        'per_ip_day' => 40,     // orders from one internet connection in 24 hours
        'per_phone_day' => 5,   // orders for one mobile number in 24 hours
    ];

    /** An owner can change a limit later with the setting "order_limits.<key>". */
    public static function get(string $key): int
    {
        return max(1, (int) settings('order_limits.'.$key, self::DEFAULTS[$key]));
    }

    /** Quick look (counts nothing): has this connection already used up its orders? */
    public static function ipLimitReached(?string $ip): bool
    {
        if ($ip === null || $ip === '') {
            return false;
        }

        return RateLimiter::tooManyAttempts(self::hourKey($ip), self::get('per_ip_hour'))
            || RateLimiter::tooManyAttempts(self::dayKey($ip), self::get('per_ip_day'));
    }

    /**
     * Count one order for this connection, just before it is placed.
     * Returns false when that order would be over the hourly or daily limit.
     */
    public static function reserveForIp(?string $ip): bool
    {
        if ($ip === null || $ip === '') {
            return true;
        }
        $hour = RateLimiter::hit(self::hourKey($ip), 3600);
        $day = RateLimiter::hit(self::dayKey($ip), 86400);

        return $hour <= self::get('per_ip_hour') && $day <= self::get('per_ip_day');
    }

    /** Give the order back when it was not placed after all (for example, a product just sold out). */
    public static function releaseForIp(?string $ip): void
    {
        if ($ip === null || $ip === '') {
            return;
        }
        RateLimiter::decrement(self::hourKey($ip), 3600);
        RateLimiter::decrement(self::dayKey($ip), 86400);
    }

    /**
     * Has this mobile number already placed its orders for the day? Counted from the real orders
     * (not the cache). Orders created by staff do not count. $exceptToken is the checkout being
     * submitted now, so pressing the button twice on the same order is never refused.
     */
    public static function phoneLimitReached(string $normalizedPhone, ?string $exceptToken = null): bool
    {
        return Order::query()
            ->where('shipping_phone', $normalizedPhone)
            ->whereNull('created_by')
            ->where('placed_at', '>=', now()->subDay())
            ->when($exceptToken, fn ($q) => $q->where(fn ($w) => $w->whereNull('checkout_token')->orWhere('checkout_token', '!=', $exceptToken)))
            ->count() >= self::get('per_phone_day');
    }

    /** Friendly message shown to the shopper when a limit is reached. */
    public static function message(): string
    {
        return __('Too many orders have been placed from here today. Please call us and we will take your order by phone.');
    }

    private static function hourKey(string $ip): string
    {
        return 'orders-hour:'.$ip;
    }

    private static function dayKey(string $ip): string
    {
        return 'orders-day:'.$ip;
    }
}
