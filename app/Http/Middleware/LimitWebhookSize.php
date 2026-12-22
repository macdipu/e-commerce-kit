<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Couriers, payment gateways and order systems send short messages (a few KB). Anything much bigger is not
 * from them, and is refused before it is read, logged or saved.
 */
class LimitWebhookSize
{
    public const MAX_BYTES = 256 * 1024;

    public function handle(Request $request, Closure $next): Response
    {
        $size = max((int) $request->header('Content-Length'), strlen($request->getContent()));
        abort_if($size > self::MAX_BYTES || $request->allFiles() !== [], 413);

        return $next($request);
    }
}
