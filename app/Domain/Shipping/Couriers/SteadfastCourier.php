<?php

namespace App\Domain\Shipping\Couriers;

use App\Domain\Orders\Models\Order;
use App\Domain\Shipping\Enums\ShipmentStatus;
use App\Domain\Shipping\Models\Shipment;
use App\Domain\Support\Phone;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Steadfast Courier (portal.packzy.com). See docs/research/couriers.md §2.
 * Auth: Api-Key + Secret-Key headers. No sandbox. No cancel endpoint
 * (Steadfast uses return requests). Webhook: Bearer token chosen by you.
 * Warning from Steadfast: ten 401 responses in 5 minutes lock the account
 * for an hour (correct keys included). A 401 also means "this parcel is not
 * on this account", so after a few 401s we pause our own calls for 15 minutes.
 * Steadfast refuses a second parcel with the same invoice, so a retry after a
 * timeout or HTTP 500 cannot double-book.
 */
class SteadfastCourier implements CourierProvider
{
    private const BASE = 'https://portal.packzy.com/api/v1';

    /** Our own stop well below Steadfast's 10-in-5-minutes lock. */
    private const MAX_401 = 4;

    public function __construct(
        private readonly ?string $apiKey,
        private readonly ?string $secretKey,
        private readonly ?string $webhookToken = null,
    ) {}

    public function key(): string
    {
        return 'steadfast';
    }

    public function label(): string
    {
        return 'Steadfast';
    }

    public function isConfigured(): bool
    {
        return filled($this->apiKey) && filled($this->secretKey);
    }

    public function capabilities(): array
    {
        return ['book', 'track', 'webhook', 'balance', 'fraud_check'];
    }

    private function http(): PendingRequest
    {
        if (! $this->isConfigured()) {
            throw CourierException::notConfigured('steadfast');
        }

        return Http::baseUrl(self::BASE)->acceptJson()->asJson()->timeout(20)->connectTimeout(5)
            ->withHeaders(['Api-Key' => (string) $this->apiKey, 'Secret-Key' => (string) $this->secretKey]);
    }

    private function call(callable $request, bool $booking = false): Response
    {
        $guard = 'steadfast:401:'.hash('sha256', (string) $this->apiKey);
        if ((int) Cache::get($guard, 0) >= self::MAX_401) {
            throw new CourierException('Steadfast refused this account several times in a row, so calls are paused for 15 minutes to avoid Steadfast locking it for an hour. Check the API key and secret in Settings → Couriers.');
        }

        try {
            $response = $request($this->http());
        } catch (ConnectionException) {
            throw new CourierException($booking
                ? 'Could not reach Steadfast, so the parcel may or may not be booked. Try again: Steadfast never books the same order number twice.'
                : 'Could not reach Steadfast. Please try again in a few minutes.');
        }

        if ($response->status() === 401) {
            Cache::add($guard, 0, now()->addMinutes(15));
            Cache::increment($guard);
            throw new CourierException('Steadfast said “not authorised”: the API key or secret is wrong, or this parcel belongs to another Steadfast account. Check Settings → Couriers.');
        }
        Cache::forget($guard);

        return match (true) {
            $response->status() === 403 => throw new CourierException('Steadfast blocked this request: the merchant account is inactive or its ownership (KYC) details need resubmitting. Please check the Steadfast portal.'),
            $response->status() === 429 => throw new CourierException('Steadfast is getting too many requests. Please wait a minute and try again.'),
            $response->serverError() => throw new CourierException('Steadfast had a problem on its side (HTTP '.$response->status().'). Try again: the same order number is never booked twice.'),
            default => $response,
        };
    }

    public function testConnection(): string
    {
        // /ping needs no keys: if it fails, the problem is the connection, not the keys.
        try {
            $ping = Http::timeout(10)->connectTimeout(5)->acceptJson()->get(self::BASE.'/ping');
        } catch (ConnectionException) {
            throw new CourierException('This server cannot reach Steadfast (portal.packzy.com). Check the internet connection or firewall.');
        }
        if (! $ping->successful()) {
            throw new CourierException('Steadfast is not answering right now (HTTP '.$ping->status().'). Try again later.');
        }

        $response = $this->call(fn (PendingRequest $http) => $http->get('/get_balance'));
        if (! $response->successful()) {
            throw new CourierException('Steadfast answered HTTP '.$response->status().'.');
        }

        return 'Connected. Current balance: ৳'.number_format((float) $response->json('current_balance', 0), 2);
    }

    public function book(Order $order): BookingResult
    {
        $order->loadMissing('items');
        // Steadfast cuts over-long values instead of refusing them; these are its limits.
        $response = $this->call(fn (PendingRequest $http) => $http->post('/create_order', array_filter([
            'invoice' => Str::limit($order->order_number, 100, ''),
            'recipient_name' => Str::limit((string) $order->shipping_name, 100, ''),
            'recipient_phone' => Phone::normalize($order->shipping_phone) ?? Str::limit((string) $order->shipping_phone, 40, ''),
            'recipient_address' => Str::limit(collect([$order->shipping_address, $order->thana_name, $order->district_name])->filter()->implode(', '), 490, ''),
            'cod_amount' => $this->taka($order->amountDue()),
            'note' => Str::limit((string) $order->customer_note, 480, ''),
            'item_description' => Str::limit($order->items->map(fn ($i) => $i->quantity.'x '.$i->name)->implode(', '), 250, ''),
        ], fn ($v) => $v !== '')), booking: true);

        $consignment = (array) $response->json('consignment', []);
        if (! $response->successful() || empty($consignment['consignment_id'])) {
            throw new CourierException('Steadfast could not book this parcel: '.$this->reason($response));
        }

        return new BookingResult(
            consignmentId: (string) $consignment['consignment_id'],
            trackingCode: isset($consignment['tracking_code']) ? (string) $consignment['tracking_code'] : null,
            status: ShipmentStatus::fromCourierText($consignment['status'] ?? 'in_review'),
            rawStatus: $consignment['status'] ?? null,
            response: array_intersect_key($consignment, array_flip(['consignment_id', 'tracking_code', 'status', 'invoice', 'cod_amount', 'created_at'])),
        );
    }

    public function track(Shipment $shipment): TrackingUpdate
    {
        $response = $this->call(fn (PendingRequest $http) => $http->get('/status_by_cid/'.rawurlencode((string) $shipment->consignment_id)));
        if (! $response->successful()) {
            throw new CourierException('Steadfast status check failed (HTTP '.$response->status().').');
        }
        $raw = (string) $response->json('delivery_status', '');

        return new TrackingUpdate($shipment->consignment_id, ShipmentStatus::fromCourierText($raw), $raw, now());
    }

    public function cancel(Shipment $shipment): void
    {
        throw CourierException::unsupported('steadfast', 'cancelling a booked parcel');
    }

    public function verifyWebhook(Request $request): bool
    {
        // Steadfast sends "Authorization: Bearer <the token you registered>".
        return filled($this->webhookToken) && hash_equals((string) $this->webhookToken, (string) $request->bearerToken());
    }

    public function parseWebhook(Request $request): array
    {
        $cid = $request->input('consignment_id');
        $status = $request->input('status') ?? $request->input('delivery_status');
        $text = $request->input('tracking_message');
        $message = is_string($text) && trim($text) !== '' ? Str::limit(trim($text), 200, '') : null;
        // "tracking_update": where the parcel is now, no status change ("Reached Mirpur hub").
        $whereabouts = ! is_string($status) && $request->input('notification_type') === 'tracking_update' && $message !== null;
        if (! $cid || (! is_string($status) && ! $whereabouts)) {
            return []; // payout / return-list notifications are ignored
        }

        return [new TrackingUpdate(
            consignmentId: (string) $cid,
            status: $whereabouts ? ShipmentStatus::Unknown : ShipmentStatus::fromCourierText($status),
            rawStatus: $whereabouts ? null : Str::limit($status, 60, ''),
            occurredAt: $this->time($request->input('updated_at')),
            message: $message,
            invoice: is_string($request->input('invoice')) ? $request->input('invoice') : null,
        )];
    }

    public function webhookResponseHeaders(): array
    {
        return [];
    }

    /** Poisha to taka: a whole number when there are no paisa (Steadfast's own examples send 1060). */
    private function taka(int $poisha): int|float
    {
        return $poisha % 100 === 0 ? intdiv($poisha, 100) : round($poisha / 100, 2);
    }

    /** Steadfast's reason in plain words: 422 lists the rejected fields; a 200 can carry its own failure message. */
    private function reason(Response $response): string
    {
        $errors = $response->json('errors');
        if (is_array($errors) && $errors !== []) {
            $lines = collect($errors)->map(fn ($m, $field) => str_replace('_', ' ', (string) $field).': '.(is_array($m) ? implode(' ', $m) : $m));

            return Str::limit($lines->implode('; '), 240);
        }

        return Str::limit((string) ($response->json('message') ?: 'HTTP '.$response->status()), 240);
    }

    private function time(mixed $value): Carbon
    {
        try {
            return is_string($value) && $value !== '' ? Carbon::parse($value) : now();
        } catch (\Throwable) {
            return now();
        }
    }
}
