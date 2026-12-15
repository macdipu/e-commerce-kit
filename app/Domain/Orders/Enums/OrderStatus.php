<?php

namespace App\Domain\Orders\Enums;

/**
 * Order lifecycle, in workflow order (the admin tabs follow this order).
 *
 * transitions() lists the usual next steps (shown as buttons, used by bulk
 * updates and courier sync). Staff with the status permission may still
 * correct a status to any other one from the order page: statuses are a
 * record of what happened, not accounting.
 *
 * "Incomplete" is not an order status: unfinished checkouts are not orders
 * yet. They show on the orders page's "Incomplete" tab (call, then confirm the order or mark them).
 */
enum OrderStatus: string
{
    // 1. New orders waiting for the confirmation call
    case Pending = 'pending';                   // new, waiting for the confirmation call
    case PaymentPending = 'payment_pending';    // waiting for an online / advance payment
    case PreOrder = 'pre_order';                // pre-order, waiting for stock or launch
    case NoAnswer = 'no_answer';                // call not received / phone off
    case OnHold = 'on_hold';                    // needs review or the customer asked to wait
    case Scheduled = 'scheduled';               // customer asked to call / send on a date (follow_up_at)

    // 2. Confirmed and being prepared
    case Confirmed = 'confirmed';
    case Processing = 'processing';             // legacy: no longer offered (Confirmed goes straight to Ready to ship); kept so old orders and EcomDrive syncs still load
    case ReadyToShip = 'ready_to_ship';         // packed / booked with the courier

    // 3. With the courier
    case Shipped = 'shipped';                   // handed to the courier
    case FailedDelivery = 'failed_delivery';    // delivery attempt failed
    case Delivered = 'delivered';
    case PartialDelivered = 'partial_delivered'; // customer kept only some items
    case Returning = 'returning';               // return on the way back to the shop
    case Returned = 'returned';                 // parcel back in the shop

    // 4. Closed without delivery
    case Cancelled = 'cancelled';
    case Duplicate = 'duplicate';               // same customer ordered twice
    case Fraud = 'fraud';                       // fake / fraud order

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::PaymentPending => 'Payment pending',
            self::PreOrder => 'Pre-order',
            self::NoAnswer => 'Call not received',
            self::OnHold => 'On hold',
            self::Scheduled => 'Scheduled',
            self::Confirmed => 'Confirmed',
            self::Processing => 'Processing',
            self::ReadyToShip => 'Ready to ship',
            self::Shipped => 'Shipped',
            self::FailedDelivery => 'Failed delivery',
            self::Delivered => 'Delivered',
            self::PartialDelivered => 'Partly delivered',
            self::Returning => 'Return on the way',
            self::Returned => 'Returned',
            self::Cancelled => 'Cancelled',
            self::Duplicate => 'Duplicate',
            self::Fraud => 'Fraud / fake',
        };
    }

    /** One line for staff: what this status means. */
    public function hint(): string
    {
        return match ($this) {
            self::Pending => 'New order, waiting for the confirmation call.',
            self::PaymentPending => 'Waiting for the online or advance payment.',
            self::PreOrder => 'Pre-order: waiting for stock or the launch date.',
            self::NoAnswer => 'Customer did not pick up. Call again.',
            self::OnHold => 'Needs review, or the customer asked us to wait.',
            self::Scheduled => 'Customer asked us to call or send on a date. It comes back to Pending on that date.',
            self::Confirmed => 'Customer confirmed on the phone.',
            self::Processing => 'Being packed.',
            self::ReadyToShip => 'Packed and booked with the courier, waiting for pickup.',
            self::Shipped => 'With the courier.',
            self::FailedDelivery => 'The courier could not deliver.',
            self::Delivered => 'Delivered to the customer.',
            self::PartialDelivered => 'Customer kept only some items. Note which ones came back.',
            self::Returning => 'The parcel is coming back to the shop.',
            self::Returned => 'The parcel is back in the shop. Stock is put back.',
            self::Cancelled => 'Cancelled. Stock is put back.',
            self::Duplicate => 'Same order placed twice. Stock is put back.',
            self::Fraud => 'Fake or fraud order. Stock is put back.',
        };
    }

    /** Customer-facing label (translated). Internal statuses show a neutral text. */
    public function customerLabel(): string
    {
        return match ($this) {
            self::Pending, self::OnHold, self::NoAnswer, self::Scheduled => __('Order received'),
            self::PaymentPending => __('Waiting for payment'),
            self::PreOrder => __('Pre-order'),
            self::Confirmed => __('Confirmed'),
            self::Processing, self::ReadyToShip => __('Packing your order'),
            self::Shipped => __('On the way'),
            self::Delivered, self::PartialDelivered => __('Delivered'),
            self::Cancelled, self::Duplicate, self::Fraud => __('Cancelled'),
            self::FailedDelivery => __('Delivery failed'),
            self::Returning, self::Returned => __('Returned'),
        };
    }

    /**
     * The usual next steps, best first.
     *
     * @return list<self>
     */
    public function transitions(): array
    {
        return match ($this) {
            self::Pending => [self::Confirmed, self::NoAnswer, self::OnHold, self::Scheduled, self::PaymentPending, self::Cancelled, self::Duplicate, self::Fraud],
            self::PaymentPending => [self::Pending, self::PreOrder, self::Confirmed, self::OnHold, self::Cancelled, self::Fraud],
            self::PreOrder => [self::Confirmed, self::OnHold, self::Scheduled, self::Cancelled],
            self::NoAnswer => [self::Confirmed, self::Scheduled, self::OnHold, self::Pending, self::Cancelled, self::Fraud],
            self::OnHold => [self::Confirmed, self::Pending, self::Scheduled, self::PaymentPending, self::Cancelled, self::Duplicate, self::Fraud],
            self::Scheduled => [self::Confirmed, self::Pending, self::NoAnswer, self::Cancelled],
            self::Confirmed => [self::ReadyToShip, self::OnHold, self::Scheduled, self::Cancelled],
            self::Processing => [self::ReadyToShip, self::Confirmed, self::Cancelled],
            self::ReadyToShip => [self::Shipped, self::Confirmed, self::Cancelled],
            self::Shipped => [self::Delivered, self::PartialDelivered, self::FailedDelivery, self::Returning, self::Returned, self::Cancelled],
            self::FailedDelivery => [self::Shipped, self::Returning, self::Returned],
            self::Delivered => [self::Returning, self::Returned],
            self::PartialDelivered => [self::Delivered, self::Returning, self::Returned],
            self::Returning => [self::Returned, self::Shipped],
            self::Returned => [],
            self::Cancelled, self::Duplicate, self::Fraud => [self::Pending],
        };
    }

    public function canTransitionTo(self $to): bool
    {
        return in_array($to, $this->transitions(), true);
    }

    /** Statuses where the goods are back in (or never left) the warehouse. */
    public function releasesStock(): bool
    {
        return in_array($this, [self::Cancelled, self::Returned, self::Duplicate, self::Fraud], true);
    }

    /** Closed without a delivery: no Purchase event, not counted as a sale. */
    public function isVoid(): bool
    {
        return in_array($this, [self::Cancelled, self::Returned, self::Duplicate, self::Fraud], true);
    }

    /** Still waiting for the shop to call or confirm. */
    public function needsConfirmation(): bool
    {
        return in_array($this, [self::Pending, self::PaymentPending, self::PreOrder, self::NoAnswer, self::OnHold, self::Scheduled], true);
    }

    public function isFinal(): bool
    {
        return in_array($this, [self::Delivered, self::PartialDelivered, self::Cancelled, self::Returned, self::Duplicate, self::Fraud], true);
    }

    /** @return list<string> */
    public static function voidValues(): array
    {
        return array_map(fn (self $s) => $s->value, array_values(array_filter(self::cases(), fn (self $s) => $s->isVoid())));
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Pending, self::PaymentPending => 'bg-amber-50 text-amber-700',
            self::NoAnswer, self::OnHold => 'bg-orange-50 text-orange-700',
            self::Scheduled, self::PreOrder => 'bg-violet-50 text-violet-700',
            self::Confirmed, self::Processing, self::ReadyToShip => 'bg-sky-50 text-sky-700',
            self::Shipped => 'bg-indigo-50 text-indigo-700',
            self::Delivered, self::PartialDelivered => 'bg-brand-50 text-brand-700',
            self::FailedDelivery, self::Returning => 'bg-rose-50 text-rose-700',
            self::Cancelled, self::Returned, self::Duplicate, self::Fraud => 'bg-red-50 text-red-700',
        };
    }

    /** Status chip class for the admin look (resources/css/admin.css: .chip .c-*). */
    public function chipClass(): string
    {
        return 'chip '.match ($this) {
            self::Pending, self::NoAnswer => 'c-pending',
            self::PaymentPending, self::OnHold, self::Scheduled, self::PreOrder => 'c-hold',
            self::Confirmed => 'c-confirmed',
            self::Processing => 'c-processing',
            self::ReadyToShip => 'c-ready',
            self::Shipped => 'c-shipped',
            self::Delivered, self::PartialDelivered => 'c-delivered',
            self::FailedDelivery, self::Fraud => 'c-failed',
            self::Returning, self::Returned => 'c-returned',
            self::Cancelled, self::Duplicate => 'c-cancelled',
        };
    }
}
