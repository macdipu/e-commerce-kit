<?php

namespace App\Domain\Tracking;

use App\Domain\Customers\CustomerAccounts;

/**
 * What the shop knows about this visitor (signed-in shopper, or what they typed at checkout:
 * Tracking::remember()), prepared for Google and TikTok. Only SHA-256 hashes are produced here,
 * never the phone number or e-mail itself.
 *
 *  - forGoogle(): "user-provided data" for Google Ads enhanced conversions, GA4 and a server GTM
 *    container (keys sha256_email_address, sha256_phone_number, address.sha256_first_name…).
 *    Google wants the phone as +8801XXXXXXXXX before hashing (Meta wants it without the +).
 *  - forTikTok(): the "user" part of a TikTok Events API event.
 */
final class GoogleUserData
{
    /** @return array{phone?: string, email?: string, name?: string, customer_id?: int} */
    public static function known(): array
    {
        $known = (array) (request()->hasSession() ? session('hs_match', []) : []);
        $customer = rescue(fn () => app(CustomerAccounts::class)->current(), null, false);
        if ($customer) {
            $known = array_filter(['phone' => $customer->phone, 'name' => $customer->name, 'email' => $customer->email, 'customer_id' => $customer->id]) + $known;
        }

        return $known;
    }

    /** @return array<string, mixed> empty when nothing is known */
    public static function forGoogle(): array
    {
        $known = self::known();
        $phone = Tracking::metaPhone(isset($known['phone']) ? (string) $known['phone'] : null);
        [$first, $last] = MetaUserData::nameParts(isset($known['name']) ? (string) $known['name'] : null);

        $address = array_filter([
            'sha256_first_name' => Tracking::hash($first[0] ?? null),
            'sha256_last_name' => Tracking::hash($last),
        ]);

        return array_filter([
            'sha256_email_address' => Tracking::hash(isset($known['email']) ? (string) $known['email'] : null),
            'sha256_phone_number' => $phone ? hash('sha256', '+'.$phone) : null,
            'address' => $address !== [] ? $address + ['country' => 'BD'] : null,
        ]);
    }

    /**
     * Hashed details for the TikTok pixel in the browser (ttq.identify), so pixel events match too.
     *
     * @return array<string, string>
     */
    public static function forTikTokBrowser(): array
    {
        $user = self::forTikTok();

        return array_filter(['email' => $user['email'] ?? null, 'phone_number' => $user['phone'] ?? null, 'external_id' => $user['external_id'] ?? null]);
    }

    /** @return array<string, string> */
    public static function forTikTok(): array
    {
        $known = self::known();
        $phone = Tracking::metaPhone(isset($known['phone']) ? (string) $known['phone'] : null);
        $utm = (array) (request()->hasSession() ? session('utm', []) : []);

        return array_filter([
            'phone' => $phone ? hash('sha256', '+'.$phone) : null,
            'email' => Tracking::hash(isset($known['email']) ? (string) $known['email'] : null),
            'external_id' => ! empty($known['customer_id']) ? Tracking::hash((string) $known['customer_id']) : null,
            'ttp' => Tracking::cookie('_ttp'),
            'ttclid' => is_string($utm['ttclid'] ?? null) ? mb_substr($utm['ttclid'], 0, 500) : Tracking::cookie('ttclid'),
            'ip' => request()->ip(),
            'user_agent' => mb_substr((string) request()->userAgent(), 0, 400) ?: null,
        ]);
    }
}
