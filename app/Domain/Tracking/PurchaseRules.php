<?php

namespace App\Domain\Tracking;

use App\Domain\Fraud\RiskDecision;
use App\Domain\Orders\Models\Order;
use App\Domain\OrderSync\OrderSync;

final class PurchaseRules
{
    /**
     * "placed" (default) or "confirmed" — when COD orders count as a purchase.
     * While an order management system (EcomDrive) runs the orders, always "confirmed":
     * the Purchase waits until it approves the order (D-049).
     */
    public static function trigger(): string
    {
        if (app(OrderSync::class)->enabled()) {
            return 'confirmed';
        }

        return settings('tracking.purchase_trigger', 'placed') === 'confirmed' ? 'confirmed' : 'placed';
    }

    /** Does this order count as a Purchase right now? */
    public static function qualifies(?Order $order): bool
    {
        if (! $order || $order->status->isVoid()) {
            return false;
        }

        // Prepaid or advance-payment orders: only after a verified payment.
        $needsPayment = ! $order->onAccount() && ($order->payment_method !== 'cod'
            || (RiskDecision::tryFrom((string) $order->risk_decision)?->needsPayment() ?? false));
        if ($needsPayment && $order->paid_amount <= 0) {
            return false;
        }

        // Paid in full online (verified by the gateway): a sure sale, counted at once,
        // even when Purchases otherwise wait for confirmation (or for EcomDrive's approval).
        if ($order->paid_amount > 0 && $order->paid_amount >= $order->total && ! $order->is_preorder) {
            return true;
        }

        if (self::trigger() === 'confirmed') {
            return ! $order->status->needsConfirmation();
        }

        return true;
    }
}
