<?php

namespace App\Domain\Tracking;

use App\Domain\Agents\AgentDetector;
use App\Domain\Cart\CartLine;
use App\Domain\Cart\CartService;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Catalog\SkuGenerator;
use App\Domain\Orders\Models\Order;
use App\Domain\Settings\AppMode;
use App\Domain\Support\Phone;
use Illuminate\Support\Carbon;

/**
 * Central tracking configuration and helpers.
 *
 * Settings ("tracking.*"): meta_pixel_id, meta_capi_token*, meta_test_code,
 * ga4_measurement_id, ga4_api_secret*, gtm_id, gads_conversion_id,
 * gads_purchase_label, tiktok_pixel_id, tiktok_access_token*, tiktok_test_code,
 * clarity_id, {platform}_enabled, consent_required, purchase_trigger (placed|confirmed),
 * meta_api_version.  (* = secret)
 *
 * DEMO mode never loads pixels or sends server events (brief §16).
 */
final class Tracking
{
    public const PLATFORMS = ['meta', 'ga4', 'gtm', 'gads', 'tiktok', 'clarity'];

    /**
     * Every shop event, with its name on each platform: [Meta, GA4 / GTM, TikTok]; null = not sent there.
     * A Meta name that is not one of Meta's standard events (META_STANDARD) is sent as a custom event.
     * The browser (hsTrack) and the server (ServerTracker) both read this one list.
     *
     * @var array<string, array{0: string|null, 1: string|null, 2: string|null}>
     */
    public const EVENTS = [
        'PageView' => ['PageView', null, null],               // GA4 and TikTok count page views themselves
        'ViewCategory' => ['ViewCategory', 'view_item_list', null],
        'Search' => ['Search', 'search', 'Search'],
        'ViewContent' => ['ViewContent', 'view_item', 'ViewContent'],
        'CustomizeProduct' => ['CustomizeProduct', null, 'CustomizeProduct'],
        'AddToWishlist' => ['AddToWishlist', 'add_to_wishlist', 'AddToWishlist'],
        'AddToCart' => ['AddToCart', 'add_to_cart', 'AddToCart'],
        'RemoveFromCart' => ['RemoveFromCart', 'remove_from_cart', null],
        'ViewCart' => ['ViewCart', 'view_cart', null],
        'InitiateCheckout' => ['InitiateCheckout', 'begin_checkout', 'InitiateCheckout'],
        'Lead' => ['Lead', 'generate_lead', 'SubmitForm'],           // a valid phone number was typed
        'AddShippingInfo' => ['AddShippingInfo', 'add_shipping_info', null],
        'AddPaymentInfo' => ['AddPaymentInfo', 'add_payment_info', 'AddPaymentInfo'],
        'OrderPlaced' => ['OrderPlaced', 'order_placed', null],      // placed, but not yet counted as a Purchase
        'Purchase' => ['Purchase', 'purchase', 'Purchase'],
        'CompleteRegistration' => ['CompleteRegistration', 'sign_up', 'CompleteRegistration'],
        'Contact' => ['Contact', 'contact', 'Contact'],
    ];

    public const META_STANDARD = ['PageView', 'Search', 'ViewContent', 'CustomizeProduct', 'AddToWishlist', 'AddToCart', 'InitiateCheckout',
        'Lead', 'AddPaymentInfo', 'Purchase', 'CompleteRegistration', 'Contact'];

    public static function live(): bool
    {
        return AppMode::isProduction();
    }

    public static function enabled(string $platform): bool
    {
        $id = match ($platform) {
            'meta' => settings('tracking.meta_pixel_id'),
            'ga4' => settings('tracking.ga4_measurement_id'),
            'gtm' => settings('tracking.gtm_id'),
            'gads' => settings('tracking.gads_conversion_id'),
            'tiktok' => settings('tracking.tiktok_pixel_id'),
            'clarity' => settings('tracking.clarity_id'),
            default => null,
        };

        return filled($id) && (bool) settings('tracking.'.$platform.'_enabled', false);
    }

    /** Server-side sending is possible for this platform (enabled + secret set). */
    public static function serverEnabled(string $platform): bool
    {
        // Only when the shop's own server is the sender (not with a server GTM container, or "off").
        return ServerMode::sendsDirect() && self::enabled($platform) && match ($platform) {
            'meta' => (bool) settings('tracking.meta_capi_enabled', true) && filled(settings('tracking.meta_capi_token')),
            'ga4' => filled(settings('tracking.ga4_api_secret')),
            'tiktok' => filled(settings('tracking.tiktok_access_token')),
            default => false,
        };
    }

    public static function anyBrowserPlatform(): bool
    {
        foreach (self::PLATFORMS as $p) {
            if (self::enabled($p)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Product id used in pixels AND in the catalog feed, so ads can match them:
     * the owner's own SKU when there is one, otherwise "P{product}" / "P{product}-V{variant}".
     * SKUs E-Commerce Kit made itself are not used, so ids already in an ad catalogue never change.
     */
    public static function itemId(?int $productId, ?int $variantId, ?string $sku): string
    {
        if (filled($sku) && ! SkuGenerator::isGenerated((string) $sku)) {
            return (string) $sku;
        }

        return 'P'.$productId.($variantId ? '-V'.$variantId : '');
    }

    public static function itemIdFor(Product $product, ?ProductVariant $variant = null): string
    {
        return self::itemId($product->id, $variant?->id, $variant->sku ?? $product->sku);
    }

    /** One item for browser events (prices in taka). */
    public static function item(string $id, string $name, int $pricePoisha, int $quantity = 1, ?string $variant = null): array
    {
        return array_filter(['id' => $id, 'name' => $name, 'price' => round($pricePoisha / 100, 2), 'quantity' => $quantity, 'variant' => $variant], fn ($v) => $v !== null);
    }

    /** Browser Purchase payload for an order. */
    public static function orderData(Order $order): array
    {
        $order->loadMissing('items');

        return [
            'value' => round($order->total / 100, 2),
            'order_id' => $order->order_number,
            'items' => $order->items->map(fn ($i) => self::item(self::itemId($i->product_id, $i->product_variant_id, $i->sku), $i->name, $i->unit_price, $i->quantity, $i->variant_title))->values()->all(),
        ];
    }

    public static function purchaseEventId(Order $order): string
    {
        return 'purchase.'.$order->order_number;
    }

    /**
     * A shop event for the browser (hsTrack) that is also sent from the server to Meta with the same id.
     * Use: $this->dispatch('hs-track', ...Tracking::shopEvent('AddToCart', [...]));
     *
     * @param  array<string, mixed>  $data
     * @return array{name: string, eventId: string, data: array<string, mixed>}
     */
    public static function shopEvent(string $name, array $data, ?string $eventId = null): array
    {
        $eventId ??= self::newEventId(match ($name) {
            'AddToCart' => 'atc', default => strtolower($name)
        });
        app(ServerTracker::class)->mirror($name, $data, $eventId);

        return ['name' => $name, 'eventId' => $eventId, 'data' => $data];
    }

    /** Are pixels on for this visitor right now (live shop, consent given, at least one platform)? */
    public static function active(): bool
    {
        return self::live() && self::consentGranted() && self::anyBrowserPlatform();
    }

    /**
     * One cart line as an event item.
     *
     * @return array<string, mixed>
     */
    public static function lineItem(CartLine $line): array
    {
        return self::item(self::itemIdFor($line->product, $line->variant), $line->name(), $line->unitPrice, $line->quantity, $line->variantTitle());
    }

    /**
     * Value and items of some cart lines, the shape every event takes.
     *
     * @param  iterable<CartLine>  $lines
     * @return array{value: float, items: list<array<string, mixed>>}
     */
    public static function linesData(iterable $lines): array
    {
        $items = [];
        $total = 0;
        foreach ($lines as $line) {
            $items[] = self::lineItem($line);
            $total += $line->total();
        }

        return ['value' => round($total / 100, 2), 'items' => $items];
    }

    /**
     * A shop event whose browser half fires on the next page (after a redirect: sign-up).
     * The server half is sent now, with the same id.
     *
     * @param  array<string, mixed>  $data
     */
    public static function nextPageEvent(string $name, array $data = []): void
    {
        if (! self::active()) {
            return;
        }
        session()->push('hs_track_next', self::shopEvent($name, $data));
    }

    /**
     * Has this event already been sent in this visit for this subject? Marks it as sent.
     * Keeps "once" events (Lead per phone number, InitiateCheckout per landing page) from repeating.
     */
    public static function firstTime(string $name, string $subject): bool
    {
        $key = 'hs_once.'.$name.'.'.substr(hash('sha256', $subject), 0, 16);
        if (session()->has($key)) {
            return false;
        }
        session()->put($key, true);

        return true;
    }

    /**
     * An event that is sent once per visit for a subject (see firstTime()), or null when it is not
     * due. The data is only worked out when the event is really sent.
     *
     * @param  callable(): array<string, mixed>  $data
     * @return array{name: string, eventId: string, data: array<string, mixed>}|null
     */
    public static function once(string $name, string $subject, callable $data): ?array
    {
        if (! self::active() || self::isBot() || ! self::firstTime($name, $subject)) {
            return null;
        }

        return self::shopEvent($name, $data());
    }

    /**
     * "RemoveFromCart" for one cart line, made before the line is removed (null when pixels are off).
     *
     * @return array{name: string, eventId: string, data: array<string, mixed>}|null
     */
    public static function removalEvent(CartService $cart, int $itemId): ?array
    {
        if (! self::active() || self::isBot()) {
            return null;
        }
        $line = $cart->lines()->first(fn (CartLine $l) => $l->itemId === $itemId);

        return $line ? self::shopEvent('RemoveFromCart', self::linesData([$line])) : null;
    }

    /** New random id for browser-only events (ViewContent, AddToCart…). */
    public static function newEventId(string $prefix): string
    {
        return $prefix.'.'.bin2hex(random_bytes(8));
    }

    /** SHA-256 of a normalised value (Meta / TikTok "user data"). */
    public static function hash(?string $value): ?string
    {
        $value = $value === null ? '' : mb_strtolower(trim($value));

        return $value === '' ? null : hash('sha256', $value);
    }

    /** Phone for Meta: country code + number, digits only (8801…). */
    public static function metaPhone(?string $phone): ?string
    {
        $n = Phone::normalize($phone);

        return $n ? Phone::toE164Digits($n) : null;
    }

    /**
     * A tracking cookie of this request: the value set on this very response first (TrackingCookies
     * middleware), then the browser's cookie. Only safe characters, never longer than 300.
     */
    public static function cookie(string $name): ?string
    {
        $value = request()->attributes->get('hs_cookie_'.$name) ?? request()->cookie($name);
        if (! is_string($value) || $value === '' || strlen($value) > 300 || ! preg_match('/^[A-Za-z0-9._\-]+$/', $value)) {
            return null;
        }

        return $value;
    }

    /** This browser's own random id (cookie hs_uid), sent hashed as a second external_id. */
    public static function visitorId(): ?string
    {
        return self::cookie('hs_uid');
    }

    /**
     * fbc built from a remembered ad click (session or order "utm"), when the _fbc cookie is missing.
     * Meta: "fb.1.{time the fbclid was first seen, ms}.{fbclid exactly as received}".
     *
     * @param  array<string, mixed>  $utm
     */
    public static function fbcFromUtm(array $utm): ?string
    {
        $clid = $utm['fbclid'] ?? null;
        if (! is_string($clid) || ! preg_match('/^[A-Za-z0-9_\-]{10,500}$/', $clid)) {
            return null;
        }
        $seen = isset($utm['captured_at']) ? rescue(fn () => Carbon::parse((string) $utm['captured_at']), null, false) : null;

        return 'fb.1.'.($seen ?? now())->getTimestampMs().'.'.$clid;
    }

    /**
     * Remember what a shopper typed (checkout, landing page order) in their own session, so later
     * events from this browser can be matched to them. Only kept server-side.
     *
     * @param  array{phone?: string|null, name?: string|null, email?: string|null, district_id?: int|null, thana_id?: int|null, customer_id?: int|null}  $details
     */
    public static function remember(array $details): void
    {
        if (! self::live() || ! self::consentGranted() || app()->runningInConsole() && ! app()->runningUnitTests()) {
            return;
        }
        $clean = array_filter([
            'phone' => Phone::normalize($details['phone'] ?? null),
            'name' => isset($details['name']) ? mb_substr(trim((string) $details['name']), 0, 120) : null,
            'email' => isset($details['email']) && filter_var($details['email'], FILTER_VALIDATE_EMAIL) ? (string) $details['email'] : null,
            'district_id' => isset($details['district_id']) ? (int) $details['district_id'] : null,
            'thana_id' => isset($details['thana_id']) ? (int) $details['thana_id'] : null,
            'customer_id' => isset($details['customer_id']) ? (int) $details['customer_id'] : null,
        ]);
        if ($clean !== []) {
            session(['hs_match' => $clean + (array) session('hs_match', [])]);
        }
    }

    /**
     * Browser details kept with an order for server-side tracking (checkout and landing pages).
     *
     * @return array<string, mixed>
     */
    public static function context(): array
    {
        return array_filter([
            'fbp' => self::cookie('_fbp'),
            'fbc' => self::cookie('_fbc') ?? self::fbcFromUtm((array) session('utm', [])),
            'ga' => self::cookie('_ga'),
            'ga_session' => Ga4Session::current(), // keeps a server-sent GA4 purchase in the visitor's session
            'agent' => AgentDetector::detect(request()), // an AI agent browser that says who it is
            'ttp' => self::cookie('_ttp'),
            'vid' => self::visitorId(),
            'utm' => session('utm'),
            'ip' => request()->ip(),
            'user_agent' => mb_substr((string) request()->userAgent(), 0, 400),
        ]);
    }

    /** Crawlers, link previews and test tools: no server events for them. */
    public static function isBot(): bool
    {
        $ua = (string) request()->userAgent();

        return $ua === '' || (bool) preg_match('/bot|crawl|spider|slurp|facebookexternalhit|facebot|preview|headless|lighthouse|pingdom|uptime|curl|wget|python|java\/|go-http|monitor/i', $ua);
    }

    /** May tracking run for this visitor (consent banner, when required)? */
    public static function consentGranted(): bool
    {
        if (! settings('tracking.consent_required', false)) {
            return true;
        }

        return request()->cookie('hs_consent') === 'granted';
    }
}
