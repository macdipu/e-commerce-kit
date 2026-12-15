<?php

namespace App\Domain\Shipping\Couriers;

use App\Domain\Shipping\Enums\ShipmentStatus;

final class BookingResult
{
    /** @param array<string, mixed> $response safe to store (no secrets) */
    public function __construct(
        public readonly ?string $consignmentId,
        public readonly ?string $trackingCode,
        public readonly ShipmentStatus $status,
        public readonly ?string $rawStatus,
        public readonly ?int $courierFee = null,
        public readonly array $response = [],
    ) {}
}
