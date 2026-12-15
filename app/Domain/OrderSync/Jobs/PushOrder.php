<?php

namespace App\Domain\OrderSync\Jobs;

use App\Domain\Orders\Models\Order;
use App\Domain\OrderSync\Models\OrderSyncRecord;
use App\Domain\OrderSync\OrderSync;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

/**
 * Sends one order to the order management system. Busy / network errors are retried
 * with growing gaps; a clear "no" (bad key, invalid data, limit reached) is recorded
 * and shown to staff, who can fix it and press Try again. Sending twice is harmless:
 * the order id goes with it, so the system returns the order it already has.
 */
class PushOrder implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 8;

    public function __construct(public int $recordId) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [30, 120, 600, 1800, 3600, 3600, 3600];
    }

    public function handle(OrderSync $sync): void
    {
        $record = OrderSyncRecord::query()->find($this->recordId);
        if (! $record || $record->status !== 'queued') {
            return;
        }
        $order = Order::query()->find($record->subject_id);
        $driver = $sync->driver($record->provider);
        if (! $order || ! $driver || ! $sync->enabled()) {
            $record->forceFill(['status' => 'skipped', 'last_error' => 'Order management is switched off.'])->save();

            return;
        }

        $record->increment('attempts');
        try {
            $result = $driver->pushOrder($order);
        } catch (Throwable $e) {
            $this->retryOrFail($record, 'Could not send: '.$e->getMessage(), null);

            return;
        }

        if ($result->ok) {
            $record->forceFill([
                'status' => 'sent',
                'remote_id' => $result->remoteId ?? $record->remote_id,
                'remote_invoice' => $result->remoteInvoice ?? $record->remote_invoice,
                'remote_status' => $record->remote_status ?? $result->remoteStatus,
                'last_error' => null,
                'sent_at' => now(),
            ])->save();

            return;
        }

        if ($result->retryable) {
            $this->retryOrFail($record, (string) $result->error, $result->retryAfterSeconds);

            return;
        }

        $record->forceFill(['status' => 'failed', 'last_error' => mb_substr((string) $result->error, 0, 250)])->save();
    }

    private function retryOrFail(OrderSyncRecord $record, string $error, ?int $after): void
    {
        $record->forceFill(['last_error' => mb_substr($error, 0, 250)])->save();
        // (Without a background queue there is no "later": staff press Send again.)
        if ($this->job && $this->job->getConnectionName() !== 'sync' && $this->attempts() < $this->tries) {
            $this->release($after ?? $this->backoff()[min($this->attempts() - 1, count($this->backoff()) - 1)]);

            return;
        }
        $record->forceFill(['status' => 'failed'])->save();
    }
}
