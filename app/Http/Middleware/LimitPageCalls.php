<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Buttons and forms on shop pages (add to cart, quantity, checkout fields) all go through one address.
 * The important ones have their own, stricter limits; this is the ceiling for everything together, so a
 * script cannot keep the server busy or fill it with empty carts. It is high on purpose: many
 * Bangladeshi mobile users share one internet address. Signed-in staff are not counted.
 */
class LimitPageCalls
{
    public const PER_MINUTE = 600;

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('POST') && $request->route()?->getName() !== null
            && str_ends_with($request->route()->getName(), 'livewire.update')
            && ! $request->user() instanceof User
            && RateLimiter::hit('livewire-calls:'.$request->ip(), 60) > self::PER_MINUTE) {
            abort(429);
        }

        return $next($request);
    }
}
