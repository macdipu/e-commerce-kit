<?php

namespace App\Domain\Payments\Gateways;

use App\Domain\Orders\Models\Order;
use App\Domain\Payments\Models\Payment;
use Illuminate\Http\Request;

/**
 * An online payment provider. Rules for every implementation:
 *  - never trust browser/IPN data: confirm() must ask the gateway server-to-server,
 *  - return amounts in poisha exactly as the gateway reports them,
 *  - never throw for "not paid" — return a Confirmation with status failed/cancelled/unknown,
 *  - never include secrets in Confirmation::raw.
 */
interface PaymentGateway
{
    public function key(): string;

    public function label(): string;

    public function isConfigured(): bool;

    /** Currency codes this driver can take; empty = any. It is not offered in a shop with another currency. @return list<string> */
    public function currencies(): array;

    /** Redirect gateways send the customer to a hosted page; manual ones show instructions. */
    public function isRedirect(): bool;

    public function supportsRefund(): bool;

    /** Create the payment at the gateway. @throws PaymentException */
    public function initiate(Payment $payment, Order $order, string $returnUrl): Initiation;

    /**
     * Confirm a browser return or IPN for this attempt, server-to-server.
     * $request is untrusted and used only for lookup values (e.g. SSLCommerz val_id).
     */
    public function confirm(Payment $payment, Request $request): Confirmation;

    /** Ask the gateway for the current state (reconciliation). */
    public function query(Payment $payment): Confirmation;

    /**
     * Find our attempt id (or the gateway's payment id) in an IPN request.
     *
     * @return array{attempt_id?: string, gateway_payment_id?: string}|null
     */
    public function ipnReference(Request $request): ?array;

    /**
     * "processing" = the gateway may have sent the money, but did not say so.
     *
     * @throws PaymentException only when nothing was sent, so the refund can safely be tried again
     */
    public function refund(Payment $payment, int $amount, string $refundRef, string $reason): RefundResult;
}
