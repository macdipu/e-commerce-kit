<?php

namespace App\Domain\Tracking\Jobs;

use App\Domain\Tracking\Tracking;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Sends one shop event (ViewContent, AddToCart, …) to the Meta Conversions API right after the
 * page has been sent to the shopper (dispatch()->afterResponse()), so the shopper never waits and
 * no queue row is written per page. The browser pixel sends the same event with the same event id,
 * and Meta keeps one of them. A failure is only logged: these events are not worth retrying.
 */
class SendMetaEvent
{
    use Dispatchable;

    /** @param  array<string, mixed>  $event  one entry of Meta's "data" list */
    public function __construct(public array $event) {}

    public function handle(): void
    {
        if (! Tracking::live() || ! Tracking::serverEnabled('meta')) {
            return;
        }
        $payload = ['data' => [$this->event], 'access_token' => settings('tracking.meta_capi_token')];
        if ($code = settings('tracking.meta_test_code')) {
            $payload['test_event_code'] = $code;
        }
        try {
            $response = Http::asJson()->timeout(8)->post(
                'https://graph.facebook.com/'.settings('tracking.meta_api_version', 'v27.0').'/'.settings('tracking.meta_pixel_id').'/events',
                $payload,
            );
            if (! $response->successful()) {
                Log::warning('Meta event not accepted', ['event' => $this->event['event_name'] ?? '?', 'http' => $response->status(), 'error' => mb_substr(json_encode($response->json('error')) ?: '', 0, 300)]);
            }
        } catch (\Throwable $e) {
            Log::warning('Meta event not sent', ['event' => $this->event['event_name'] ?? '?', 'error' => $e::class]);
        }
    }
}
