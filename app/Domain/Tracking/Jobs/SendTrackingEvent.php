<?php

namespace App\Domain\Tracking\Jobs;

use App\Domain\Tracking\Models\TrackingEvent;
use App\Domain\Tracking\Tracking;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Http;

/**
 * Sends one outbox event. Retries network/5xx errors with backoff; 4xx errors
 * (bad token, bad payload) are recorded and not retried. Meta rejects events
 * older than 7 days, so retries stop well before that.
 */
class SendTrackingEvent implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 5;

    public function __construct(public int $eventId) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300, 1800, 7200];
    }

    public function handle(): void
    {
        $event = TrackingEvent::query()->find($this->eventId);
        if (! $event || ! in_array($event->status, ['pending', 'failed'], true) || ! Tracking::live()) {
            return;
        }

        $event->attempts++;
        try {
            $response = match ($event->platform) {
                'meta' => Http::asJson()->timeout(15)->post(
                    'https://graph.facebook.com/'.settings('tracking.meta_api_version', 'v27.0').'/'.settings('tracking.meta_pixel_id').'/events',
                    $event->payload + ['access_token' => settings('tracking.meta_capi_token')],
                ),
                'ga4' => Http::asJson()->timeout(15)->post(
                    'https://www.google-analytics.com/mp/collect?'.http_build_query([
                        'measurement_id' => settings('tracking.ga4_measurement_id'),
                        'api_secret' => settings('tracking.ga4_api_secret'),
                    ]),
                    $event->payload,
                ),
                'tiktok' => Http::asJson()->timeout(15)->withHeaders(['Access-Token' => (string) settings('tracking.tiktok_access_token')])
                    ->post('https://business-api.tiktok.com/open_api/v1.3/event/track/', $event->payload),
                default => null,
            };
        } catch (ConnectionException) {
            $event->forceFill(['status' => 'failed', 'error' => 'Network error'])->save();
            $this->release($this->backoff()[min($this->attempts() - 1, 3)]);

            return;
        }

        if ($response === null) {
            $event->forceFill(['status' => 'failed', 'error' => 'Unknown platform'])->save();

            return;
        }

        $body = (array) $response->json();
        // TikTok answers HTTP 200 with a non-zero "code" on errors.
        $ok = $response->successful() && ($event->platform !== 'tiktok' || (int) ($body['code'] ?? 0) === 0);

        $event->forceFill([
            'status' => $ok ? 'sent' : 'failed',
            'response' => array_intersect_key($body, array_flip(['events_received', 'fbtrace_id', 'code', 'message', 'error', 'validationMessages'])) ?: ['http' => $response->status()],
            'error' => $ok ? null : mb_substr('HTTP '.$response->status().' '.json_encode($body['error'] ?? $body['message'] ?? ''), 0, 250),
            'sent_at' => $ok ? now() : null,
        ])->save();

        if (! $ok && $response->serverError()) {
            $this->release($this->backoff()[min($this->attempts() - 1, 3)]);
        }
    }
}
