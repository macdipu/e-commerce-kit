<?php

namespace App\Domain\Payments\Gateways;

final class Initiation
{
    /** @param array<string, mixed> $raw */
    public function __construct(
        public readonly ?string $redirectUrl,
        public readonly ?string $gatewayPaymentId = null,
        public readonly array $raw = [],
    ) {}
}
