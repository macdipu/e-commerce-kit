<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Settings → Website & domain → "Shop is open" switched off: visitors get the "Coming soon" page
 * (HTTP 503, not indexed) instead of the shop. Signed-in staff still see the whole shop, and
 * everything that must keep working stays open: the admin panel and its sign-in, payment returns
 * and order pages for orders already placed, order tracking, webhooks, Livewire, robots.txt.
 */
class ShopClosed
{
    /** Paths that always work while the shop is closed. */
    private const OPEN_PATHS = [
        'livewire/*', 'pay/*', 'order/*', 'track-order', 'track-order/*', 'robots.txt', '.well-known/*',
        'up', 'setup', 'storage/*', 'build/*', 'images/*', 'webhooks/*', 'login', 'logout',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->open($request)) {
            return $next($request);
        }

        return response()->view('storefront.coming-soon', [
            'message' => trim((string) settings('shop.closed_message', '')),
        ], 503)->header('Retry-After', '3600')->header('X-Robots-Tag', 'noindex');
    }

    private function open(Request $request): bool
    {
        if (config('hellosquare.setup')) {
            return true; // web setup not finished: no settings yet
        }
        try {
            if ((bool) settings('shop.open', true)) {
                return true;
            }
        } catch (\Throwable) {
            return true; // settings table missing: never lock the shop because of it
        }
        $admin = trim((string) config('hellosquare.admin_path'), '/');
        if ($request->is($admin, $admin.'/*', ...self::OPEN_PATHS)) {
            return true;
        }

        // The owner and the team still see the shop (to set it up before opening).
        return auth('web')->check();
    }
}
