<?php

namespace App\Http\Middleware;

use App\Domain\Customers\CustomerAccounts;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Photos picked in a form are first sent to a temporary folder (config/livewire.php). Each file is small,
 * but without limits a script could send file after file until the server's disk is full. So:
 *  - only signed-in people may send a file (every form with a photo needs a sign-in anyway),
 *  - a shopper may send a few files at a time and a few dozen an hour (staff add many product photos),
 *  - nobody may send a file when the disk is almost full: the shop itself needs that space to keep working.
 */
class GuardTemporaryUploads
{
    /** Files a shopper may send in one go (a review takes 3 photos). */
    public const SHOPPER_FILES = 5;

    /** Uploads one shopper may make in an hour. */
    public const SHOPPER_HOURLY = 20;

    /** Space that always stays free for the database, orders and logs. */
    public const KEEP_FREE_BYTES = 300 * 1024 * 1024;

    public function handle(Request $request, Closure $next): Response
    {
        $staff = $request->user();
        if (! $staff instanceof User || ! $staff->maySignIn()) {
            $customer = app(CustomerAccounts::class)->current();
            abort_if($customer === null, 403);
            abort_if(count((array) $request->file('files')) > self::SHOPPER_FILES, 422);
            abort_if(RateLimiter::hit('shopper-upload:'.$customer->id, 3600) > self::SHOPPER_HOURLY, 429);
        }

        // Some hosts switch this function off: then the check is skipped.
        $free = function_exists('disk_free_space') ? @disk_free_space(storage_path()) : false;
        abort_if($free !== false && $free < self::KEEP_FREE_BYTES, 507, 'The server is almost out of space.');

        return $next($request);
    }
}
