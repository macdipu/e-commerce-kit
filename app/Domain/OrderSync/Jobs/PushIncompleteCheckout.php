<?php

namespace App\Domain\OrderSync\Jobs;

use App\Domain\Checkout\Models\CheckoutSession;
use App\Domain\OrderSync\Data\PushResult;
use App\Domain\OrderSync\Models\OrderSyncRecord;
use App\Domain\OrderSync\OrderSync;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

/**
 * Sends an incomplete checkout (phone typed, order not placed) as a lead, a few minutes
 * after the customer stopped typing. Skipped when the customer finished the order:
 * the real order is sent instead. Sending again only updates the same lead.
 */
class PushIncompleteCheckout implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public const WAIT_MINUTES = 5;

    public int $tries = 4;

    public function __construct(public int $recordId) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 600, 3600];
    }

    public function handle(OrderSync $sync): void
    {
        $record = OrderSyncRecord::query()->find($this->recordId);
        if (! $record || $record->status !== 'queued') {
            return;
        }
        $session = CheckoutSession::query()->find($record->subject_id);
        $driver = $sync->driver($record->provider);
        // Wait while the customer is still typing (each change pushes the send back).
        $canWait = $this->job && $this->job->getConnectionName() !== 'sync';
        if ($canWait && $session && $session->status === 'started' && $session->updated_at->gt(now()->subMinutes(self::WAIT_MINUTES - 1))) {
            self::dispatch($record->id)->delay(now()->addMinutes(2)); // a fresh job, so waiting uses no retry

            return;
        }
        if (! $session || $session->status !== 'started' || $session->order_id || ! $driver || ! $sync->sendsIncompleteCheckouts()) {
            $record->forceFill(['status' => 'skipped', 'last_error' => null])->save();

            return;
        }

        $record->increment('attempts');
        try {
            $result = $driver->pushIncompleteCheckout($session);
        } catch (Throwable $e) {
            $result = PushResult::retryLater('Could not send: '.$e->getMessage());
        }

        if ($result->ok) {
            $record->forceFill(['status' => 'sent', 'remote_id' => $result->remoteId, 'remote_status' => $result->remoteStatus, 'last_error' => null, 'sent_at' => now()])->save();

            return;
        }
        $record->forceFill(['last_error' => mb_substr((string) ($result->error ?? 'Could not send.'), 0, 250)])->save();
        if ($canWait && $result->retryable && $this->attempts() < $this->tries) {
            $this->release($result->retryAfterSeconds ?? $this->backoff()[min($this->attempts() - 1, 2)]);

            return;
        }
        $record->forceFill(['status' => 'failed'])->save();
    }
}
