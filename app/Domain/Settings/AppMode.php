<?php

namespace App\Domain\Settings;

use RuntimeException;

/**
 * DEMO vs PRODUCTION mode (APP_MODE). See docs/DECISIONS.md D-009.
 * Production refuses mock integrations and demo data.
 */
class AppMode
{
    public const DEMO = 'demo';

    public const PRODUCTION = 'production';

    public static function current(): string
    {
        // Fail safe: only an explicit "demo" turns on fake payments, couriers and
        // sample data. A missing or misspelled APP_MODE is treated as production.
        $mode = strtolower(trim((string) config('hellosquare.mode', self::PRODUCTION)));

        return $mode === self::DEMO ? self::DEMO : self::PRODUCTION;
    }

    public static function isDemo(): bool
    {
        return self::current() === self::DEMO;
    }

    public static function isProduction(): bool
    {
        return self::current() === self::PRODUCTION;
    }

    /** Call before using any mock/fake integration or demo data. */
    public static function assertDemo(string $what): void
    {
        if (self::isProduction()) {
            throw new RuntimeException(
                "{$what} is only allowed in demo mode. This site runs with APP_MODE=production, "
                .'so mock services and sample data are blocked to protect real customers.'
            );
        }
    }
}
