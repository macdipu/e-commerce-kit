<?php

namespace App\Http\Middleware;

use App\Domain\ShopTypes\Modules;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Pages of a part that is switched off do not exist: "module:size-charts". */
class RequireModule
{
    public function handle(Request $request, Closure $next, string $module): Response
    {
        abort_unless(Modules::on($module), 404);

        return $next($request);
    }
}
