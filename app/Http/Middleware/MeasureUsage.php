<?php

namespace App\Http\Middleware;

use App\Domain\Resources\Area;
use App\Domain\Resources\UsageMeter;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Counts what each request cost, for Admin → Resource usage. Runs after the answer was sent. */
class MeasureUsage
{
    public function __construct(private UsageMeter $meter) {}

    public function handle(Request $request, Closure $next): Response
    {
        // LARAVEL_START includes loading the code; a long-running server has an old value.
        $start = defined('LARAVEL_START') && microtime(true) - LARAVEL_START < 5 && PHP_SAPI !== 'cli' ? LARAVEL_START : null;
        $this->meter->start($start);

        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if ($request->is('up', 'addon-assets/*', '.well-known/*')) {
            return;
        }
        $bot = CountStoreVisit::isBot($request->userAgent());
        $area = Area::fromPath($this->path($request), $bot);
        $person = ! in_array($area, [Area::Admin, Area::Webhooks, Area::Bots], true);

        $this->meter->record($area, $response->getStatusCode() >= 500, $person ? $this->visitor($request) : null);
    }

    /** For a page's own calls: the page they came from. */
    private function path(Request $request): string
    {
        if ($request->hasHeader('X-Livewire')) {
            $snapshot = $request->input('components.0.snapshot');
            $path = is_string($snapshot) ? data_get(json_decode($snapshot, true), 'memo.path') : null;

            return is_string($path) ? $path : '';
        }

        return $request->path() === '/' ? '' : $request->path();
    }

    /** Same person, same code for one day; cannot be turned back into an address. */
    private function visitor(Request $request): string
    {
        return substr(hash_hmac('sha256', $request->ip().'|'.$request->userAgent().'|'.now()->toDateString(), (string) config('app.key')), 0, 16);
    }
}
