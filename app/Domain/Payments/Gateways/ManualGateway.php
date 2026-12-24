<?php

namespace App\Domain\Payments\Gateways;

use App\Domain\Orders\Models\Order;
use App\Domain\Payments\Models\Payment;
use Illuminate\Http\Request;

/**
 * Manual mobile banking: the customer sends money to the shop's bKash /
 * Nagad / Rocket number and submits the transaction ID. Staff check their
 * wallet statement and approve it in the admin panel. Nothing is automatic,
 * so a submitted TrxID alone never marks an order paid.
 */
class ManualGateway implements PaymentGateway
{
    public function key(): string
    {
        return 'manual';
    }

    public function label(): string
    {
        return (string) settings('payments.manual_label', 'bKash / Nagad Send Money');
    }

    public function isConfigured(): bool
    {
        return filled(settings('payments.manual_accounts'));
    }

    public function currencies(): array
    {
        return [];
    }

    public function isRedirect(): bool
    {
        return false;
    }

    public function supportsRefund(): bool
    {
        return false;
    }

    public function initiate(Payment $payment, Order $order, string $returnUrl): Initiation
    {
        return new Initiation(null);
    }

    public function confirm(Payment $payment, Request $request): Confirmation
    {
        return new Confirmation(Confirmation::PENDING, message: 'Waiting for staff to check the transaction.');
    }

    public function query(Payment $payment): Confirmation
    {
        return new Confirmation(Confirmation::PENDING);
    }

    public function ipnReference(Request $request): ?array
    {
        return null;
    }

    public function refund(Payment $payment, int $amount, string $refundRef, string $reason): RefundResult
    {
        throw new PaymentException('Manual payments are refunded by sending the money back yourself; then record the refund here.');
    }
}
