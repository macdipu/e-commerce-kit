<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Staff "Forgot password": one connection may ask for a few reset links only. Past the limit the
 * visitor gets the usual "link sent" answer and nothing is sent, so the form can neither flood a
 * mailbox nor be used to find out which e-mail addresses belong to staff.
 */
class LimitPasswordResetLinks
{
    private const MAX_REQUESTS = 5;

    private const WINDOW_SECONDS = 600;

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('post') || ! $request->routeIs('password.email')) {
            return $next($request);
        }

        $key = 'staff-reset-link:'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, self::MAX_REQUESTS)) {
            return $request->wantsJson()
                ? response()->json(['message' => __(Password::RESET_LINK_SENT)])
                : back()->with('status', __(Password::RESET_LINK_SENT));
        }
        RateLimiter::hit($key, self::WINDOW_SECONDS);

        return $next($request);
    }
}
