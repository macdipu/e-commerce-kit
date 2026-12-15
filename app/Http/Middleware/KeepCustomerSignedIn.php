<?php

namespace App\Http\Middleware;

use App\Domain\Customers\CustomerSecurity;
use App\Domain\Customers\Models\Customer;
use Closure;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shoppers stay signed in: once a day, while they keep visiting, their "remember me" cookie is
 * renewed for another 400 days (the longest a browser keeps a cookie). Only signing out, or
 * not visiting for 400 days, ends it. Staff sign-ins are not affected.
 *
 * A browser that was signed out from somewhere else (new password, "sign out other devices",
 * number change, staff action) is signed out here on its next visit (CustomerSecurity).
 */
class KeepCustomerSignedIn
{
    public const SESSION_KEY = 'customer_remember_renewed';

    public function handle(Request $request, Closure $next): Response
    {
        $this->dropSignedOutBrowser($request);

        $response = $next($request);

        $guard = auth('customer');
        if (! $guard instanceof SessionGuard || ! $request->hasSession() || ! $guard->check()) {
            return $response;
        }
        $today = now()->toDateString();
        if ($request->session()->get(self::SESSION_KEY) === $today) {
            return $response;
        }
        /** @var Customer $customer */
        $customer = $guard->user();
        if ($token = $customer->getRememberToken()) {
            $guard->getCookieJar()->queue($guard->getCookieJar()->make(
                $guard->getRecallerName(),
                $customer->getAuthIdentifier().'|'.$token.'|'.$guard->hashPasswordForCookie($customer->getAuthPassword()),
                (int) config('auth.guards.customer.remember', 576000),
            ));
            $request->session()->put(self::SESSION_KEY, $today);
        }

        return $response;
    }

    private function dropSignedOutBrowser(Request $request): void
    {
        $guard = auth('customer');
        if (! $guard instanceof SessionGuard || ! $request->hasSession() || ! $guard->check()) {
            return;
        }
        /** @var Customer $customer */
        $customer = $guard->user();
        $security = app(CustomerSecurity::class);
        if ($security->isStale($customer)) {
            $guard->logoutCurrentDevice();
            $request->session()->forget([CustomerSecurity::SESSION_KEY, self::SESSION_KEY]);

            return;
        }
        // Signed in before this check existed, or straight from a "remember me" cookie: note it now.
        if (! $request->session()->has(CustomerSecurity::SESSION_KEY)) {
            $security->stamp($customer);
        }
    }
}
