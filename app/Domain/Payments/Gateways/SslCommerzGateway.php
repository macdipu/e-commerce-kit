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
 * SSLCommerz v4 hosted checkout (docs/research/payments.md §2).
 * The browser POST and the IPN are untrusted: every confirmation calls the
 * Validation API (or the transaction query API) and uses ITS answer. Unlike
 * the official sample we never use the posted amount and never accept a
 * "close enough" amount (the processor compares exact poisha).
 */
class SslCommerzGateway implements PaymentGateway
{
    /** @param array{store_id?: ?string, store_password?: ?string, sandbox?: bool} $config */
    public function __construct(private readonly array $config) {}

    public function key(): string
    {
        return 'sslcommerz';
    }

    public function label(): string
    {
        return 'Card / Mobile banking (SSLCommerz)';
    }

    public function isConfigured(): bool
    {
        return filled($this->config['store_id'] ?? null) && filled($this->config['store_password'] ?? null);
    }

    public function currencies(): array
    {
        return ['BDT'];
    }

    public function isRedirect(): bool
    {
        return true;
    }

    public function supportsRefund(): bool
    {
        return true;
    }

    private function host(): string
    {
        return ($this->config['sandbox'] ?? false) ? 'https://sandbox.sslcommerz.com' : 'https://securepay.sslcommerz.com';
    }

    private function auth(): array
    {
        return ['store_id' => (string) $this->config['store_id'], 'store_passwd' => (string) $this->config['store_password']];
    }

    public function initiate(Payment $payment, Order $order, string $returnUrl): Initiation
    {
        if (! $this->isConfigured()) {
            throw new PaymentException('SSLCommerz is not set up.');
        }
        if ($payment->amount < 1000) {
            throw new PaymentException('SSLCommerz needs at least '.Money::format(1000).'.');
        }

        try {
            $response = Http::asForm()->acceptJson()->timeout(30)->post($this->host().'/gwprocess/v4/api.php', $this->auth() + [
                'total_amount' => Money::toDecimal($payment->amount),
                'currency' => $payment->currency,
                'tran_id' => $payment->attempt_id,
                'success_url' => $returnUrl,
                'fail_url' => $returnUrl,
                'cancel_url' => $returnUrl,
                'ipn_url' => route('webhooks.payment.ipn', 'sslcommerz'),
                'cus_name' => Str::limit($order->shipping_name, 50, ''),
                'cus_email' => $order->customer_email ?: 'no-email@example.com',
                'cus_add1' => Str::limit($order->shipping_address ?: 'Collects from the shop', 50, ''),
                'cus_city' => $order->district_name ?: 'Dhaka',
                'cus_postcode' => '1000',
                'cus_country' => 'Bangladesh',
                'cus_phone' => $order->shipping_phone,
                'shipping_method' => 'NO',
                'product_name' => Str::limit('Order '.$order->order_number, 250, ''),
                'product_category' => 'general',
                'product_profile' => 'physical-goods',
                'value_a' => $order->order_number,
            ]);
        } catch (ConnectionException) {
            throw new PaymentException('SSLCommerz is not reachable right now.');
        }

        if (! $response->successful() || $response->json('status') !== 'SUCCESS' || ! $response->json('GatewayPageURL')) {
            throw new PaymentException('SSLCommerz could not start the payment: '.($response->json('failedreason') ?? 'unknown error'));
        }

        return new Initiation((string) $response->json('GatewayPageURL'), (string) $response->json('sessionkey'), ['sessionkey' => $response->json('sessionkey')]);
    }

    public function confirm(Payment $payment, Request $request): Confirmation
    {
        $valId = $request->input('val_id');
        if (! is_string($valId) || $valId === '') {
            return $this->query($payment); // fail/cancel returns carry no val_id
        }

        try {
            $response = Http::acceptJson()->timeout(30)->get($this->host().'/validator/api/validationserverAPI.php', $this->auth() + [
                'val_id' => $valId, 'format' => 'json', 'v' => 1,
            ]);
        } catch (ConnectionException) {
            return Confirmation::unknown('SSLCommerz validation not reachable');
        }

        $data = (array) $response->json();
        if (! $response->successful() || $data === []) {
            return Confirmation::unknown('SSLCommerz validation answered HTTP '.$response->status());
        }
        // The val_id came from the browser: when it does not validate, ask about OUR transaction
        // instead of closing the payment on a value anybody could have typed.
        if (! in_array($data['status'] ?? null, ['VALID', 'VALIDATED'], true)) {
            return $this->query($payment);
        }

        return $this->fromValidation($data);
    }

    public function query(Payment $payment): Confirmation
    {
        if (! $payment->gateway_payment_id) {
            return new Confirmation(Confirmation::FAILED, message: 'No SSLCommerz session.');
        }
        try {
            $response = Http::acceptJson()->timeout(30)->get($this->host().'/validator/api/merchantTransIDvalidationAPI.php', $this->auth() + [
                'sessionkey' => $payment->gateway_payment_id, 'format' => 'json',
            ]);
        } catch (ConnectionException) {
            return Confirmation::unknown('SSLCommerz query not reachable');
        }
        $data = (array) $response->json();

        return match ($data['status'] ?? null) {
            'VALID', 'VALIDATED' => $this->fromValidation($data),
            'PENDING' => new Confirmation(Confirmation::PENDING),
            'FAILED' => new Confirmation(Confirmation::FAILED, raw: $this->safe($data)),
            default => Confirmation::unknown('SSLCommerz query status '.($data['status'] ?? 'missing'), $this->safe($data)),
        };
    }

    /** @param array<string, mixed> $d */
    private function fromValidation(array $d): Confirmation
    {
        if (! in_array($d['status'] ?? null, ['VALID', 'VALIDATED'], true)) {
            return new Confirmation(Confirmation::FAILED, raw: $this->safe($d), message: 'SSLCommerz says '.($d['status'] ?? 'invalid'));
        }

        // The val_id comes from the browser, so the tran_id in the answer is what ties
        // this validation to OUR attempt. Without it the payment cannot be trusted.
        if (! isset($d['tran_id']) || (string) $d['tran_id'] === '') {
            return Confirmation::unknown('SSLCommerz validation without a transaction reference', $this->safe($d));
        }

        return new Confirmation(
            Confirmation::PAID,
            amount: Money::fromGateway($d['amount'] ?? null),
            currency: isset($d['currency']) ? (string) $d['currency'] : (isset($d['currency_type']) ? (string) $d['currency_type'] : null),
            merchantTranId: (string) $d['tran_id'],
            trxId: isset($d['bank_tran_id']) ? (string) $d['bank_tran_id'] : null,
            riskFlag: (string) ($d['risk_level'] ?? '0') === '1',
            payerAccount: isset($d['card_no']) ? (string) $d['card_no'] : null,
            raw: $this->safe($d),
        );
    }

    /** @param array<string, mixed> $d */
    private function safe(array $d): array
    {
        return array_intersect_key($d, array_flip(['status', 'tran_id', 'val_id', 'amount', 'currency', 'bank_tran_id', 'card_type', 'risk_level', 'risk_title', 'tran_date']));
    }

    public function ipnReference(Request $request): ?array
    {
        $tranId = $request->input('tran_id');

        return is_string($tranId) ? ['attempt_id' => $tranId] : null;
    }

    public function refund(Payment $payment, int $amount, string $refundRef, string $reason): RefundResult
    {
        try {
            $response = Http::acceptJson()->timeout(30)->get($this->host().'/validator/api/merchantTransIDvalidationAPI.php', $this->auth() + [
                'bank_tran_id' => $payment->gateway_trx_id,
                'refund_trans_id' => $refundRef,
                'refund_amount' => Money::toDecimal($amount),
                'refund_remarks' => mb_substr($reason, 0, 250),
                'format' => 'json',
            ]);
        } catch (ConnectionException) {
            return new RefundResult('processing', message: 'SSLCommerz did not answer.');
        }
        if ($response->serverError()) {
            return new RefundResult('processing', message: 'SSLCommerz gave no clear answer (HTTP '.$response->status().').');
        }
        $status = (string) $response->json('status');

        return match ($status) {
            'success' => new RefundResult('refunded', (string) $response->json('refund_ref_id')),
            'processing' => new RefundResult('processing', (string) $response->json('refund_ref_id')),
            default => new RefundResult('failed', message: (string) ($response->json('errorReason') ?? 'Refund failed (your server IP must be whitelisted with SSLCommerz)')),
        };
    }
}
