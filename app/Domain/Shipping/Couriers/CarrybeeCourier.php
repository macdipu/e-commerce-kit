<?php

namespace App\Domain\Shipping\Couriers;

use App\Domain\Orders\Models\Order;
use App\Domain\Shipping\Enums\ShipmentStatus;
use App\Domain\Shipping\Models\Shipment;
use App\Domain\Shipping\ParcelWeight;
use App\Domain\Support\Phone;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Carrybee Developers' API v2 (official guide, docs/research/couriers.md §3).
 * Auth: Client-ID + Client-Secret + Client-Context headers on every request,
 * one set per business and per environment (production / sandbox).
 * Weight is in grams, money in whole taka. City/zone/area are optional when
 * booking. Carrybee can cancel a parcel by API (with a reason).
 * Webhooks: Carrybee sends your secret in X-CB-Webhook-Integration-Header and
 * expects HTTP 202 with the same header echoed back.
 */
class CarrybeeCourier implements CourierProvider
{
    private const LIVE = 'https://developers.carrybee.com';

    private const SANDBOX = 'https://sandbox.carrybee.com';

    private const WEBHOOK_HEADER = 'X-CB-Webhook-Integration-Header';

    /** @param array{client_id?: ?string, client_secret?: ?string, client_context?: ?string, store_id?: ?string, sandbox?: bool, webhook_secret?: ?string} $config */
    public function __construct(private readonly array $config = []) {}

    public function key(): string
    {
        return 'carrybee';
    }

    public function label(): string
    {
        return 'Carrybee';
    }

    /** API keys are saved (enough to test the connection and list stores). */
    public function hasLogin(): bool
    {
        foreach (['client_id', 'client_secret', 'client_context'] as $key) {
            if (blank($this->config[$key] ?? null)) {
                return false;
            }
        }

        return true;
    }

    /** Ready to book: keys plus the pickup store. */
    public function isConfigured(): bool
    {
        return $this->hasLogin() && filled($this->config['store_id'] ?? null);
    }

    public function capabilities(): array
    {
        return ['book', 'track', 'cancel', 'webhook'];
    }

    public function isSandbox(): bool
    {
        return (bool) ($this->config['sandbox'] ?? false);
    }

    private function call(callable $request): Response
    {
        if (! $this->hasLogin()) {
            throw CourierException::notConfigured('carrybee');
        }
        try {
            $response = $request(Http::baseUrl(($this->isSandbox() ? self::SANDBOX : self::LIVE).'/api/v2')
                ->acceptJson()->asJson()->timeout(20)->connectTimeout(5)
                ->withHeaders([
                    'Client-ID' => (string) $this->config['client_id'],
                    'Client-Secret' => (string) $this->config['client_secret'],
                    'Client-Context' => (string) $this->config['client_context'],
                ]));
        } catch (ConnectionException) {
            throw new CourierException('Could not reach Carrybee. Please try again in a few minutes.');
        }

        return match (true) {
            in_array($response->status(), [401, 403], true) => throw new CourierException('Carrybee refused the API keys. Check the Client ID, Client Secret and Client Context in Settings → Couriers'
                .($this->isSandbox() ? ' (sandbox is ticked: sandbox keys are needed).' : ' (sandbox keys only work with the sandbox box ticked).')),
            $response->status() === 429 => throw new CourierException('Carrybee is getting too many requests. Please wait a minute and try again.'),
            $response->serverError() => throw new CourierException('Carrybee had a problem on its side (HTTP '.$response->status().'). Please try again later.'),
            default => $response,
        };
    }

    /**
     * The merchant's pickup stores, so staff can choose one.
     *
     * @return list<array{id: string, name: string, address: string, active: bool, default: bool}>
     */
    public function stores(): array
    {
        $response = $this->call(fn (PendingRequest $http) => $http->get('/stores'));
        if (! $response->successful() || $response->json('error') === true) {
            throw new CourierException('Carrybee could not list your stores: '.$this->reason($response));
        }

        return collect((array) $response->json('data.stores', []))
            ->filter(fn ($s) => is_array($s) && isset($s['id']))
            ->map(fn (array $s) => [
                'id' => (string) $s['id'],
                'name' => (string) ($s['name'] ?? 'Store '.$s['id']),
                'address' => (string) ($s['address'] ?? ''),
                // A store must be active and approved by Carrybee before it can be used.
                'active' => (bool) ($s['is_active'] ?? true) && (bool) ($s['is_approved'] ?? true),
                'default' => (bool) ($s['is_default_pickup_store'] ?? false),
            ])->values()->all();
    }

    public function testConnection(): string
    {
        $stores = $this->stores();
        $chosen = (string) ($this->config['store_id'] ?? '');
        $list = collect($stores)->map(fn ($s) => $s['name'].($s['id'] === $chosen ? ' ✓' : '').($s['active'] ? '' : ' [not active or not approved]'))->implode(', ');

        return 'Connected'.($this->isSandbox() ? ' to the Carrybee sandbox' : '').'. Stores: '.($list ?: 'none yet: create one in the Carrybee merchant panel')
            .($chosen !== '' && ! collect($stores)->contains('id', $chosen) ? '. The saved store is not one of them.' : '.');
    }

    public function book(Order $order): BookingResult
    {
        if (! $this->isConfigured()) {
            throw new CourierException('Carrybee has no pickup store chosen. Open Settings → Couriers, press Test connection and pick your store.');
        }
        $order->loadMissing('items');
        $name = trim((string) $order->shipping_name);
        if (mb_strlen($name) < 2) {
            throw new CourierException('Carrybee needs the customer name to be at least 2 letters. Edit the order’s name first.');
        }
        $address = collect([$order->shipping_address, $order->thana_name, $order->district_name])->filter()->implode(', ');
        $quantity = max(1, min(200, (int) $order->items->sum('quantity')));

        // Limits from Carrybee's guide: name 2–99, address 10–200, notes < 255, weight 1–25,000 g, amount 0–100,000 taka.
        $response = $this->call(fn (PendingRequest $http) => $http->post('/orders', array_filter([
            'store_id' => (string) $this->config['store_id'],
            'merchant_order_id' => Str::limit($order->order_number, 49, ''),
            'delivery_type' => 1,   // normal (2 = express)
            'product_type' => 1,    // parcel (2 = book, 3 = document)
            'recipient_phone' => Phone::normalize($order->shipping_phone) ?? (string) $order->shipping_phone,
            'recipient_name' => Str::limit($name, 99, ''),
            'recipient_address' => Str::limit(str_pad($address, 10, '.'), 200, ''),
            'special_instruction' => Str::limit((string) $order->customer_note, 250, ''),
            'product_description' => Str::limit($order->items->map(fn ($i) => $i->quantity.'x '.$i->name)->implode(', '), 250, ''),
            'item_weight' => max(1, min(25000, ParcelWeight::grams($order))),
            'item_quantity' => $quantity,
            'collectable_amount' => min(100000, (int) round($order->amountDue() / 100)),
        ], fn ($v) => $v !== '')));

        $data = (array) $response->json('data.order', []);
        if (! $response->successful() || $response->json('error') === true || empty($data['consignment_id'])) {
            throw new CourierException('Carrybee could not book this parcel: '.$this->reason($response));
        }

        return new BookingResult(
            consignmentId: (string) $data['consignment_id'],
            trackingCode: (string) $data['consignment_id'],
            status: ShipmentStatus::Pending,
            rawStatus: 'order.created',
            courierFee: isset($data['delivery_fee']) && is_numeric($data['delivery_fee'])
                ? (int) round(((float) $data['delivery_fee'] + (float) ($data['cod_fee'] ?? 0)) * 100) : null,
            response: array_intersect_key($data, array_flip(['consignment_id', 'store_id', 'merchant_order_id', 'collectable_amount', 'cod_fee', 'delivery_fee'])),
        );
    }

    public function track(Shipment $shipment): TrackingUpdate
    {
        $response = $this->call(fn (PendingRequest $http) => $http->get('/orders/'.rawurlencode((string) $shipment->consignment_id).'/details'));
        if (! $response->successful() || $response->json('error') === true) {
            throw new CourierException('Carrybee status check failed: '.$this->reason($response));
        }
        $raw = (string) $response->json('data.transfer_status', '');
        $reason = $response->json('data.reason');

        return new TrackingUpdate(
            $shipment->consignment_id,
            ShipmentStatus::fromCourierText($raw),
            Str::limit($raw, 60, ''),
            $this->time($response->json('data.updated_at')),
            is_string($reason) && $reason !== '' ? Str::limit($reason, 200, '') : null,
        );
    }

    public function cancel(Shipment $shipment): void
    {
        $response = $this->call(fn (PendingRequest $http) => $http->post('/orders/'.rawurlencode((string) $shipment->consignment_id).'/cancel', [
            'cancellation_reason' => 'Cancelled by the shop',
        ]));
        if (! $response->successful() || $response->json('error') === true) {
            throw new CourierException('Carrybee could not cancel this parcel: '.$this->reason($response));
        }
    }

    /** Carrybee's reason in plain words: 422 lists each rejected field under "causes". */
    private function reason(Response $response): string
    {
        $causes = $response->json('causes');
        if (is_array($causes) && $causes !== []) {
            return Str::limit(collect($causes)->map(function ($list, $field) {
                $types = collect(is_array($list) ? $list : [])->pluck('type')->filter()->implode(', ');

                return str_replace('_', ' ', (string) $field).($types !== '' ? ' ('.$types.')' : '');
            })->implode('; '), 240);
        }

        return Str::limit((string) ($response->json('message') ?: 'HTTP '.$response->status()), 240);
    }

    public function verifyWebhook(Request $request): bool
    {
        // The URL token already authenticates the call. With a secret saved, Carrybee's header must match it.
        $secret = (string) ($this->config['webhook_secret'] ?? '');

        return $secret === '' || hash_equals($secret, (string) $request->header(self::WEBHOOK_HEADER, ''));
    }

    public function parseWebhook(Request $request): array
    {
        $cid = $request->input('consignment_id');
        $event = $request->input('event');
        if (! $cid || ! is_string($event)) {
            return []; // the integration check and order.create-failed carry no parcel
        }
        $note = collect([$request->input('reason'), $request->input('remarks')])
            ->filter(fn ($v) => is_string($v) && $v !== '')->implode(' · ');

        return [new TrackingUpdate(
            consignmentId: (string) $cid,
            status: ShipmentStatus::fromCourierText($event),
            rawStatus: Str::limit($event, 60, ''),
            occurredAt: $this->time($request->input('timestamptz')),
            message: $note !== '' ? Str::limit($note, 200, '') : null,
            invoice: is_string($request->input('merchant_order_id')) ? $request->input('merchant_order_id') : null,
        )];
    }

    public function webhookResponseHeaders(): array
    {
        $secret = (string) ($this->config['webhook_secret'] ?? '');

        return $secret !== '' ? [self::WEBHOOK_HEADER => $secret] : [];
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
