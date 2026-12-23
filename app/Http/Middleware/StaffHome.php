<?php

namespace App\Http\Middleware;

use App\Domain\Access\Permission as P;
use App\Domain\ShopTypes\Modules;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Cooks and delivery staff without the dashboard land on their own page after signing in. */
class StaffHome
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && ! $user->can(P::ViewDashboard->value)) {
            foreach ([[P::UseKitchen, 'restaurant', 'admin.kitchen'], [P::DeliverOrders, 'riders', 'admin.my-deliveries']] as [$permission, $module, $route]) {
                if ($user->can($permission->value) && Modules::on($module)) {
                    return redirect()->route($route);
                }
            }
        }
        abort_unless((bool) $user?->can(P::ViewDashboard->value), 403);

        return $next($request);
    }
}
