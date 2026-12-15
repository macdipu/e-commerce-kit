<?php

namespace App\Domain\Shipping\Enums;

use App\Domain\Orders\Enums\OrderStatus;

/** One internal status for every courier (the courier's own text is kept as raw_status). */
enum ShipmentStatus: string
{
    case Pending = 'pending';               // booked, waiting for pickup
    case Picked = 'picked';
    case InTransit = 'in_transit';
    case OutForDelivery = 'out_for_delivery';
    case Delivered = 'delivered';
    case PartialDelivered = 'partial_delivered';
    case FailedAttempt = 'failed_attempt';
    case OnHold = 'on_hold';
    case Returned = 'returned';
    case Cancelled = 'cancelled';
    case Unknown = 'unknown';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Waiting for pickup',
            self::Picked => 'Picked up',
            self::InTransit => 'In transit',
            self::OutForDelivery => 'Out for delivery',
            self::Delivered => 'Delivered',
            self::PartialDelivered => 'Partly delivered',
            self::FailedAttempt => 'Delivery attempt failed',
            self::OnHold => 'On hold at courier',
            self::Returned => 'Returned',
            self::Cancelled => 'Cancelled',
            self::Unknown => 'Unknown',
        };
    }

    /** Order status this shipment status implies (null = leave the order alone). */
    public function orderStatus(): ?OrderStatus
    {
        return match ($this) {
            self::Picked, self::InTransit, self::OutForDelivery => OrderStatus::Shipped,
            self::Delivered => OrderStatus::Delivered,
            self::PartialDelivered => OrderStatus::PartialDelivered,
            self::FailedAttempt => OrderStatus::FailedDelivery,
            self::Returned => OrderStatus::Returning, // staff mark it Returned (good or damaged) when the parcel arrives
            default => null,
        };
    }

    public function isFinal(): bool
    {
        return in_array($this, [self::Delivered, self::PartialDelivered, self::Returned, self::Cancelled], true);
    }

    /** Best-effort mapping of any courier's status text. */
    public static function fromCourierText(?string $raw): self
    {
        $s = strtolower(str_replace([' ', '-'], '_', (string) $raw));

        return match (true) {
            $s === '' => self::Unknown,
            str_contains($s, 'partial') => self::PartialDelivered,
            str_contains($s, 'return') => self::Returned,
            str_contains($s, 'cancel') => self::Cancelled,
            str_contains($s, 'deliver') && (str_contains($s, 'fail') || str_contains($s, 'unsuccess')) => self::FailedAttempt,
            str_contains($s, 'assigned_for_delivery') || str_contains($s, 'out_for_delivery') => self::OutForDelivery,
            $s === 'delivered' || str_ends_with($s, '.delivered') || str_contains($s, 'delivered_approval') => self::Delivered,
            str_contains($s, 'hold') => self::OnHold,
            str_contains($s, 'transit') || str_contains($s, 'hub') || str_contains($s, 'warehouse') || str_contains($s, 'sorting') => self::InTransit,
            str_contains($s, 'picked') && ! str_contains($s, 'fail') => self::Picked,
            str_contains($s, 'pickup') || str_contains($s, 'review') || str_contains($s, 'pending') || str_contains($s, 'created') => self::Pending,
            default => self::Unknown,
        };
    }
}
