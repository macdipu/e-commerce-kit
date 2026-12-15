<?php

namespace App\Domain\Payments\Gateways;

/** What the gateway (server-to-server) says about a payment. */
final class Confirmation
{
    public const PAID = 'paid';

    public const FAILED = 'failed';

    public const CANCELLED = 'cancelled';

    public const PENDING = 'pending';   // still in progress at the gateway

    public const UNKNOWN = 'unknown';   // could not reach the gateway — try again later

    /** @param array<string, mixed> $raw redacted gateway response */
    public function __construct(
        public readonly string $status,
        public readonly ?int $amount = null,           // poisha, as reported by the gateway
        public readonly ?string $currency = null,
        public readonly ?string $merchantTranId = null, // our attempt id, as echoed by the gateway
        public readonly ?string $trxId = null,
        public readonly bool $riskFlag = false,
        public readonly ?string $payerAccount = null,
        public readonly array $raw = [],
        public readonly ?string $message = null,
    ) {}

    public static function unknown(string $message, array $raw = []): self
    {
        return new self(self::UNKNOWN, raw: $raw, message: $message);
    }
}
