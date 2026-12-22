<?php

namespace App\Domain\Shipping\Couriers;

use App\Domain\Orders\Models\Order;
use App\Domain\Shipping\Enums\ShipmentStatus;
use App\Domain\Shipping\Models\Shipment;
use App\Domain\Shipping\ParcelWeight;
use App\Domain\Support\Phone;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Pathao Courier merchant API ("aladdin" on the hermes host).
 * See docs/research/couriers.md §1 and Pathao's merchant API guide.
 *
 * Login: OAuth password grant (client ID + secret + merchant email + password).
 * Access tokens last 5 days; we keep the access token and the refresh token in
 * the server-side cache, renew with the refresh token, and fall back to the
 * password only when that fails. The password request is never logged and
 * redirects are not followed. If Pathao rejects a saved token early (401), we
 * log in again once and repeat the call.
 *
 * The store ID sets the pickup address. Staff can log in first and pick it
 * from the store list (stores()), so they do not need to know it in advance.
 * City/zone/area are optional: Pathao reads them from the address.
 */
class PathaoCourier implements CourierProvider
{
    private const LIVE = 'https://api-hermes.pathao.com';

    private const SANDBOX = 'https://courier-api-sandbox.pathao.com';

    /** @param array{client_id?: ?string, client_secret?: ?string, username?: ?string, password?: ?string, store_id?: ?string, sandbox?: bool, webhook_secret?: ?string} $config */
    public function __construct(private readonly array $config) {}

    public function key(): string
    {
        return 'pathao';
    }

    public function label(): string
    {
        return 'Pathao';
    }

    /** Login details are saved (enough to test the connection and list stores). */
    public function hasLogin(): bool
    {
        foreach (['client_id', 'client_secret', 'username', 'password'] as $key) {
            if (blank($this->config[$key] ?? null)) {
                return false;
            }
        }

        return true;
    }

    /** Ready to book: login plus the pickup store. */
    public function isConfigured(): bool
    {
        return $this->hasLogin() && filled($this->config['store_id'] ?? null);
    }

    public function capabilities(): array
    {
        return ['book', 'track', 'webhook'];
    }

    public function isSandbox(): bool
    {
        return (bool) ($this->config['sandbox'] ?? false);
    }

    private function base(): string
    {
        return $this->isSandbox() ? self::SANDBOX : self::LIVE;
    }

    private function cacheKey(): string
    {
        return 'pathao-token:'.sha1($this->base().$this->config['client_id'].$this->config['username']);
    }

    private function token(bool $fresh = false): string
    {
        if (! $this->hasLogin()) {
            throw CourierException::notConfigured('pathao');
        }
        $key = $this->cacheKey();

        return Cache::lock($key.':lock', 20)->block(15, function () use ($key, $fresh) {
            if (! $fresh && is_string($token = $this->cached($key))) {
                return $token;
            }
            $refresh = $this->cached($key.':refresh');
            $response = is_string($refresh) ? $this->issue(['grant_type' => 'refresh_token', 'refresh_token' => $refresh]) : null;
            if (! $response?->successful() || ! is_string($response->json('access_token'))) {
                $response = $this->issue([
                    'grant_type' => 'password',
                    'username' => $this->config['username'],
                    'password' => $this->config['password'],
                ]);
            }
            $token = $response->json('access_token');
            if (! $response->successful() || ! is_string($token)) {
                Cache::forget($key.':refresh');
                throw new CourierException('Pathao login failed (HTTP '.$response->status().'). Check the client ID, client secret, merchant email and password'
                    .($this->isSandbox() ? ', and that the sandbox box is ticked only for test details.' : '. Test details only work with the sandbox box ticked.'));
            }
            // Renew a day before the 5-day expiry; keep the refresh token a little longer.
            $life = (int) $response->json('expires_in', 432000);
            // Encrypted, because the cache can live in the database and its backups.
            Cache::put($key, Crypt::encryptString($token), now()->addSeconds(max(3600, $life - 86400)));
            if (is_string($response->json('refresh_token'))) {
                Cache::put($key.':refresh', Crypt::encryptString($response->json('refresh_token')), now()->addSeconds($life * 2));
            }

            return $token;
        });
    }

    /** A token saved by token(); null if missing or saved before tokens were encrypted. */
    private function cached(string $key): ?string
    {
        $stored = Cache::get($key);
        if (! is_string($stored)) {
            return null;
        }
        try {
            return Crypt::decryptString($stored);
        } catch (DecryptException) {
            return null;
        }
    }

    /** @param array<string, mixed> $grant */
    private function issue(array $grant): Response
    {
        try {
            return Http::withoutRedirecting()->acceptJson()->asJson()->timeout(20)->connectTimeout(5)
                ->post($this->base().'/aladdin/api/v1/issue-token', [
                    'client_id' => $this->config['client_id'],
                    'client_secret' => $this->config['client_secret'],
                ] + $grant);
        } catch (ConnectionException) {
            throw new CourierException('Could not reach Pathao. Please try again in a few minutes.');
        }
    }

    /** One API call; on 401 (token ended early) log in again once and repeat. */
    private function call(callable $request): Response
    {
        $send = fn (string $token) => $request(Http::baseUrl($this->base().'/aladdin/api/v1')
            ->acceptJson()->asJson()->timeout(20)->connectTimeout(5)->withToken($token));
        try {
            $response = $send($this->token());
            if ($response->status() === 401) {
                $response = $send($this->token(fresh: true));
            }
        } catch (ConnectionException) {
            throw new CourierException('Could not reach Pathao. Please try again in a few minutes.');
        }
        if ($response->status() === 401) {
            throw new CourierException('Pathao refused the login. Check the Pathao details in Settings → Couriers.');
        }
        if ($response->status() === 429) {
            throw new CourierException('Pathao is getting too many requests. Please wait a minute and try again.');
        }
        if ($response->serverError()) {
            throw new CourierException('Pathao had a problem on its side (HTTP '.$response->status().'). Please try again later.');
        }

        return $response;
    }

    /**
     * The merchant's pickup stores, so staff can choose one.
     *
     * @return list<array{id: int, name: string, address: string, active: bool, default: bool}>
     */
    public function stores(): array
    {
        $response = $this->call(fn (PendingRequest $http) => $http->get('/stores'));
        if (! $response->successful()) {
            throw new CourierException('Pathao could not list your stores: '.$this->reason($response));
        }

        return collect((array) $response->json('data.data', []))
            ->filter(fn ($s) => is_array($s) && isset($s['store_id']))
            ->map(fn (array $s) => [
                'id' => (int) $s['store_id'],
                'name' => (string) ($s['store_name'] ?? 'Store '.$s['store_id']),
                'address' => (string) ($s['store_address'] ?? ''),
                'active' => (bool) ($s['is_active'] ?? true),
                'default' => (bool) ($s['is_default_store'] ?? false),
            ])->values()->all();
    }

    public function testConnection(): string
    {
        $stores = $this->stores();
        $chosen = (int) ($this->config['store_id'] ?? 0);
        $list = collect($stores)->map(fn ($s) => $s['name'].' (ID '.$s['id'].')'.($s['id'] === $chosen ? ' ✓' : '').($s['active'] ? '' : ' [inactive]'))->implode(', ');

        return 'Connected'.($this->isSandbox() ? ' to the Pathao sandbox' : '').'. Stores: '.($list ?: 'none yet: create one in the Pathao merchant panel')
            .($chosen && ! collect($stores)->contains('id', $chosen) ? '. The saved store ID '.$chosen.' is not one of them.' : '.');
    }

    public function book(Order $order): BookingResult
    {
        if (! $this->isConfigured()) {
            throw new CourierException('Pathao has no pickup store chosen. Open Settings → Couriers, press Test connection and pick your store.');
        }
        $order->loadMissing('items');
        $name = trim((string) $order->shipping_name);
        if (mb_strlen($name) < 3) {
            throw new CourierException('Pathao needs the customer name to be at least 3 letters. Edit the order’s name first.');
        }
        $address = collect([$order->shipping_address, $order->thana_name, $order->district_name])->filter()->implode(', ');
        $quantity = max(1, (int) $order->items->sum('quantity'));

        // Limits from Pathao's guide: name 3–100, phone 11 digits, address 10–220, weight 0.5–10 kg.
        $response = $this->call(fn (PendingRequest $http) => $http->post('/orders', array_filter([
            'store_id' => (int) $this->config['store_id'],
            'merchant_order_id' => $order->order_number,
            'recipient_name' => Str::limit($name, 100, ''),
            'recipient_phone' => Phone::normalize($order->shipping_phone) ?? (string) $order->shipping_phone,
            'recipient_address' => Str::limit(str_pad($address, 10, '.'), 220, ''),
            'delivery_type' => 48,   // normal delivery (12 = on demand)
            'item_type' => 2,        // parcel (1 = document)
            'item_quantity' => $quantity,
            'item_weight' => max(0.5, min(10, ceil(ParcelWeight::grams($order) / 100) / 10)),
            'amount_to_collect' => (int) round($order->amountDue() / 100),
            'special_instruction' => Str::limit((string) $order->customer_note, 200, ''),
            'item_description' => Str::limit($order->items->map(fn ($i) => $i->quantity.'x '.$i->name)->implode(', '), 200, ''),
        ], fn ($v) => $v !== '')));

        $data = (array) $response->json('data', []);
        if (! $response->successful() || empty($data['consignment_id'])) {
            throw new CourierException('Pathao could not book this parcel: '.$this->reason($response));
        }

        return new BookingResult(
            consignmentId: (string) $data['consignment_id'],
            trackingCode: (string) $data['consignment_id'],
            status: ShipmentStatus::fromCourierText($data['order_status'] ?? 'pending'),
            rawStatus: $data['order_status'] ?? null,
            courierFee: isset($data['delivery_fee']) ? (int) round((float) $data['delivery_fee'] * 100) : null,
            response: array_intersect_key($data, array_flip(['consignment_id', 'merchant_order_id', 'order_status', 'delivery_fee'])),
        );
    }

    public function track(Shipment $shipment): TrackingUpdate
    {
        $response = $this->call(fn (PendingRequest $http) => $http->get('/orders/'.rawurlencode((string) $shipment->consignment_id).'/info'));
        if (! $response->successful()) {
            throw new CourierException('Pathao status check failed: '.$this->reason($response));
        }
        $raw = (string) ($response->json('data.order_status_slug') ?? $response->json('data.order_status') ?? '');

        return new TrackingUpdate($shipment->consignment_id, ShipmentStatus::fromCourierText($raw), $raw, now());
    }

    public function cancel(Shipment $shipment): void
    {
        // Not in Pathao's official documentation (only in a community SDK) — not used.
        throw CourierException::unsupported('pathao', 'cancelling a booked parcel');
    }

    /** Pathao's reason in plain words: 422 lists each rejected field. */
    private function reason(Response $response): string
    {
        $errors = $response->json('errors');
        if (is_array($errors) && $errors !== []) {
            return Str::limit(collect($errors)
                ->map(fn ($m, $field) => str_replace('_', ' ', (string) $field).': '.(is_array($m) ? implode(' ', $m) : $m))
                ->implode('; '), 240);
        }

        return Str::limit((string) ($response->json('message') ?: 'HTTP '.$response->status()), 240);
    }

    public function verifyWebhook(Request $request): bool
    {
        // The URL token already authenticates the call; if a secret is configured and
        // Pathao sends it as a signature header, it must match too.
        $secret = (string) ($this->config['webhook_secret'] ?? '');
        $header = (string) $request->header('X-PATHAO-Signature', '');

        return $secret === '' || $header === '' || hash_equals($secret, $header);
    }

    public function parseWebhook(Request $request): array
    {
        $cid = $request->input('consignment_id');
        $event = $request->input('event') ?? $request->input('order_status') ?? $request->input('order_status_slug');
        if (! $cid || ! is_string($event)) {
            return [];
        }

        return [new TrackingUpdate(
            consignmentId: (string) $cid,
            status: ShipmentStatus::fromCourierText($event),
            rawStatus: Str::limit($event, 60, ''),
            occurredAt: is_string($request->input('updated_at')) ? Carbon::parse($request->input('updated_at')) : now(),
            message: is_string($request->input('reason')) ? Str::limit($request->input('reason'), 200, '') : null,
            invoice: is_string($request->input('merchant_order_id')) ? $request->input('merchant_order_id') : null,
        )];
    }

    public function webhookResponseHeaders(): array
    {
        // Pathao's webhook setup checks that this header echoes your secret (UNVERIFIED, docs/research/couriers.md).
        $secret = (string) ($this->config['webhook_secret'] ?? '');

        return $secret !== '' ? ['X-Pathao-Merchant-Webhook-Integration-Secret' => $secret] : [];
    }
}
