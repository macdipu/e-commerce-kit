<?php

namespace App\Domain\Fraud\Providers;

use App\Domain\Fraud\Contracts\CourierHistoryProvider;
use App\Domain\Fraud\CourierRecord;
use App\Domain\Fraud\ProviderUnavailable;
use App\Domain\Settings\AppMode;

/**
 * Demo courier history so the fraud features can be tried without API keys.
 * Last digit of the phone decides the result:
 *   0     → API unavailable (tests the fallback)
 *   1–2   → poor record (40% delivered)
 *   3–4   → no history
 *   5–9   → good record (95% delivered)
 * Refused in production mode.
 */
class MockCourierHistory implements CourierHistoryProvider
{
    public function key(): string
    {
        return 'mock';
    }

    public function isConfigured(): bool
    {
        return AppMode::isDemo();
    }

    public function lookup(string $phone): CourierRecord
    {
        AppMode::assertDemo('The mock courier history');

        return match ((int) substr($phone, -1)) {
            0 => throw new ProviderUnavailable('Mock courier API is down (phone ends in 0).'),
            1, 2 => new CourierRecord(10, 4, 6, 4000, 2, ['mock' => true]),
            3, 4 => new CourierRecord(0, 0, 0, null, 0, ['mock' => true]),
            default => new CourierRecord(20, 19, 1, 9500, 0, ['mock' => true]),
        };
    }
}
