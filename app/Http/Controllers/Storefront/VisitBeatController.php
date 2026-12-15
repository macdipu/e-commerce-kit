<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Reports\StoreVisits;
use App\Http\Controllers\Controller;
use App\Http\Middleware\CountStoreVisit;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Clicks and seconds on a shop page, sent by the browser (navigator.sendBeacon) when
 * the page is hidden or closed. Adds only to today's row of the visitor in the
 * cookie (no row, no cookie: nothing happens); numbers are capped and rate limited.
 * Answers 204 whatever happens: it is a counter, never an error page.
 */
class VisitBeatController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $visitor = StoreVisits::visitorId($request);
        if ($visitor !== null && ! CountStoreVisit::isBot($request->userAgent())) {
            try {
                StoreVisits::activity($visitor, (int) $request->integer('c'), (int) $request->integer('s'));
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return response()->noContent();
    }
}
