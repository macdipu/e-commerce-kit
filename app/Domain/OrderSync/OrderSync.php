<?php

namespace App\Domain\OrderSync;

use App\Domain\Checkout\Models\CheckoutSession;
use App\Domain\Handover\Handover;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderStatusService;
use App\Domain\OrderSync\Contracts\OrderManagementSystem;
use App\Domain\OrderSync\Data\RemoteUpdate;
use App\Domain\OrderSync\Drivers\EcomDrive;
use App\Domain\OrderSync\Drivers\MockOrderManagement;
use App\Domain\OrderSync\Jobs\PushIncompleteCheckout;
use App\Domain\OrderSync\Jobs\PushOrder;
use App\Domain\OrderSync\Models\OrderSyncRecord;
use App\Domain\Settings\SettingsRepository;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The connection to an outside order management system (D-049).
 *
 * When it is switched on:
 *  - every new order is sent to it (online-payment orders once they are paid),
 *  - incomplete checkouts can be sent too,
 *  - it controls the order from then on: its webhook moves the E-Commerce Kit status,
 *    and staff cannot change the status, edit the order or book a courier here
 *    (that would book a second parcel or count stock twice),
 *  - the Purchase event waits until it approves the order.
 */
class OrderSync
{
    public const PROVIDERS = ['ecomdrive' => 'EcomDrive', 'mock' => 'Demo (no real system)'];

    /** Orders that can still be handed over when a shop joins (not with a courier, not closed). */
    public const OPEN_STATUSES = [OrderStatus::Pending, OrderStatus::NoAnswer, OrderStatus::OnHold, OrderStatus::Scheduled, OrderStatus::Confirmed, OrderStatus::Processing, OrderStatus::PreOrder];

    /** True only while an update from the order management system is being applied. */
    public static bool $applying = false;

    public function __construct(private SettingsRepository $settings) {}

    public function provider(): ?string
    {
        $key = (string) $this->settings->get('order_sync.provider', '');

        return isset(self::PROVIDERS[$key]) ? $key : null;
    }

    public function enabled(): bool
    {
        return (bool) $this->settings->get('order_sync.enabled', false) && $this->provider() !== null;
    }

    public function driver(?string $key = null): ?OrderManagementSystem
    {
        return match ($key ?? $this->provider()) {
            'ecomdrive' => app(EcomDrive::class),
            'mock' => app(MockOrderManagement::class),
            default => null,
        };
    }

    /** Switched on and has its keys: orders will be sent. */
    public function active(): bool
    {
        return $this->enabled() && ($this->driver()?->isConfigured() ?? false);
    }

    public function sendsIncompleteCheckouts(): bool
    {
        return $this->active() && (bool) $this->settings->get('order_sync.send_incomplete', true);
    }

    /** Is this order run by the order management system (so locked here)? */
    public function manages(Order $order): bool
    {
        if (! $this->enabled()) {
            return false;
        }
        $record = OrderSyncRecord::forOrder($order->id);

        return $record !== null && in_array($record->status, ['queued', 'sent'], true);
    }

    /** Message for staff when they try to change a managed order. */
    public function lockedMessage(): string
    {
        $name = $this->driver()?->label() ?? 'the order management system';

        return "This order is managed in {$name}. Change its status, products or courier there; E-Commerce Kit updates itself.";
    }

    /** Queue a new order for sending. Online-payment orders wait until they are paid. */
    public function queueOrder(Order $order): void
    {
        if (! $this->active() || $order->status->isVoid() || $order->status === OrderStatus::PaymentPending || $order->isCounterSale() || ! $order->isDelivery()) {
            return;
        }

        $record = OrderSyncRecord::for(OrderSyncRecord::ORDER, $order->id);
        if ($record->exists && in_array($record->status, ['sent', 'queued'], true)) {
            return;
        }
        $record->forceFill(['provider' => (string) $this->provider(), 'status' => 'queued', 'last_error' => null])->save();

        PushOrder::dispatch($record->id)->afterCommit();
    }

    /** Try a failed order again (button on the order page and settings page). */
    public function retry(OrderSyncRecord $record): void
    {
        if (! $this->active() || $record->status === 'sent') {
            return;
        }
        $record->forceFill(['status' => 'queued', 'last_error' => null])->save();
        $job = $record->subject_type === OrderSyncRecord::ORDER ? new PushOrder($record->id) : new PushIncompleteCheckout($record->id);
        dispatch($job)->afterCommit();
    }

    /**
     * Joining with a shop that already has orders: send the open orders of the last
     * $days days that E-Commerce Kit has not handed to a courier yet. Orders already with
     * a courier stay here (sending them would book a second parcel). Returns how many.
     */
    public function queueExisting(int $days = 7): int
    {
        if (! $this->active()) {
            return 0;
        }
        $count = 0;
        Order::query()->where('handover', Handover::DELIVERY)
            ->whereIn('status', array_map(fn (OrderStatus $s) => $s->value, self::OPEN_STATUSES))
            ->where('created_at', '>=', now()->subDays(max(1, min($days, 30))))
            ->whereDoesntHave('shipments', fn ($q) => $q->where('is_active', true))
            ->whereNotIn('id', OrderSyncRecord::query()->where('subject_type', OrderSyncRecord::ORDER)->whereIn('status', ['queued', 'sent'])->select('subject_id'))
            ->orderBy('id')->limit(500)->get()
            ->each(function (Order $order) use (&$count) {
                $this->queueOrder($order);
                $count++;
            });

        return $count;
    }

    /**
     * Leaving: switch off and erase the saved keys. Orders keep the last status that came
     * back, unlock at once and are run in E-Commerce Kit again; nothing is deleted, so the
     * order pages still show the invoice and courier the order management system used.
     */
    public function disconnect(): int
    {
        $this->settings->set('order_sync.enabled', false);
        foreach (['ecomdrive.api_key', 'ecomdrive.webhook_secret'] as $key) {
            $this->settings->forget($key);
        }

        return OrderSyncRecord::query()->where('status', 'queued')
            ->update(['status' => 'skipped', 'last_error' => 'Not sent: the connection was switched off.', 'updated_at' => now()]);
    }

    /**
     * Queue an incomplete checkout. Sent a few minutes later with the latest details,
     * and not at all if the customer finishes the order in the meantime.
     */
    public function queueCheckout(CheckoutSession $session): void
    {
        if (! $this->sendsIncompleteCheckouts()) {
            return;
        }
        $record = OrderSyncRecord::for(OrderSyncRecord::CHECKOUT, $session->id);
        if ($record->exists && $record->status === 'queued') {
            return; // already waiting; the job sends the latest details
        }
        $record->forceFill(['provider' => (string) $this->provider(), 'status' => 'queued'])->save();

        PushIncompleteCheckout::dispatch($record->id)->delay(now()->addMinutes(PushIncompleteCheckout::WAIT_MINUTES));
    }

    /**
     * Apply a status update from the order management system. Safe to call twice with the
     * same update; an update older than one already applied changes nothing.
     *
     * @return string applied | unchanged | stale | unknown_order | failed
     */
    public function apply(RemoteUpdate $update, string $via = 'webhook'): string
    {
        return DB::transaction(function () use ($update, $via) {
            $record = $this->findRecord($update);
            if (! $record) {
                return 'unknown_order';
            }
            $record = OrderSyncRecord::query()->whereKey($record->id)->lockForUpdate()->firstOrFail();

            if ($update->sequence !== null && $record->last_sequence !== null && $update->sequence <= $record->last_sequence) {
                return 'stale';
            }
            if ($update->sequence === null && $update->occurredAt && $record->remote_updated_at
                && $update->occurredAt->lessThanOrEqualTo($record->remote_updated_at)) {
                return 'stale';
            }

            $cut = fn (?string $v, int $max) => $v === null ? null : mb_substr($v, 0, $max);
            $record->forceFill(array_filter([
                'remote_id' => $cut($update->remoteId, 64),
                'approved_id' => $cut($update->approvedId, 64),
                'approved_invoice' => $cut($update->approvedInvoice, 64),
                'remote_status' => $cut($update->remoteStatus, 40),
                'remote_status_label' => $cut($update->remoteStatusLabel, 80),
                'courier' => $cut($update->courier, 30),
                'tracking_id' => $cut($update->trackingId, 80),
                'consignment_id' => $cut($update->consignmentId, 80),
                'cod_amount' => $update->codAmount ?? $record->cod_amount,
                'last_sequence' => $update->sequence ?? $record->last_sequence,
                'remote_updated_at' => $update->occurredAt ?? now(),
            ], fn ($v) => $v !== null))->save();

            $order = Order::query()->find($record->subject_id);
            if (! $order || ! $update->status || $order->status === $update->status) {
                return 'unchanged';
            }

            self::$applying = true;
            try {
                app(OrderStatusService::class)->transition(
                    $order, $update->status, null,
                    'From '.($this->driver($record->provider)?->label() ?? 'order management').': '.$update->remoteStatusLabel.($via === 'feed' ? ' (catch-up)' : ''),
                    correction: true,
                );
            } catch (Throwable $e) {
                $record->forceFill(['last_error' => mb_substr('Status not applied: '.$e->getMessage(), 0, 250)])->save();

                return 'failed';
            } finally {
                self::$applying = false;
            }

            return 'applied';
        });
    }

    private function findRecord(RemoteUpdate $update): ?OrderSyncRecord
    {
        $q = OrderSyncRecord::query()->where('subject_type', OrderSyncRecord::ORDER);
        if ($update->externalOrderId) {
            $found = (clone $q)->where('subject_id', $update->externalOrderId)->first();
            if ($found) {
                return $found;
            }
        }
        if ($update->remoteId) {
            $found = (clone $q)->where('remote_id', $update->remoteId)->first();
            if ($found) {
                return $found;
            }
        }

        return $update->approvedId ? (clone $q)->where('approved_id', $update->approvedId)->first() : null;
    }
}
