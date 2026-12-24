<?php

namespace App\Domain\Payments\Gateways;

use App\Domain\Orders\Models\Order;
use App\Domain\Payments\Models\Payment;
use App\Domain\Support\Money;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * aamarPay (docs/research/payments.md §3). Verification always uses the
 * Search Transaction API with OUR transaction id (never the posted one).
 * Only pay_status "Successful" + status_code "2" counts as paid.
 * aamarPay has no public refund API: refunds are recorded manually.
 */
class AamarPayGateway implements PaymentGateway
{
    /** @param array{store_id?: ?string, signature_key?: ?string, sandbox?: bool} $config */
    public function __construct(private readonly array $config) {}

    public function key(): string
    {
        return 'aamarpay';
    }

    public function label(): string
    {
        return 'aamarPay (cards & mobile banking)';
    }

    public function isConfigured(): bool
    {
        return filled($this->config['store_id'] ?? null) && filled($this->config['signature_key'] ?? null);
    }

    public function isRedirect(): bool
    {
        return true;
    }

    public function supportsRefund(): bool
    {
        return false;
    }

    private function host(): string
    {
        return ($this->config['sandbox'] ?? false) ? 'https://sandbox.aamarpay.com' : 'https://secure.aamarpay.com';
    }

    public function initiate(Payment $payment, Order $order, string $returnUrl): Initiation
    {
        if (! $this->isConfigured()) {
            throw new PaymentException('aamarPay is not set up.');
        }
        try {
            $response = Http::acceptJson()->asJson()->timeout(30)->post($this->host().'/jsonpost.php', [
                'store_id' => $this->config['store_id'],
                'signature_key' => $this->config['signature_key'],
                'tran_id' => $payment->attempt_id,
                'amount' => Money::toDecimal($payment->amount),
                'currency' => \App\Domain\Support\Money::currency(),
                'desc' => Str::limit('Order '.$order->order_number, 200, ''),
                'cus_name' => Str::limit($order->shipping_name, 50, ''),
                'cus_email' => $order->customer_email ?: 'no-email@example.com',
                'cus_phone' => $order->shipping_phone,
                'cus_add1' => Str::limit($order->shipping_address ?: 'Collects from the shop', 100, ''),
                'cus_city' => $order->district_name ?: '',
                'cus_country' => (string) settings('business.country', config('ecom.business.country', 'US')),
                'success_url' => $returnUrl,
                'fail_url' => $returnUrl,
                'cancel_url' => $returnUrl,
                'opt_a' => $order->order_number,
                'type' => 'json',
            ]);
        } catch (ConnectionException) {
            throw new PaymentException('aamarPay is not reachable right now.');
        }

        $url = $response->json('payment_url');
        if (! $response->successful() || ! is_string($url) || ! str_starts_with($url, 'https://')) {
            throw new PaymentException('aamarPay could not start the payment.');
        }

        return new Initiation($url);
    }

    public function confirm(Payment $payment, Request $request): Confirmation
    {
        return $this->query($payment);
    }

    public function query(Payment $payment): Confirmation
    {
        try {
            $response = Http::acceptJson()->timeout(30)->get($this->host().'/api/v1/trxcheck/request.php', [
                'request_id' => $payment->attempt_id,
                'store_id' => $this->config['store_id'],
                'signature_key' => $this->config['signature_key'],
                'type' => 'json',
            ]);
        } catch (ConnectionException) {
            return Confirmation::unknown('aamarPay not reachable');
        }
        $d = (array) $response->json();
        $raw = array_intersect_key($d, array_flip(['mer_txnid', 'pg_txnid', 'bank_trxid', 'pay_status', 'status_code', 'status_title', 'amount', 'currency', 'risk_level', 'payment_type']));

        if (($d['pay_status'] ?? null) === 'Successful' && (string) ($d['status_code'] ?? '') === '2') {
            return new Confirmation(
                Confirmation::PAID,
                amount: Money::fromGateway($d['amount'] ?? null),
                currency: isset($d['currency']) ? strtoupper((string) $d['currency']) : null,
                merchantTranId: isset($d['mer_txnid']) ? (string) $d['mer_txnid'] : null,
                trxId: isset($d['pg_txnid']) ? (string) $d['pg_txnid'] : null,
                riskFlag: (string) ($d['risk_level'] ?? '0') === '1',
                raw: $raw,
            );
        }
        if (! $response->successful() || $d === []) {
            return Confirmation::unknown('aamarPay answered HTTP '.$response->status(), $raw);
        }

        // Any other documented/undocumented state is treated as "not paid".
        return new Confirmation(Confirmation::FAILED, raw: $raw, message: (string) ($d['pay_status'] ?? 'Not paid'));
    }

    public function ipnReference(Request $request): ?array
    {
        $id = $request->input('mer_txnid');

        return is_string($id) ? ['attempt_id' => $id] : null;
    }

    public function refund(Payment $payment, int $amount, string $refundRef, string $reason): RefundResult
    {
        throw new PaymentException('aamarPay has no refund API. Refund from the aamarPay merchant panel, then record it here.');
    }
}
