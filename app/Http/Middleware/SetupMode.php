<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * While the web setup is not finished (HELLOSQUARE_SETUP=true), every page opens the setup.
 * Livewire's own requests (the setup page's buttons) pass through.
 */
class SetupMode
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('hellosquare.setup') || $request->is('setup') || $request->is('livewire*') || $request->is('*/livewire*')) {
            return $next($request);
        }
        if ($request->isMethod('GET') || $request->isMethod('HEAD')) {
            return redirect('/setup');
        }

        abort(503, 'HelloSquare is being set up.');
    }
}
