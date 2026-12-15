<?php

namespace App\Domain\Fraud;

use App\Domain\Fraud\Models\OtpCode;

/**
 * Limits on SMS verification codes, so nobody can drain the shop's SMS balance
 * (Admin → Settings → Customer sign-in → SMS code limits). Counted from the codes
 * actually sent (otp_codes table), so the numbers survive cache clears and restarts.
 */
final class OtpLimits
{
    /** Suggested starting values, with the reasoning shown to the owner. */
    public const DEFAULTS = [
        'per_phone_day' => 5,    // a real shopper rarely needs more than 2; allows typos and a re-send
        'per_ip_hour' => 10,     // a family or office on one Wi-Fi still fits
        'signin_day' => 200,     // codes for signing in, creating accounts and password resets
        'all_day' => 500,        // every code, including checkout verification of risky orders
    ];

    public const RANGES = [
        'per_phone_day' => [1, 50],
        'per_ip_hour' => [1, 200],
        'signin_day' => [1, 100000],
        'all_day' => [1, 100000],
    ];

    /** Codes that are about signing in (checkout codes protect real orders and only count toward the total). */
    public const SIGN_IN_PURPOSES = ['account', 'register', 'reset', 'number', 'confirm'];

    /** A short, fixed burst limit per number, on top of the daily one. */
    public const PER_PHONE_10_MIN = 3;

    public static function get(string $key): int
    {
        [$min, $max] = self::RANGES[$key];

        return max($min, min($max, (int) settings('otp_limits.'.$key, self::DEFAULTS[$key])));
    }

    public static function sentToday(bool $signInOnly = false): int
    {
        return OtpCode::query()->where('created_at', '>=', now()->startOfDay())
            ->when($signInOnly, fn ($q) => $q->whereIn('purpose', self::SIGN_IN_PURPOSES))
            ->count();
    }

    public static function sentTodayTo(string $phone): int
    {
        return OtpCode::query()->where('phone', $phone)->where('created_at', '>=', now()->startOfDay())->count();
    }

    /** True when the shop-wide daily limit for this kind of code is used up. */
    public static function shopLimitReached(string $purpose): bool
    {
        if (self::sentToday() >= self::get('all_day')) {
            return true;
        }

        return in_array($purpose, self::SIGN_IN_PURPOSES, true) && self::sentToday(true) >= self::get('signin_day');
    }
}
