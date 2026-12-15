<?php

namespace App\Domain\Reports;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Store visitor numbers for the dashboard: one row per visitor per day in
 * store_visits (random id from a one-day cookie; no personal data).
 *
 *  - Pages: counted by the CountStoreVisit middleware on every storefront page.
 *  - Clicks and seconds on the page: sent by the shop's JavaScript when a page is
 *    hidden or closed (route visit.beat), capped per report.
 *  - Source: "ads" when the visitor arrived from an ad link that day (ad click ids or
 *    a paid utm_medium), otherwise "organic" (search, social posts, links, typed in).
 */
class StoreVisits
{
    public const COOKIE = 'hs_vid';

    /** Most one report may add (a page left open in a tab for hours is not "time spent"). */
    public const MAX_SECONDS = 1800;

    public const MAX_CLICKS = 300;

    /** Click ids that only paid ads add to links. fbclid is not here: Facebook adds it to every link, posts too. */
    private const AD_CLICK_IDS = ['gclid', 'gbraid', 'wbraid', 'msclkid', 'ttclid', 'dclid'];

    /** utm_medium words that mean a paid ad ("cpc", "paid_social", "facebook-ads", "boosted"...). */
    private const PAID_MEDIUM = '/\\b(cpc|ppc|cpm|cpv|paid|paidsocial|ads?|display|sponsored|boost|boosted)\\b/i';

    public static function isFromAds(Request $request): bool
    {
        return self::isPaid($request->query());
    }

    /**
     * Same rule for saved link values (an order's tracking_context['utm']): ad click ids or a paid utm_medium.
     *
     * @param  array<string, mixed>  $params
     */
    public static function isPaid(array $params): bool
    {
        foreach (self::AD_CLICK_IDS as $key) {
            if (is_string($params[$key] ?? null) && $params[$key] !== '') {
                return true;
            }
        }
        $medium = $params['utm_medium'] ?? null;

        return is_string($medium) && preg_match(self::PAID_MEDIUM, (string) preg_replace('/[-_+.]+/', ' ', $medium)) === 1;
    }

    /** Today's visitor id from the cookie ("2026-12-14.<32 hex>"), or null. */
    public static function visitorId(Request $request): ?string
    {
        $value = $request->cookie(self::COOKIE);
        if (! is_string($value) || ! preg_match('/^(\d{4}-\d{2}-\d{2})\.([a-f0-9]{32})$/', $value, $m)) {
            return null;
        }

        return $m[1] === now()->toDateString() ? $m[2] : null;
    }

    public static function newVisitorId(): string
    {
        return bin2hex(random_bytes(16));
    }

    public static function cookieValue(string $visitor): string
    {
        return now()->toDateString().'.'.$visitor;
    }

    /** One storefront page opened. A visit that ever came from an ad stays "ads" for the day. */
    public static function page(string $visitor, bool $fromAds): void
    {
        $update = ['pages' => DB::raw('pages + 1')];
        if ($fromAds) {
            $update['source'] = 'ads';
        }

        DB::table('store_visits')->upsert(
            [['day' => now()->toDateString(), 'visitor' => $visitor, 'source' => $fromAds ? 'ads' : 'organic', 'pages' => 1]],
            ['day', 'visitor'],
            $update,
        );
    }

    /** Clicks and seconds from the browser, capped; only adds to today's existing row. */
    public static function activity(string $visitor, int $clicks, int $seconds): void
    {
        $clicks = max(0, min(self::MAX_CLICKS, $clicks));
        $seconds = max(0, min(self::MAX_SECONDS, $seconds));
        if ($clicks === 0 && $seconds === 0) {
            return;
        }

        DB::table('store_visits')->where('day', now()->toDateString())->where('visitor', $visitor)->update([
            'clicks' => DB::raw('clicks + '.$clicks),
            'seconds' => DB::raw('seconds + '.$seconds),
        ]);
    }
}
