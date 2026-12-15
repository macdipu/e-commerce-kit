<?php

namespace App\Http\Middleware;

use App\Domain\Tracking\Tracking;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * First-party cookies that let Meta match visitors (only with the Meta pixel on, live, with consent):
 *  - _fbc: set by the server when a Facebook ad click (?fbclid=) arrives, as Meta recommends
 *    ("fb.1.{ms}.{fbclid}", 90 days), so it exists before any script runs and survives ad blockers;
 *  - _fbp: created when missing, and the pixel's own value is re-sent once a session as a server
 *    cookie, which Safari keeps much longer than cookies made by scripts;
 *  - hs_uid: this browser's random id, sent hashed as an extra external_id.
 * Values set here are also put on the request, so this same page already uses them.
 */
class TrackingCookies
{
    private const DAYS_90 = 60 * 24 * 90;

    public function handle(Request $request, Closure $next): Response
    {
        $set = [];
        $applies = $request->isMethod('GET') && ! $request->ajax() && ! $request->is('admin', 'admin/*', 'livewire/*')
            && Tracking::live() && Tracking::enabled('meta') && Tracking::consentGranted() && ! Tracking::isBot();

        if ($applies) {
            $now = now()->getTimestampMs();

            $clid = $request->query('fbclid');
            $fbc = Tracking::cookie('_fbc');
            if (is_string($clid) && preg_match('/^[A-Za-z0-9_\-]{10,500}$/', $clid) && ($fbc === null || ! str_ends_with($fbc, '.'.$clid))) {
                $set['_fbc'] = 'fb.1.'.$now.'.'.$clid; // the click id exactly as received (case matters)
            }

            $fbp = Tracking::cookie('_fbp');
            if ($fbp === null) {
                $set['_fbp'] = 'fb.1.'.$now.'.'.random_int(1000000000, 2147483647);
            } elseif ($request->hasSession() && ! $request->session()->get('hs_fbp_kept')) {
                $set['_fbp'] = $fbp; // same value, longer life
                $request->session()->put('hs_fbp_kept', true);
            }

            if (Tracking::visitorId() === null) {
                $set['hs_uid'] = Str::lower((string) Str::ulid());
            }

            foreach ($set as $name => $value) {
                $request->attributes->set('hs_cookie_'.$name, $value);
            }
        }

        $response = $next($request);

        foreach ($set as $name => $value) {
            // Not HttpOnly: the Meta pixel reads _fbp / _fbc in the browser.
            $response->headers->setCookie(Cookie::create($name, $value, now()->addMinutes($name === 'hs_uid' ? self::DAYS_90 * 8 : self::DAYS_90),
                '/', null, $request->isSecure(), false, true, Cookie::SAMESITE_LAX));
        }

        return $response;
    }
}
