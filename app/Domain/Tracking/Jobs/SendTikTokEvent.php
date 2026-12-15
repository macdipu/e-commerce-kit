<?php

namespace App\Domain\Tracking\Jobs;

use App\Domain\Tracking\Tracking;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Sends one shop event (ViewContent, AddToCart, InitiateCheckout, Search…) to the TikTok Events
 * API right after the page has been sent to the shopper (dispatch()->afterResponse()), so the
 * shopper never waits. The browser pixel sends the same event with the same event id and TikTok
 * keeps one. A failure is only logged: these events are not worth retrying. (Purchase has its
 * own saved, retried path: SendTrackingEvent.)
 */
class SendTikTokEvent
{
    use Dispatchable;

    /** @param  array<string, mixed>  $event  one entry of TikTok's "data" list */
    public function __construct(public array $event) {}

    public function handle(): void
    {
        if (! Tracking::live() || ! Tracking::serverEnabled('tiktok')) {
            return;
        }
        $payload = ['event_source' => 'web', 'event_source_id' => (string) settings('tracking.tiktok_pixel_id'), 'data' => [$this->event]];
        if ($code = settings('tracking.tiktok_test_code')) {
            $payload['test_event_code'] = $code;
        }
        try {
            $response = Http::asJson()->timeout(8)->withHeaders(['Access-Token' => (string) settings('tracking.tiktok_access_token')])
                ->post('https://business-api.tiktok.com/open_api/v1.3/event/track/', $payload);
            // TikTok answers HTTP 200 with a non-zero "code" on errors.
            if (! $response->successful() || (int) $response->json('code', 0) !== 0) {
                Log::warning('TikTok event not accepted', ['event' => $this->event['event'] ?? '?', 'http' => $response->status(), 'message' => mb_substr((string) $response->json('message'), 0, 300)]);
            }
        } catch (\Throwable $e) {
            Log::warning('TikTok event not sent', ['event' => $this->event['event'] ?? '?', 'error' => $e::class]);
        }
    }
}
