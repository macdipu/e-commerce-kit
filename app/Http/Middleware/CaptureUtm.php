<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Remembers ad campaign parameters (utm_*, fbclid, gclid, ttclid) from the
 * landing URL in the session, so the order can be attributed later.
 * Only runs on GET requests that carry at least one of these parameters.
 */
class CaptureUtm
{
    private const KEYS = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term', 'fbclid', 'gclid', 'gbraid', 'wbraid', 'ttclid'];

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('GET') && $request->hasAny(self::KEYS)) {
            $values = [];
            foreach (self::KEYS as $key) {
                if (is_string($value = $request->query($key)) && $value !== '') {
                    $values[$key] = Str::limit(strip_tags($value), 200, '');
                }
            }
            $values['landing_url'] = Str::limit($request->fullUrl(), 500, '');
            $values['captured_at'] = now()->toIso8601String();
            $request->session()->put('utm', $values);
        }

        return $next($request);
    }
}
