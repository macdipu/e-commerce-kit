<?php

namespace App\Domain\OrderSync\Drivers;

use App\Domain\Orders\Enums\OrderStatus;

/**
 * EcomDrive status codes → E-Commerce Kit statuses (D-049).
 * Codes come from EcomDrive's "Order status webhooks" guide (all statuses table).
 * null means "leave the E-Commerce Kit status as it is" (the code is still shown on the order).
 */
final class EcomDriveStatusMap
{
    /** Confirmation queue (Web Order) codes. */
    private const WEB = [
        'PROCESSING' => OrderStatus::Pending,
        'GOOD_BUT_NO_RESPONSE' => OrderStatus::NoAnswer,
        'NO_RESPONSE' => OrderStatus::NoAnswer,
        'ADVANCE_PAYMENT' => OrderStatus::PaymentPending,
        'ON_HOLD' => OrderStatus::OnHold,
        'COMPLETE' => OrderStatus::Confirmed,   // approved: became a real order
        'CANCEL' => OrderStatus::Cancelled,
        'INCOMPLETE' => null,
    ];

    /** Fulfilment (Approved Order) codes. A business's own in-progress stages arrive as "Pending". */
    private const APPROVED = [
        'Pending' => OrderStatus::Confirmed,
        'RTS' => OrderStatus::ReadyToShip,
        'Shipped' => OrderStatus::Shipped,
        'Delivered' => OrderStatus::Delivered,
        'Partial' => OrderStatus::PartialDelivered,
        'Pending_Return' => OrderStatus::Returning,
        'Returned' => OrderStatus::Returned,
        'Cancelled' => OrderStatus::Cancelled,
        'Lost' => OrderStatus::FailedDelivery,
        'Preorder' => OrderStatus::PreOrder,
        'Pending_Cancel' => null,               // cancellation only requested
        'Exchange' => null,                     // E-Commerce Kit has no exchange status yet
    ];

    public static function web(string $code): ?OrderStatus
    {
        if (str_starts_with($code, 'CUSTOM_ACTIVE_')) {
            return OrderStatus::Pending;        // the business's own "in progress" steps
        }

        return self::WEB[$code] ?? null;
    }

    public static function approved(string $code): ?OrderStatus
    {
        return self::APPROVED[$code] ?? null;
    }

    /** @param  string  $track  WEB_ORDER_STATUS | ORDER_CONVERTED | APPROVED_ORDER_STATUS | COURIER_STATUS */
    public static function forTrack(string $track, string $code): ?OrderStatus
    {
        return match ($track) {
            'APPROVED_ORDER_STATUS' => self::approved($code),
            'WEB_ORDER_STATUS', 'ORDER_CONVERTED' => self::web($code),
            default => null,                    // courier steps only update tracking details
        };
    }
}
