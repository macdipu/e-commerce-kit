<?php

namespace App\Http\Middleware;

use App\Domain\Settings\PublicDemo;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Public demo: refuses the account routes (password, email, two-step) so a visitor
 * cannot lock the shared demo login. Does nothing on a normal shop.
 */
class PublicDemoLock
{
    public function handle(Request $request, Closure $next): Response
    {
        if (PublicDemo::blocksRoute($request->route()?->getName())) {
            return $request->expectsJson()
                ? response()->json(['message' => PublicDemo::MESSAGE], 403)
                : back()->withErrors(['demo' => PublicDemo::MESSAGE]);
        }

        return $next($request);
    }
}
