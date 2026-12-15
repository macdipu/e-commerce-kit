<?php

namespace App\Domain\Fraud\Contracts;

use App\Domain\Fraud\CourierRecord;
use App\Domain\Fraud\ProviderUnavailable;

/**
 * A source of a phone number's courier delivery history: an official API, or the shop's own
 * merchant login where the owner switched that on (docs/DECISIONS.md D-045, D-046).
 */
interface CourierHistoryProvider
{
    public function key(): string;

    public function isConfigured(): bool;

    /**
     * @throws ProviderUnavailable when the API is down, rate-limited or misconfigured
     */
    public function lookup(string $phone): CourierRecord;
}
