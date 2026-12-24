<?php

namespace App\Domain\Payments\Gateways;

use App\Domain\Orders\Models\Order;
use App\Domain\Payments\Models\Payment;
use App\Domain\Support\Money;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * bKash Tokenized Checkout v2 (docs/research/payments.md §1).
 * - Base URL is configurable: bKash issues the live URL with live credentials.
 * - Grant/refresh are limited to 2 calls per hour (more locks the app for an
 *   hour), so the id_token is cached and refreshed under a lock.
 * - A paymentId can be executed ONCE. execute() is never retried; on timeout
 *   or error we ask query/payment instead.
 */
class BkashGateway implements ConfirmsWebhookAddress, PaymentGateway
{
    public const SANDBOX = 'https://tokenized.sandbox.bka.sh/v2/tokenized-checkout';

    /**
     * bKash's PUBLIC sandbox test account (from bKash's own sample code; it only moves
     * test money). Offered by the "Fill sandbox test keys" button in Settings → Payments.
     * Test wallets: 01770618575 or 01929918378, code 123456, PIN 12121.
     */
    public const SANDBOX_TEST_KEYS = [
        'username' => 'sandboxTokenizedUser02',
        'password' => 'sandboxTokenizedUser02@12345',
        'app_key' => '4f6o0cjiki2rfm34kfdadl1eqq',
        'app_secret' => '2is7hdktrekvrbljjh44ll3d9l1dtjo4pasmjvs5vl5qr3fug4b',
    ];

    public function isSandbox(): bool
    {
        return str_contains((string) ($this->config['base_url'] ?? ''), '.sandbox.');
    }

    /**
     * Log in to bKash once (the token is kept, so this does not use up the 2-per-hour limit).
     *
     * @throws PaymentException
     */
    public function testConnection(): void
    {
        $this->token();
    }

    /** @param array{base_url?: ?string, username?: ?string, password?: ?string, app_key?: ?string, app_secret?: ?string} $config */
    public function __construct(private readonly array $config) {}

    public function key(): string
    {
        return 'bkash';
    }

    public function label(): string
    {
        return 'bKash';
    }

    public function isConfigured(): bool
    {
        foreach (['base_url', 'username', 'password', 'app_key', 'app_secret'] as $k) {
            if (blank($this->config[$k] ?? null)) {
                return false;
            }
        }

        return str_starts_with((string) $this->config['base_url'], 'https://');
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

    private function base(): string
    {
        return rtrim((string) $this->config['base_url'], '/');
    }

    private function token(): string
    {
        if (! $this->isConfigured()) {
            throw new PaymentException('bKash is not set up.');
        }
        $key = 'bkash-token:'.sha1($this->base().$this->config['app_key']);

        $login = function () use ($key) {
            $cached = $this->cachedTokens($key);
            if (is_array($cached) && $cached['expires_at'] > time() + 300) {
                return $cached['id_token'];
            }

            $headers = ['username' => (string) $this->config['username'], 'password' => (string) $this->config['password']];
            $body = ['app_key' => $this->config['app_key'], 'app_secret' => $this->config['app_secret']];
            $path = is_array($cached) && ! empty($cached['refresh_token']) ? '/auth/refresh-token' : '/auth/grant-token';
            if ($path === '/auth/refresh-token') {
                $body['refresh_token'] = $cached['refresh_token'];
            }

            try {
                $response = Http::acceptJson()->asJson()->timeout(30)->withHeaders($headers)->post($this->base().$path, $body);
            } catch (ConnectionException) {
                throw new PaymentException('bKash is not reachable right now.');
            }
            $idToken = $response->json('id_token');
            if (! $response->successful() || ! is_string($idToken)) {
                Cache::forget($key);
                throw new PaymentException('bKash login failed. Check the bKash credentials in Settings → Payments.');
            }

            // Refresh token lasts 30 days; keep it slightly shorter.
            // Encrypted, because the cache can live in the database and its backups.
            Cache::put($key, Crypt::encryptString((string) json_encode([
                'id_token' => $idToken,
                'refresh_token' => $response->json('refresh_token'),
                'expires_at' => time() + (int) $response->json('expires_in', 3600),
            ])), now()->addDays(29));

            return $idToken;
        };

        try {
            return Cache::lock($key.':lock', 30)->block(20, $login);
        } catch (LockTimeoutException) {
            throw new PaymentException('bKash is busy right now. Try again in a moment.');
        }
    }

    /** @return array{id_token: string, refresh_token: string|null, expires_at: int}|null */
    private function cachedTokens(string $key): ?array
    {
        $stored = Cache::get($key);
        if (! is_string($stored)) {
            return null; // nothing saved, or an old unencrypted entry: log in again
        }
        try {
            $tokens = json_decode(Crypt::decryptString($stored), true);
        } catch (DecryptException) {
            return null;
        }

        return is_array($tokens) && isset($tokens['id_token'], $tokens['expires_at']) ? $tokens : null;
    }

    private function http(): PendingRequest
    {
        return Http::acceptJson()->asJson()->timeout(30)->connectTimeout(10)
            ->withHeaders(['Authorization' => $this->token(), 'X-App-Key' => (string) $this->config['app_key']]);
    }

    public function initiate(Payment $payment, Order $order, string $returnUrl): Initiation
    {
        try {
            $response = $this->http()->post($this->base().'/payment/create', [
                'payerReference' => $order->shipping_phone,
                'callbackURL' => $returnUrl,
                'amount' => Money::toDecimal($payment->amount),
                'currency' => $payment->currency,
                'intent' => 'sale',
                'merchantInvoiceNumber' => $payment->attempt_id,
            ]);
        } catch (ConnectionException) {
            throw new PaymentException('bKash is not reachable right now. Please try again.');
        }

        $data = $this->lower((array) $response->json());
        if (! $response->successful() || empty($data['paymentid']) || empty($data['bkashurl'])) {
            throw new PaymentException('bKash could not start the payment: '.($data['statusmessage'] ?? $data['errormessage'] ?? 'unknown error'));
        }

        return new Initiation((string) $data['bkashurl'], (string) $data['paymentid'], ['paymentId' => $data['paymentid'], 'transactionStatus' => $data['transactionstatus'] ?? null]);
    }

    public function confirm(Payment $payment, Request $request): Confirmation
    {
        // The callback's status is only a hint. "success" means we may now call
        // execute; anything else is double-checked with query.
        if ($request->query('status') !== 'success' || ! $payment->gateway_payment_id) {
            return $this->query($payment);
        }

        try {
            $response = $this->http()->post($this->base().'/payment/execute', ['paymentId' => $payment->gateway_payment_id]);
        } catch (ConnectionException) {
            return $this->query($payment); // never execute twice
        }
        $data = $this->lower((array) $response->json());

        if (! $response->successful() || ! isset($data['transactionstatus'])) {
            return $this->query($payment);
        }

        return $this->fromData($data);
    }

    public function query(Payment $payment): Confirmation
    {
        if (! $payment->gateway_payment_id) {
            return new Confirmation(Confirmation::FAILED, message: 'No bKash payment was created.');
        }
        try {
            $response = $this->http()->post($this->base().'/query/payment', ['paymentId' => $payment->gateway_payment_id]);
        } catch (ConnectionException|PaymentException $e) {
            return Confirmation::unknown('bKash not reachable: '.$e->getMessage());
        }
        if (! $response->successful()) {
            return Confirmation::unknown('bKash query failed (HTTP '.$response->status().')');
        }

        return $this->fromData($this->lower((array) $response->json()));
    }

    /** @param array<string, mixed> $data lower-cased keys */
    private function fromData(array $data): Confirmation
    {
        $status = (string) ($data['transactionstatus'] ?? '');
        $raw = array_intersect_key($data, array_flip(['paymentid', 'trxid', 'transactionstatus', 'amount', 'currency', 'merchantinvoicenumber', 'statuscode', 'statusmessage', 'paymentexecutetime']));

        return match ($status) {
            'Completed' => new Confirmation(
                Confirmation::PAID,
                amount: Money::fromGateway($data['amount'] ?? null),
                currency: isset($data['currency']) ? (string) $data['currency'] : null,
                merchantTranId: isset($data['merchantinvoicenumber']) ? (string) $data['merchantinvoicenumber'] : null,
                trxId: isset($data['trxid']) ? (string) $data['trxid'] : null,
                payerAccount: isset($data['payeraccount']) ? (string) $data['payeraccount'] : null,
                raw: $raw,
            ),
            // "Initiated" after the customer left means cancelled or failed verification.
            'Initiated' => new Confirmation(Confirmation::FAILED, raw: $raw, message: 'Payment was not completed.'),
            default => Confirmation::unknown('Unexpected bKash status "'.$status.'"', $raw),
        };
    }

    public function ipnReference(Request $request): ?array
    {
        // bKash IPN arrives via AWS SNS (set up by bKash). The Message JSON carries merchantInvoiceNumber.
        $message = $request->input('Message');
        $message = is_string($message) ? json_decode($message, true) : $message;
        $invoice = is_array($message) ? ($message['merchantInvoiceNumber'] ?? null) : null;

        return is_string($invoice) ? ['attempt_id' => $invoice] : null;
    }

    /**
     * Amazon SNS sends this once, when bKash adds the shop's address: opening the link switches the
     * notices on. Only a link on Amazon's own SNS address is opened, and a notice never proves a
     * payment by itself (every payment is checked with bKash).
     */
    public function confirmWebhookAddress(Request $request): bool
    {
        if ($request->input('Type') !== 'SubscriptionConfirmation') {
            return false;
        }
        $url = $request->input('SubscribeURL');
        if ($this->isConfigured() && is_string($url) && preg_match('#^https://sns\.[a-z0-9-]+\.amazonaws\.com/\?[^\s\#]+$#D', $url)) {
            try {
                $response = Http::timeout(10)->withoutRedirecting()->get($url);
                Log::info('bKash notice address confirmed', ['ok' => $response->successful()]);
            } catch (ConnectionException) {
                Log::warning('bKash notice address could not be confirmed: Amazon SNS did not answer');
            }
        }

        return true;
    }

    public function refund(Payment $payment, int $amount, string $refundRef, string $reason): RefundResult
    {
        try {
            $response = $this->http()->post($this->base().'/refund/payment/transaction', [
                'paymentId' => $payment->gateway_payment_id,
                'trxId' => $payment->gateway_trx_id,
                'refundAmount' => Money::toDecimal($amount),
                'sku' => $refundRef,
                'reason' => mb_substr($reason, 0, 250),
            ]);
        } catch (ConnectionException) {
            return new RefundResult('processing', message: 'bKash did not answer — check the refund status before retrying.');
        }
        $data = $this->lower((array) $response->json());
        if ($data === [] || $response->serverError()) {
            return new RefundResult('processing', message: 'bKash gave no clear answer (HTTP '.$response->status().').');
        }

        return isset($data['refundtrxid'])
            ? new RefundResult('refunded', (string) $data['refundtrxid'], array_intersect_key($data, array_flip(['refundtrxid', 'transactionstatus', 'amount'])))
            : new RefundResult('failed', message: (string) ($data['statusmessage'] ?? $data['errormessage'] ?? 'Refund failed'));
    }

    /** bKash uses inconsistent key casing (paymentId / paymentID); normalise to lower case. */
    private function lower(array $data): array
    {
        return array_change_key_case($data, CASE_LOWER);
    }
}
