<?php

namespace App\Domain\OrderSync\Drivers;

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Checkout\Models\CheckoutSession;
use App\Domain\Checkout\OrderQuestions;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\OrderSync\Contracts\OrderManagementSystem;
use App\Domain\OrderSync\Data\ChangePage;
use App\Domain\OrderSync\Data\PushResult;
use App\Domain\OrderSync\Data\RemoteUpdate;
use App\Domain\OrderSync\OrderSyncException;
use App\Domain\Payments\Models\Payment;
use App\Domain\Settings\SettingsRepository;
use App\Domain\Shipping\Models\District;
use App\Domain\Shipping\Models\Thana;
use App\Domain\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * EcomDrive (https://www.ecomdrivebd.com) External API, built from its own
 * documentation (Settings → Integrations → External API, and "Order status webhooks").
 *
 *  - New orders go to the Web Orders queue: POST /api/external/web-orders. Our numeric
 *    order id is sent as orderId, so a repeat returns the same EcomDrive order.
 *  - Incomplete checkouts: POST /api/external/incomplete-orders (EcomDrive merges by phone / session).
 *  - Status comes back by a signed webhook: HMAC-SHA256 of "timestamp.rawBody".
 *  - Catch-up: GET /api/external/v1/orders/changes (7 days back).
 *
 * Amounts: E-Commerce Kit stores poisha, EcomDrive takes and returns taka. Converted only here.
 * The API key is sent only as a header and never written to logs or errors.
 */
class EcomDrive implements OrderManagementSystem
{
    public const DEFAULT_BASE_URL = 'https://master.ecomdrivebd.com';

    /** Webhooks older than this are refused, so a captured message cannot be replayed. */
    public const WEBHOOK_MAX_AGE_MS = 300_000;

    public function __construct(private SettingsRepository $settings) {}

    public function key(): string
    {
        return 'ecomdrive';
    }

    public function label(): string
    {
        return 'EcomDrive';
    }

    public function isConfigured(): bool
    {
        return self::validApiKey($this->apiKey()) && $this->businessId() !== '';
    }

    public function testConnection(): string
    {
        if (! $this->isConfigured()) {
            throw new OrderSyncException('Enter the EcomDrive business ID and API key first.');
        }
        $response = $this->send(fn () => $this->http()->get($this->url('/api/external/delivery-methods')));
        if (! $response->successful()) {
            throw new OrderSyncException($this->errorText($response));
        }
        $methods = collect((array) $response->json('data.deliveryMethods'))->pluck('name')->filter()->take(6)->implode(', ');

        return 'Connected to EcomDrive.'.($methods !== '' ? ' Delivery methods there: '.$methods.'.' : '');
    }

    public function pushOrder(Order $order): PushResult
    {
        $order->loadMissing('items.product:id,sku', 'items.variant:id,sku');
        $payload = $this->orderPayload($order);

        return $this->push('/api/external/web-orders', $payload, 'hs-order-'.$order->id, function (Response $r) {
            return PushResult::sent(
                $this->str($r->json('data.order.id')),
                $this->str($r->json('data.order.invoiceNumber')),
                $this->str($r->json('data.order.status')),
            );
        });
    }

    public function pushIncompleteCheckout(CheckoutSession $session): PushResult
    {
        $payload = $this->checkoutPayload($session);
        if ($payload['products'] === []) {
            return PushResult::rejected('The checkout has no products.');
        }

        return $this->push('/api/external/incomplete-orders', $payload, null, fn (Response $r) => PushResult::sent(
            $this->str($r->json('data.webOrderId')), null, $this->str($r->json('data.action')),
        ));
    }

    /** @return array<string, mixed> the Create Web Order body */
    public function orderPayload(Order $order): array
    {
        $address = collect([$order->shipping_address, $order->thana_name, $order->district_name])
            ->map(fn ($p) => trim((string) $p))->filter()->unique()->implode(', ');

        $payload = [
            'orderId' => $order->id,
            'customer' => array_filter([
                'name' => Str::limit($order->shipping_name, 100, ''),
                'phone' => $order->shipping_phone,
                'address' => Str::limit($address, 500, ''),
                'district' => $order->district_name,
                'area' => $order->thana_name,
                'email' => $order->customer_email,
            ], fn ($v) => $v !== null && $v !== ''),
            'products' => $order->items->map(fn (OrderItem $item) => array_filter([
                'sku' => $item->sku ?: $item->variant?->sku ?: $item->product?->sku,
                'name' => Str::limit($item->name.($item->variant_title ? ' - '.$item->variant_title : '').($item->answers ? ' ['.OrderQuestions::text($item->answers).']' : ''), 190, ''),
                'quantity' => $item->quantity,
                'price' => $this->taka($item->unit_price),
            ], fn ($v) => $v !== null && $v !== ''))->values()
                // It has no field for wrapping: a line of its own keeps the totals equal.
                ->when($order->gift_charge > 0, fn ($c) => $c->push(['name' => 'Gift wrap', 'quantity' => 1, 'price' => $this->taka($order->gift_charge)]))->all(),
            'paymentMethod' => $order->onAccount() ? 'cod' : ($order->payment_method ?: 'cod'),
            'source' => $this->source($order->source),
            'note' => Str::limit(trim(implode(' | ', array_filter([
                'Website order '.$order->order_number,
                $order->coupon_code ? 'Coupon '.$order->coupon_code : null,
                $order->is_gift ? 'GIFT WRAP'.($order->gift_message ? ': '.$order->gift_message : '') : null,
                $order->customer_note,
                OrderQuestions::text($order->answers),
            ]))), 1000, ''),
            'deliveryCharge' => $this->taka($order->delivery_charge),
            'discount' => $this->taka($order->discount_amount),
        ];

        // Bought on account: the courier must not ask for money, so all of it goes as the advance.
        if ($order->onAccount()) {
            return ['advance' => $this->taka($order->total)] + $payload;
        }

        // Money already received online goes as the advance (with the transaction id).
        if ($order->paid_amount > 0) {
            $payment = $order->payments()->where('status', 'paid')->latest('verified_at')->first();
            $payload['advance'] = $this->taka(min($order->paid_amount, $order->total));
            $payload += array_filter([
                'advancePaymentTransactionId' => $payment?->gateway_trx_id,
                'advancePaymentSource' => $payment ? $this->paymentSource($payment) : null,
            ]);
        }

        return $payload;
    }

    /** @return array<string, mixed> the Create Incomplete Order body */
    public function checkoutPayload(CheckoutSession $session): array
    {
        $items = collect((array) $session->items);
        $skus = [
            'p' => Product::query()->whereIn('id', $items->pluck('product_id')->filter())->pluck('sku', 'id'),
            'v' => ProductVariant::query()->whereIn('id', $items->pluck('variant_id')->filter())->pluck('sku', 'id'),
        ];
        $district = $session->district_id ? District::query()->find($session->district_id)?->name : null;
        $thana = $session->thana_id ? Thana::query()->find($session->thana_id)?->name : null;

        return [
            'customer' => array_filter([
                'phone' => $session->phone,
                'name' => $session->name,
                'address' => collect([$session->address, $thana, $district])->filter()->unique()->implode(', ') ?: null,
            ]),
            'products' => $items->map(fn (array $line) => array_filter([
                'sku' => ($line['variant_id'] ?? null) ? $skus['v'][$line['variant_id']] ?? null : $skus['p'][$line['product_id'] ?? 0] ?? null,
                'name' => Str::limit(trim(($line['name'] ?? 'Product').(($line['variant'] ?? null) ? ' - '.$line['variant'] : '')), 190, ''),
                'quantity' => max(1, (int) ($line['quantity'] ?? 1)),
                'price' => $this->taka((int) ($line['unit_price'] ?? 0)),
            ], fn ($v) => $v !== null && $v !== ''))->values()->all(),
            'sessionId' => $session->uuid,
            'sourceUrl' => url('/checkout'),
        ];
    }

    public function verifyWebhook(Request $request): bool
    {
        $secret = $this->webhookSecret();
        $signature = (string) $request->header('X-EcomDrive-Signature', '');
        $timestamp = (string) $request->header('X-EcomDrive-Timestamp', '');
        if ($secret === '' || $signature === '' || ! ctype_digit($timestamp)) {
            return false;
        }
        if (abs((int) round(microtime(true) * 1000) - (int) $timestamp) > self::WEBHOOK_MAX_AGE_MS) {
            return false;
        }

        // Sign the raw body exactly as received (re-encoded JSON would never match).
        return hash_equals(hash_hmac('sha256', $timestamp.'.'.$request->getContent(), $secret), strtolower($signature));
    }

    public function parseWebhook(Request $request): ?RemoteUpdate
    {
        $data = json_decode($request->getContent(), true);
        if (! is_array($data)) {
            return null;
        }

        return $this->update($data, $data['currentState'] ?? null,
            $this->str($data['deliveryId'] ?? null) ?? $this->str($request->header('X-EcomDrive-Delivery-Id')));
    }

    public function changes(CarbonInterface $since, ?string $cursor = null): ChangePage
    {
        $query = ['since' => $since->toIso8601ZuluString(), 'limit' => 200];
        if ($cursor) {
            $query['cursor'] = $cursor;
        }
        $response = $this->send(fn () => $this->http()->get($this->url('/api/external/v1/orders/changes'), $query));
        if (! $response->successful()) {
            throw new OrderSyncException($this->errorText($response));
        }

        $updates = [];
        foreach ((array) $response->json('data.changes') as $change) {
            if (is_array($change) && ($update = $this->update($change, null, null))) {
                $updates[] = $update;
            }
        }

        return new ChangePage($updates, $this->str($response->json('data.nextCursor')), (bool) $response->json('data.hasMore'));
    }

    /**
     * Read one webhook message or change-feed entry. When the message carries the order's
     * current state, that wins over the change itself: a delayed retry can then never move
     * the order backwards (EcomDrive's own advice).
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>|null  $current
     */
    private function update(array $data, ?array $current, ?string $deliveryId): ?RemoteUpdate
    {
        $order = (array) ($data['order'] ?? []);
        $change = (array) ($data['change'] ?? []);
        $approved = is_array($current['approvedOrder'] ?? null) ? $current['approvedOrder'] : null;
        $web = is_array($current['webOrder'] ?? null) ? $current['webOrder'] : null;
        $courier = is_array($current['courier'] ?? null) ? $current['courier'] : null;

        if ($approved && $this->str($approved['statusCode'] ?? null)) {
            [$track, $code, $label] = ['APPROVED_ORDER_STATUS', (string) $approved['statusCode'], (string) ($approved['statusLabel'] ?? '')];
        } elseif ($web && $this->str($web['statusCode'] ?? null)) {
            [$track, $code, $label] = ['WEB_ORDER_STATUS', (string) $web['statusCode'], (string) ($web['statusLabel'] ?? '')];
        } elseif ($this->str($change['statusCode'] ?? null)) {
            [$track, $code, $label] = [(string) ($change['track'] ?? ''), (string) $change['statusCode'], (string) ($change['statusLabel'] ?? '')];
            if ($track === '') {
                $track = ($order['approvedOrderId'] ?? null) ? 'APPROVED_ORDER_STATUS' : 'WEB_ORDER_STATUS';
            }
        } else {
            return null;
        }

        $external = $order['externalOrderId'] ?? null;
        $cod = $approved['codAmount'] ?? null;

        return new RemoteUpdate(
            deliveryId: $deliveryId,
            sequence: isset($data['sequence']) && is_numeric($data['sequence']) ? (int) $data['sequence'] : null,
            externalOrderId: is_numeric($external) ? (int) $external : null,
            remoteId: $this->str($order['webOrderId'] ?? null),
            approvedId: $this->str($order['approvedOrderId'] ?? null),
            approvedInvoice: $this->str($approved['invoiceNumber'] ?? $order['invoiceNumber'] ?? null),
            remoteStatus: Str::limit($code, 40, ''),
            remoteStatusLabel: Str::limit($label !== '' ? $label : $code, 80, ''),
            status: EcomDriveStatusMap::forTrack($track, $code),
            courier: $courier ? $this->str($courier['name'] ?? null) : null,
            trackingId: $courier ? $this->str($courier['trackingId'] ?? null) : null,
            consignmentId: $courier ? $this->str($courier['consignmentId'] ?? null) : null,
            codAmount: is_numeric($cod) ? Money::fromGateway((string) $cod) : null,
            occurredAt: isset($change['occurredAt']) ? rescue(fn () => Carbon::parse((string) $change['occurredAt']), null, false) : null,
            event: (string) ($data['event'] ?? 'order.status_changed'),
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  callable(Response): PushResult  $onSuccess
     */
    private function push(string $path, array $payload, ?string $idempotencyKey, callable $onSuccess): PushResult
    {
        if (! $this->isConfigured()) {
            return PushResult::rejected('EcomDrive is not set up (business ID or API key missing).');
        }
        try {
            $request = $this->http();
            if ($idempotencyKey) {
                $request = $request->withHeaders(['X-Idempotency-Key' => $idempotencyKey]);
            }
            $response = $this->send(fn () => $request->post($this->url($path), $payload));
        } catch (OrderSyncException $e) {
            return PushResult::retryLater($e->getMessage());
        }

        if ($response->successful() && $response->json('success') !== false) {
            return $onSuccess($response);
        }
        if ($response->status() === 429 || $response->status() === 503 || $response->serverError()) {
            $after = (int) $response->header('Retry-After');

            return PushResult::retryLater($this->errorText($response), $after > 0 ? $after : null);
        }

        return PushResult::rejected($this->errorText($response));
    }

    /** @param  callable(): Response  $request */
    private function send(callable $request): Response
    {
        try {
            return $request();
        } catch (ConnectionException) {
            throw new OrderSyncException('Could not reach EcomDrive. Check the internet connection and the EcomDrive address.');
        }
    }

    private function http(): PendingRequest
    {
        return Http::acceptJson()->asJson()->timeout(20)->connectTimeout(8)
            ->withHeaders(['X-API-Key' => $this->apiKey(), 'User-Agent' => 'E-Commerce Kit'])
            ->withQueryParameters(['businessId' => $this->businessId()]);
    }

    private function url(string $path): string
    {
        return rtrim($this->baseUrl(), '/').$path;
    }

    private function errorText(Response $response): string
    {
        $code = $this->str($response->json('code'));
        $message = $this->str($response->json('error')) ?? $this->str($response->json('message'));
        $text = match ($code) {
            'INVALID_API_KEY' => 'EcomDrive did not accept the API key. Copy it again from EcomDrive → Settings → Integrations → External API.',
            'ORDER_LIMIT_EXCEEDED' => 'Your EcomDrive order limit is used up. Add order credit in EcomDrive.',
            'RATE_LIMIT_EXCEEDED' => 'EcomDrive is busy (too many requests). It will be tried again.',
            default => $message ?? 'EcomDrive answered HTTP '.$response->status().'.',
        };

        return Str::limit(str_replace($this->apiKey() ?: '§', '***', $text), 240, '…');
    }

    private function taka(int $poisha): int|float
    {
        return $poisha % 100 === 0 ? intdiv($poisha, 100) : (float) Money::toDecimal($poisha);
    }

    /** E-Commerce Kit order source → EcomDrive Order Source key (attribution only). */
    private function source(string $source): string
    {
        return match ($source) {
            'phone', 'admin' => 'DIRECT',
            default => 'WEB',
        };
    }

    private function paymentSource(Payment $payment): string
    {
        return match ($payment->gateway) {
            'bkash' => 'BKASH',
            'nagad' => 'NAGAD',
            'sslcommerz', 'aamarpay' => 'BANK',
            default => 'OTHER',
        };
    }

    private function str(mixed $value): ?string
    {
        return is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null;
    }

    public function baseUrl(): string
    {
        $url = rtrim(trim((string) $this->settings->get('ecomdrive.base_url', '')), '/');

        // Only an https address (set in .env for testing); anything else uses EcomDrive's own.
        return str_starts_with($url, 'https://') && filter_var($url, FILTER_VALIDATE_URL) ? $url : self::DEFAULT_BASE_URL;
    }

    private function businessId(): string
    {
        return trim((string) $this->settings->get('ecomdrive.business_id', ''));
    }

    private function apiKey(): string
    {
        return trim((string) $this->settings->get('ecomdrive.api_key', ''));
    }

    private function webhookSecret(): string
    {
        return trim((string) $this->settings->get('ecomdrive.webhook_secret', ''));
    }

    /** Business key "ecd_" or per-website key "ecds_", followed by 64 hex characters. */
    public static function validApiKey(string $key): bool
    {
        return (bool) preg_match('/^ecds?_[a-f0-9]{64}$/i', trim($key));
    }
}
