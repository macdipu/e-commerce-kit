<?php

namespace App\Http\Middleware;

use App\Domain\Cart\CartService;
use App\Domain\CustomerApi\ApiRefusal;
use App\Domain\Customers\Models\Customer;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Every request of a customer app (/api/v1): is the API switched on, is the shop open, who is asking
 * (bearer token) and which cart they have (X-Cart-Token). Cookies are never looked at.
 */
class CustomerApiDoor
{
    /** Still work while the shop is closed, like the same pages on the website (ShopClosed). */
    private const OPEN = ['api.v1.shop', 'api.v1.auth.*', 'api.v1.me.*', 'api.v1.orders.*'];

    public static function enabled(): bool
    {
        return ! config('ecom.setup') && (bool) settings('customer_api.enabled', false);
    }

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(self::enabled(), 404);
        if (! settings('shop.open', true) && ! $request->routeIs(...self::OPEN)) {
            throw new ApiRefusal(503, 'shop_closed', trim((string) settings('shop.closed_message', '')) ?: __('Coming soon'));
        }

        if ($request->bearerToken() !== null) {
            $customer = Auth::guard('sanctum')->user();
            if (! $customer instanceof Customer) {
                throw new ApiRefusal(401, 'signed_out', __('Please sign in again.'));
            }
            // Prices, cart and checkout ask CustomerAccounts::current(), which reads this guard.
            Auth::guard('customer')->setUser($customer);
        }
        app(CartService::class)->useToken($request->header('X-Cart-Token'));

        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }
}
