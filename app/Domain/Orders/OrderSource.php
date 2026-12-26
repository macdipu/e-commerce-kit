<?php

namespace App\Domain\Orders;

use App\Domain\Orders\Models\Order;
use App\Domain\Reports\StoreVisits;

/**
 * Where an order came from, for the orders list: a platform (its logo) and how it came
 * (paid ad, organic, or entered by staff). Built only from what the order already saved:
 * its source, the link values kept at checkout (utm_*, ad click ids) and who created it.
 */
class OrderSource
{
    /** utm_source words → platform. */
    private const PLATFORMS = [
        'facebook' => 'facebook', 'fb' => 'facebook', 'meta' => 'facebook', 'messenger' => 'facebook',
        'instagram' => 'instagram', 'ig' => 'instagram',
        'google' => 'google', 'youtube' => 'youtube', 'yt' => 'youtube',
        'tiktok' => 'tiktok', 'whatsapp' => 'whatsapp', 'wa' => 'whatsapp',
    ];

    public const LABELS = [
        'facebook' => 'Facebook', 'instagram' => 'Instagram', 'google' => 'Google', 'youtube' => 'YouTube',
        'tiktok' => 'TikTok', 'whatsapp' => 'WhatsApp', 'staff' => 'Staff', 'counter' => 'Counter', 'landing' => 'Landing page', 'web' => 'Website', 'agent' => 'AI agent', 'app' => 'Mobile app',
    ];

    /**
     * key: facebook, instagram, google, youtube, tiktok, whatsapp, staff, counter, agent, app, landing or web.
     * kind: Paid, Organic, Staff, Phone order, Counter sale or AI agent.
     *
     * @return array{key: string, label: string, kind: string, title: string}
     */
    public static function of(Order $order, ?string $creatorName = null): array
    {
        if ($order->isCounterSale()) {
            $label = $creatorName ? 'Sold by '.$creatorName : 'Sold at the counter';

            return ['key' => 'counter', 'label' => $label, 'kind' => 'Counter sale', 'title' => 'Counter sale · '.$label];
        }
        if (in_array($order->source, ['admin', 'phone'], true)) {
            $label = $creatorName ? 'Added by '.$creatorName : 'Added by staff';

            return ['key' => 'staff', 'label' => $label, 'kind' => $order->source === 'phone' ? 'Phone order' : 'Staff', 'title' => $label];
        }

        // Placed by an AI assistant for the shopper: through the agent ordering API / MCP, or an agent
        // browser that says who it is on the normal checkout (App\Domain\Agents\AgentDetector).
        $agent = ((array) $order->tracking_context)['agent'] ?? null;
        if ($order->source === 'agent' || is_array($agent)) {
            $name = is_array($agent) && is_string($agent['name'] ?? null) && $agent['name'] !== '' ? $agent['name'] : 'AI agent';
            $via = match (is_array($agent) ? ($agent['via'] ?? '') : '') {
                'mcp' => 'MCP connector', 'browser' => 'agent browser', default => 'ordering API'
            };
            $label = $name === 'AI agent' ? 'AI agent' : 'AI agent · '.$name;

            return ['key' => 'agent', 'label' => $label, 'kind' => 'AI agent', 'title' => $label.' · placed for the customer by an AI assistant ('.$via.')'];
        }

        $utm = (array) (((array) $order->tracking_context)['utm'] ?? []);
        $paid = StoreVisits::isPaid($utm);
        $word = strtolower(trim((string) ($utm['utm_source'] ?? '')));
        $platform = self::PLATFORMS[$word] ?? null;
        if (! $platform) {
            foreach (self::PLATFORMS as $needle => $p) {
                if (strlen($needle) > 3 && str_contains($word, $needle)) {
                    $platform = $p;
                    break;
                }
            }
        }
        $platform ??= match (true) {
            ! empty($utm['gclid']) => 'google',
            ! empty($utm['ttclid']) => 'tiktok',
            ! empty($utm['fbclid']) => 'facebook',
            default => null,
        };

        $key = $platform ?? (in_array($order->source, ['landing', 'app'], true) ? $order->source : 'web');
        $kind = $paid ? 'Paid' : 'Organic';
        $label = self::LABELS[$key].($paid && $platform ? ' ad' : '');
        $campaign = is_string($utm['utm_campaign'] ?? null) && $utm['utm_campaign'] !== '' ? ' · '.$utm['utm_campaign'] : '';

        return ['key' => $key, 'label' => $label, 'kind' => $kind, 'title' => $label.' · '.$kind.$campaign];
    }
}
