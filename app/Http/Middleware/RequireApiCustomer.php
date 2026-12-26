<?php

namespace App\Http\Middleware;

use App\Domain\CustomerApi\ApiRefusal;
use App\Domain\Customers\CustomerAccounts;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Only for a signed-in customer (after CustomerApiDoor). */
class RequireApiCustomer
{
    public function __construct(private CustomerAccounts $accounts) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->bearerToken() === null || ! $this->accounts->current()) {
            throw new ApiRefusal(401, 'signed_out', __('Please sign in.'));
        }

        return $next($request);
    }
}
