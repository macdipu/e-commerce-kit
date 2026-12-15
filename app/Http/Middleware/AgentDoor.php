<?php

namespace App\Http\Middleware;

use App\Domain\Agents\AgentShop;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The agent API and MCP endpoint answer "not found" while the owner has them off or the shop is closed. */
class AgentDoor
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(AgentShop::enabled(), 404);

        return $next($request);
    }
}
