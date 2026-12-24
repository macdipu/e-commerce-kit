<?php

namespace App\Domain\Tracking;

use App\Domain\Orders\Models\Order;
use App\Domain\Tracking\Jobs\SendMetaEvent;
use App\Domain\Tracking\Jobs\SendTikTokEvent;
use App\Domain\Tracking\Jobs\SendTrackingEvent;
use App\Domain\Tracking\Models\TrackingEvent;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Builds server-side conversion events and puts them in the outbox
 * (tracking_events). A queued job sends them. Event ids match the browser
 * pixel so each platform counts the conversion once.
 *
 * Purchase and Refund go through the outbox (saved, retried). Meta also gets every other shop
 * event (ViewContent, AddToCart, InitiateCheckout, Search…) from the server, right after the page
 * is sent (mirror()), with the browser's event id, for the best Event Match Quality.
 */
class ServerTracker
{
    public function purchase(Order $order): void
    {
        $order->loadMissing('items', 'customer');
        $eventId = Tracking::purchaseEventId($order);

        foreach (['meta', 'ga4', 'tiktok'] as $platform) {
            if (! Tracking::serverEnabled($platform)) {
                continue;
            }
            $payload = match ($platform) {
                'meta' => $this->metaPurchase($order, $eventId),
                'ga4' => $this->ga4Event($order, 'purchase'),
                'tiktok' => $this->tiktokPurchase($order, $eventId),
            };
            $this->queue($platform, 'Purchase', $eventId, $order, $payload);
        }
    }

    public function refund(Order $order, int $amount, string $refundRef): void
    {
        // GA4 has a standard refund event. Meta has none: a custom "Refund" event lets the owner
        // see refunds in Events Manager and build reports/audiences (it never changes Purchase).
        if (Tracking::serverEnabled('ga4')) {
            $this->queue('ga4', 'Refund', 'refund.'.$refundRef, $order, $this->ga4Event($order, 'refund', $amount));
        }
        if (Tracking::serverEnabled('meta')) {
            $order->loadMissing('items', 'customer');
            $this->queue('meta', 'Refund', 'refund.'.$refundRef, $order, $this->metaPayload([
                'event_name' => 'Refund',
                'event_time' => now()->timestamp,
                'event_id' => 'refund.'.$refundRef,
                'action_source' => 'system_generated',
                'user_data' => MetaUserData::forOrder($order),
                'custom_data' => ['currency' => \App\Domain\Support\Money::currency(), 'value' => round($amount / 100, 2), 'order_id' => $order->order_number],
            ]));
        }
    }

    /**
     * Copy a browser event to the Meta Conversions API (same event id: Meta keeps one).
     * Purchase is not copied here: it has its own saved, retried path (purchase()).
     *
     * @param  array{value?: float|int|null, items?: list<array<string, mixed>>, order_id?: string, search_term?: string, category?: string, method?: string}  $data  same shape as hsTrack()
     */
    public function mirror(string $name, array $data, string $eventId): void
    {
        if ($name === 'Purchase' || ! isset(Tracking::EVENTS[$name]) || ! Tracking::live() || ! Tracking::consentGranted() || Tracking::isBot()) {
            return;
        }
        $this->mirrorTikTok($name, $data, $eventId);

        if (! Tracking::serverEnabled('meta')
            || ! settings('tracking.meta_capi_all_events', true)
            || ($name === 'PageView' && ! settings('tracking.meta_capi_pageview', false))) {
            return;
        }
        $items = array_values(array_filter((array) ($data['items'] ?? []), 'is_array'));
        $url = request()->isMethod('GET') ? request()->fullUrl() : (string) request()->headers->get('referer', url('/'));

        SendMetaEvent::dispatch(array_filter([
            'event_name' => $name,
            'event_time' => now()->timestamp,
            'event_id' => $eventId,
            'action_source' => 'website',
            'event_source_url' => mb_substr($url, 0, 1000),
            'referrer_url' => request()->isMethod('GET') ? mb_substr((string) request()->headers->get('referer'), 0, 1000) : null,
            'user_data' => MetaUserData::forVisitor(),
            'custom_data' => array_filter([
                'currency' => \App\Domain\Support\Money::currency(),
                'value' => isset($data['value']) ? round((float) $data['value'], 2) : null,
                'content_type' => $items !== [] ? 'product' : null,
                'content_ids' => $items !== [] ? array_map(fn ($i) => (string) ($i['id'] ?? ''), $items) : null,
                'contents' => $items !== [] ? array_map(fn ($i) => array_filter(['id' => (string) ($i['id'] ?? ''), 'quantity' => (int) ($i['quantity'] ?? 1), 'item_price' => $i['price'] ?? null, 'title' => $i['name'] ?? null], fn ($v) => $v !== null), $items) : null,
                'content_name' => count($items) === 1 ? ($items[0]['name'] ?? null) : null,
                'content_category' => $data['category'] ?? $data['method'] ?? null,
                'num_items' => $items !== [] ? array_sum(array_map(fn ($i) => (int) ($i['quantity'] ?? 1), $items)) : null,
                'search_string' => $data['search_term'] ?? null,
                'order_id' => $data['order_id'] ?? null,
            ], fn ($v) => $v !== null && $v !== ''),
        ]))->afterResponse();
    }

    /**
     * The same shop event to the TikTok Events API (TikTok keeps one of the browser + server pair).
     * Page views are left to the browser pixel.
     *
     * @param  array<string, mixed>  $data
     */
    private function mirrorTikTok(string $name, array $data, string $eventId): void
    {
        $tiktokName = Tracking::EVENTS[$name][2] ?? null;
        if ($tiktokName === null || ! Tracking::serverEnabled('tiktok') || ! settings('tracking.tiktok_events_all', true)) {
            return;
        }
        $items = array_values(array_filter((array) ($data['items'] ?? []), 'is_array'));
        $get = request()->isMethod('GET');

        SendTikTokEvent::dispatch([
            'event' => $tiktokName,
            'event_time' => now()->timestamp,
            'event_id' => $eventId,
            'user' => GoogleUserData::forTikTok(),
            'page' => array_filter([
                'url' => mb_substr($get ? request()->fullUrl() : (string) request()->headers->get('referer', url('/')), 0, 1000),
                'referrer' => $get ? (mb_substr((string) request()->headers->get('referer'), 0, 1000) ?: null) : null,
            ]),
            'properties' => array_filter([
                'currency' => \App\Domain\Support\Money::currency(),
                'value' => isset($data['value']) ? round((float) $data['value'], 2) : null,
                'content_type' => $items !== [] ? 'product' : null,
                'contents' => $items !== [] ? array_map(fn ($i) => array_filter(['content_id' => (string) ($i['id'] ?? ''), 'content_name' => $i['name'] ?? null, 'quantity' => (int) ($i['quantity'] ?? 1), 'price' => $i['price'] ?? null], fn ($v) => $v !== null), $items) : null,
                'query' => $data['search_term'] ?? null,
                'description' => $data['category'] ?? $data['method'] ?? null,
            ], fn ($v) => $v !== null && $v !== ''),
        ])->afterResponse();
    }

    private function queue(string $platform, string $name, string $eventId, Order $order, array $payload): void
    {
        $consented = (bool) ($order->tracking_context['consent'] ?? true);
        $status = ! Tracking::live() ? 'skipped' : (! $consented ? 'skipped' : 'pending');

        try {
            $event = (new TrackingEvent)->forceFill([
                'platform' => $platform,
                'event_name' => $name,
                'event_id' => $eventId,
                'order_id' => $order->id,
                'payload' => $payload,
                'status' => $status,
                'error' => ! Tracking::live() ? 'Demo mode: not sent' : (! $consented ? 'No tracking consent' : null),
            ]);
            $event->save();
        } catch (UniqueConstraintViolationException) {
            return; // already queued for this order (e.g. event fired twice)
        }

        if ($status === 'pending') {
            SendTrackingEvent::dispatch($event->id)->afterCommit();
        }
    }

    // ---- Meta Conversions API ------------------------------------------------

    private function metaPurchase(Order $order, string $eventId): array
    {
        $item = fn ($i) => Tracking::itemId($i->product_id, $i->product_variant_id, $i->sku);

        return $this->metaPayload([
            'event_name' => 'Purchase',
            // When the shopper ordered (Meta accepts up to 7 days back), also for a later "confirmed" trigger.
            'event_time' => max(($order->placed_at ?? now())->timestamp, now()->subDays(6)->timestamp),
            'event_id' => $eventId,
            'action_source' => 'website',
            'event_source_url' => route('orders.thanks', ['order' => $order->order_number]),
            'user_data' => MetaUserData::forOrder($order),
            'custom_data' => array_filter([
                'currency' => \App\Domain\Support\Money::currency(),
                'value' => round($order->total / 100, 2),
                'order_id' => $order->order_number,
                'content_type' => 'product',
                'content_ids' => $order->items->map($item)->values()->all(),
                'contents' => $order->items->map(fn ($i) => ['id' => $item($i), 'quantity' => $i->quantity, 'item_price' => round($i->unit_price / 100, 2), 'title' => $i->name.($i->variant_title ? ' ('.$i->variant_title.')' : ''), 'delivery_category' => 'home_delivery'])->values()->all(),
                'content_name' => $order->items->count() === 1 ? $order->items->first()->name : null,
                'num_items' => (int) $order->items->sum('quantity'),
                'delivery_category' => 'home_delivery',
            ], fn ($v) => $v !== null),
            // First order with this shop or a returning customer (helps "new customer" ad goals).
            'customer_segmentation' => $order->customer && $order->customer->orders_count > 1 ? 'existing_customer_to_business' : 'new_customer_to_business',
        ]);
    }

    /**
     * @param  array<string, mixed>  $event
     * @return array<string, mixed>
     */
    private function metaPayload(array $event): array
    {
        $payload = ['data' => [$event]];
        if ($code = settings('tracking.meta_test_code')) {
            $payload['test_event_code'] = $code;
        }

        return $payload;
    }

    // ---- GA4 Measurement Protocol --------------------------------------------

    private function ga4Event(Order $order, string $name, ?int $refundAmount = null): array
    {
        $ctx = (array) $order->tracking_context;
        // _ga cookie "GA1.1.123456.1700000000" → client id "123456.1700000000"
        $clientId = isset($ctx['ga']) && preg_match('/^GA\d\.\d\.(\d+\.\d+)$/', (string) $ctx['ga'], $m) ? $m[1] : 'hs.'.$order->id;

        // A purchase carries the shopper's session, time, IP and browser, so GA4 puts it in the visit
        // it belongs to (source / campaign). Not for refunds: those happen later, from staff.
        $isPurchase = $name === 'purchase';
        $placedAt = $order->placed_at ?? now();

        return array_filter([
            'client_id' => $clientId,
            'user_id' => (string) $order->customer_id,
            // GA4 accepts times up to 72 hours back (an order confirmed by staff the next day).
            'timestamp_micros' => $isPurchase && $placedAt->gt(now()->subHours(70)) ? $placedAt->getTimestamp() * 1000000 : null,
            'ip_override' => $isPurchase ? ($ctx['ip'] ?? null) : null,
            'user_agent' => $isPurchase ? ($ctx['user_agent'] ?? null) : null,
        ], fn ($v) => $v !== null) + [
            'consent' => ['ad_user_data' => 'GRANTED', 'ad_personalization' => 'GRANTED'],
            'events' => [[
                'name' => $name,
                'params' => array_filter([
                    'session_id' => $isPurchase && isset($ctx['ga_session']) && preg_match('/^\d{6,12}$/', (string) $ctx['ga_session']) ? (string) $ctx['ga_session'] : null,
                    'currency' => \App\Domain\Support\Money::currency(),
                    'value' => round(($refundAmount ?? $order->total) / 100, 2),
                    'transaction_id' => $order->order_number,
                    'shipping' => $name === 'purchase' ? round($order->delivery_charge / 100, 2) : null,
                    'coupon' => $order->coupon_code,
                    'engagement_time_msec' => 1,
                    'items' => $order->items->map(fn ($i) => [
                        'item_id' => Tracking::itemId($i->product_id, $i->product_variant_id, $i->sku),
                        'item_name' => $i->name,
                        'item_variant' => $i->variant_title,
                        'price' => round($i->unit_price / 100, 2),
                        'quantity' => $i->quantity,
                    ])->values()->all(),
                ], fn ($v) => $v !== null),
            ]],
        ];
    }

    // ---- TikTok Events API ----------------------------------------------------

    private function tiktokPurchase(Order $order, string $eventId): array
    {
        $ctx = (array) $order->tracking_context;
        $phone = Tracking::metaPhone($order->shipping_phone);

        $payload = [
            'event_source' => 'web',
            'event_source_id' => (string) settings('tracking.tiktok_pixel_id'),
            'data' => [[
                'event' => (string) settings('tracking.tiktok_purchase_event', 'Purchase'),
                // When the shopper ordered, also for a Purchase that waits for confirmation (kept within a few days).
                'event_time' => max(($order->placed_at ?? now())->timestamp, now()->subDays(6)->timestamp),
                'event_id' => $eventId,
                'user' => array_filter([
                    // E.164 with "+" (TikTok's exact rule is UNVERIFIED — docs/research/tracking.md)
                    'phone' => $phone ? hash('sha256', '+'.$phone) : null,
                    'email' => Tracking::hash($order->customer_email),
                    'external_id' => Tracking::hash((string) $order->customer_id),
                    'ttp' => $ctx['ttp'] ?? null,
                    'ttclid' => $ctx['utm']['ttclid'] ?? null,
                    'ip' => $ctx['ip'] ?? null,
                    'user_agent' => $ctx['user_agent'] ?? null,
                ]),
                'page' => ['url' => route('orders.thanks', ['order' => $order->order_number])],
                'properties' => [
                    'currency' => \App\Domain\Support\Money::currency(),
                    'value' => round($order->total / 100, 2),
                    'order_id' => $order->order_number,
                    'content_type' => 'product',
                    'contents' => $order->items->map(fn ($i) => ['content_id' => Tracking::itemId($i->product_id, $i->product_variant_id, $i->sku), 'content_name' => $i->name, 'quantity' => $i->quantity, 'price' => round($i->unit_price / 100, 2)])->values()->all(),
                ],
            ]],
        ];
        if ($code = settings('tracking.tiktok_test_code')) {
            $payload['test_event_code'] = $code;
        }

        return $payload;
    }
}
