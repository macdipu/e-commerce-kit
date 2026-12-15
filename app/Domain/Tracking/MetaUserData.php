<?php

namespace App\Domain\Tracking;

use App\Domain\Customers\CustomerAccounts;
use App\Domain\Orders\Models\Order;
use App\Domain\Shipping\Models\District;
use App\Domain\Shipping\Models\Thana;
use Illuminate\Support\Facades\DB;

/**
 * Customer details for Meta matching ("user_data"), normalised the way Meta asks
 * (docs: Conversions API → Customer information parameters) and SHA-256 hashed:
 *  - phone with the country code, digits only: 8801712345678,
 *  - names / city / division lowercase without spaces or punctuation; Bengali names stay UTF-8,
 *  - country "bd" always; external_id = our customer id and this browser's visitor id,
 *  - IP, browser, fbp and fbc are sent as they are (never hashed).
 * Bangladesh: "Md." / "Mohammad" / "Mst." start many names, while the Facebook profile may use
 * either that word or the next one as the first name, so both are sent as first-name options.
 */
final class MetaUserData
{
    /** Words that often come first in Bangladeshi names (honorifics), lowercased without dots. */
    private const PREFIXES = ['md', 'mohammad', 'mohammed', 'muhammad', 'mohd', 'mst', 'most', 'mosammat', 'mossammat', 'sheikh', 'sk', 'syed', 'sayed', 'kazi', 'mr', 'mrs', 'ms', 'miss', 'dr', 'engr', 'adv',
        'মোঃ', 'মো', 'মোহাম্মদ', 'মুহাম্মদ', 'মোসাঃ', 'মোসাম্মৎ', 'মিসেস', 'জনাব', 'ডাঃ'];

    /** Lowercase, letters and digits only (any script), as Meta wants for names, city and state. */
    public static function token(?string $value): ?string
    {
        $value = preg_replace('/[^\p{L}\p{M}\p{N}]+/u', '', mb_strtolower(trim((string) $value))) ?? '';

        return $value === '' ? null : $value;
    }

    /**
     * First-name options and last name from a full name.
     *
     * @return array{0: list<string>, 1: string|null}
     */
    public static function nameParts(?string $name): array
    {
        $words = array_values(array_filter(array_map(self::token(...), preg_split('/\s+/u', trim((string) $name)) ?: [])));
        if ($words === []) {
            return [[], null];
        }
        $first = [$words[0]];
        if (in_array($words[0], self::PREFIXES, true) && isset($words[1])) {
            $first[] = $words[1];
        }

        return [$first, count($words) > 1 ? $words[count($words) - 1] : null];
    }

    /** @return array<string, mixed> user_data for a placed order (Purchase). */
    public static function forOrder(Order $order): array
    {
        $ctx = (array) $order->tracking_context;

        return self::build([
            'phone' => $order->shipping_phone,
            'name' => $order->shipping_name,
            'email' => $order->customer_email,
            'district_id' => $order->district_id,
            'thana_id' => $order->thana_id,
            'customer_id' => $order->customer_id,
            'vid' => $ctx['vid'] ?? null,
        ]) + array_filter([
            'client_ip_address' => $ctx['ip'] ?? null,
            'client_user_agent' => $ctx['user_agent'] ?? null,
            'fbp' => $ctx['fbp'] ?? null,
            'fbc' => $ctx['fbc'] ?? Tracking::fbcFromUtm((array) ($ctx['utm'] ?? [])),
        ]);
    }

    /** @return array<string, mixed> user_data for the visitor of the current request (browser events copied to the server). */
    public static function forVisitor(): array
    {
        return self::build(self::known()) + array_filter([
            'client_ip_address' => request()->ip(),
            'client_user_agent' => mb_substr((string) request()->userAgent(), 0, 400) ?: null,
            'fbp' => Tracking::cookie('_fbp'),
            'fbc' => Tracking::cookie('_fbc') ?? Tracking::fbcFromUtm((array) session('utm', [])),
        ]);
    }

    /**
     * Hashed details for the browser pixel's advanced matching (fbq('init', id, …)).
     * Only hashes are written into the page, never the phone number itself.
     *
     * @return array<string, string>
     */
    public static function forBrowser(): array
    {
        $data = self::build(self::known());
        $out = [];
        foreach (['em', 'ph', 'fn', 'ln', 'ct', 'st', 'country', 'external_id'] as $key) {
            if (! empty($data[$key][0])) {
                $out[$key] = $data[$key][0]; // the pixel takes one value per key
            }
        }

        return $out;
    }

    /**
     * What we know about this visitor: the signed-in shopper, else what they typed at checkout
     * (remembered in their session by Tracking::remember()).
     *
     * @return array<string, mixed>
     */
    private static function known(): array
    {
        $known = (array) session('hs_match', []);
        $customer = rescue(fn () => app(CustomerAccounts::class)->current(), null, false);
        if ($customer) {
            $known = array_filter(['phone' => $customer->phone, 'name' => $customer->name, 'email' => $customer->email, 'customer_id' => $customer->id]) + $known;
        }

        return $known + ['vid' => Tracking::visitorId()];
    }

    /**
     * @param  array<string, mixed>  $p  phone, name, email, district_id, thana_id, customer_id, vid
     * @return array<string, list<string>>
     */
    private static function build(array $p): array
    {
        [$first, $last] = self::nameParts(isset($p['name']) ? (string) $p['name'] : null);
        $district = ! empty($p['district_id']) ? District::query()->find((int) $p['district_id'], ['id', 'name', 'division_id']) : null;
        $thana = ! empty($p['thana_id']) ? Thana::query()->find((int) $p['thana_id'], ['id', 'name']) : null;
        $division = $district ? DB::table('divisions')->where('id', $district->division_id)->value('name') : null;

        $hashAll = fn (array $values): array => array_values(array_unique(array_filter(array_map(Tracking::hash(...), array_filter($values)))));

        return array_filter([
            'ph' => $hashAll([Tracking::metaPhone(isset($p['phone']) ? (string) $p['phone'] : null)]),
            'em' => $hashAll([isset($p['email']) ? (string) $p['email'] : null]),
            'fn' => $hashAll($first),
            'ln' => $hashAll([$last]),
            // City: the district (Dhaka, Chattogram…) and the thana / upazila as a second option.
            'ct' => $hashAll([self::token($district?->name), self::token($thana?->name)]),
            'st' => $hashAll([self::token(is_string($division) ? $division : null)]),
            'country' => [Tracking::hash('bd')],
            'external_id' => $hashAll([
                ! empty($p['customer_id']) ? (string) $p['customer_id'] : null,
                ! empty($p['vid']) ? 'v:'.$p['vid'] : null,
            ]),
        ]);
    }
}
