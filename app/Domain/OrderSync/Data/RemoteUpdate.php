<?php

namespace App\Domain\OrderSync\Data;

use App\Domain\Orders\Enums\OrderStatus;
use Carbon\CarbonInterface;

/**
 * One status change reported by the order management system, already translated:
 * $status is the E-Commerce Kit status to move the order to, or null to leave it as it is
 * (for example "Exchange", which E-Commerce Kit has no status for). Money in poisha.
 */
final readonly class RemoteUpdate
{
    public function __construct(
        public ?string $deliveryId,
        public ?int $sequence,
        public ?int $externalOrderId,
        public ?string $remoteId,
        public ?string $approvedId,
        public ?string $approvedInvoice,
        public string $remoteStatus,
        public string $remoteStatusLabel,
        public ?OrderStatus $status,
        public ?string $courier = null,
        public ?string $trackingId = null,
        public ?string $consignmentId = null,
        public ?int $codAmount = null,
        public ?CarbonInterface $occurredAt = null,
        public string $event = 'order.status_changed',
    ) {}
}
