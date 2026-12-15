<?php

namespace App\Domain\Tracking;

/**
 * The visitor's Google Analytics session, read from the "_ga_<stream>" cookie, so a Purchase
 * sent from the server lands in the same session as the visit (and keeps its ad or campaign).
 * Without it GA4 shows server purchases as "(not set)" / unassigned.
 *
 * Cookie formats (Google does not document them; both are in use):
 *   GS1.1.1700000000.3.1.1700000900.0.0.0        → session id is the 3rd part
 *   GS2.1.s1700000000$o3$g1$t1700000900$j60$l0$h0 → the part that starts with "s"
 */
final class Ga4Session
{
    /** Cookie name for a measurement ID: G-ABC1234 → _ga_ABC1234. */
    public static function cookieName(?string $measurementId): ?string
    {
        return is_string($measurementId) && preg_match('/^G-([A-Z0-9]{4,15})$/', $measurementId, $m) ? '_ga_'.$m[1] : null;
    }

    /** Session id from a cookie value, or null when it is not a GA4 session cookie. */
    public static function id(?string $cookie): ?string
    {
        $cookie = (string) $cookie;
        if (preg_match('/^GS1\.\d+\.(\d{6,12})\./', $cookie, $m)) {
            return $m[1];
        }
        if (preg_match('/^GS2\.\d+\.(.+)$/', $cookie, $m)) {
            foreach (explode('$', $m[1]) as $part) {
                if (preg_match('/^s(\d{6,12})$/', $part, $s)) {
                    return $s[1];
                }
            }
        }

        return null;
    }

    /**
     * This request's GA4 session id. The cookie's name depends on the owner's measurement ID, so it
     * cannot be on the fixed list of unencrypted cookies: it is read from the raw Cookie header.
     */
    public static function current(): ?string
    {
        $name = self::cookieName((string) settings('tracking.ga4_measurement_id'));
        if ($name === null) {
            return null;
        }
        foreach (explode(';', (string) request()->headers->get('cookie', '')) as $pair) {
            [$key, $value] = array_pad(explode('=', trim($pair), 2), 2, '');
            if ($key === $name && strlen($value) <= 200) {
                return self::id(rawurldecode($value));
            }
        }

        return null;
    }
}
