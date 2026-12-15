<?php

namespace App\Domain\Payments\Gateways;

final class RefundResult
{
    /** @param array<string, mixed> $raw */
    public function __construct(
        public readonly string $status,        // refunded | processing | failed
        public readonly ?string $gatewayRefundId = null,
        public readonly array $raw = [],
        public readonly ?string $message = null,
    ) {}
}
