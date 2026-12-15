<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Baseline security headers, including HSTS on HTTPS requests.
 *
 * Content-Security-Policy (docs/DECISIONS.md D-041): the structural rules are
 * always enforced (no <base> hijacking, no plugins, no framing by other sites,
 * forms only to this site or HTTPS gateways). A script allow-list is not used:
 * Google Tag Manager loads whatever tags the owner adds, and Livewire/Alpine
 * need eval, so such a list would break shops or give false confidence.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');
        $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin-allow-popups');
        // Browsers that visited once over HTTPS never fall back to plain HTTP (stops login phishing on public Wi-Fi).
        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }
        $csp = "base-uri 'self'; object-src 'none'; frame-ancestors 'self'; form-action 'self' https:";
        if ($request->isSecure()) {
            $csp .= '; upgrade-insecure-requests';
        }
        if (! $response->headers->has('Content-Security-Policy')) {
            $response->headers->set('Content-Security-Policy', $csp);
        }

        if ($request->is(config('hellosquare.admin_path'), config('hellosquare.admin_path').'/*')) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }
}
