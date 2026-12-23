<?php

namespace App\Domain\Shipping;

use App\Domain\Access\AuditLogger;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderStatusService;
use App\Domain\OrderSync\OrderSync;
use App\Domain\Shipping\Couriers\BookingResult;
use App\Domain\Shipping\Couriers\CourierException;
use App\Domain\Shipping\Couriers\CourierProvider;
use App\Domain\Shipping\Couriers\TrackingUpdate;
use App\Domain\Shipping\Enums\ShipmentStatus;
use App\Domain\Shipping\Models\Shipment;
use App\Domain\Shipping\Models\ShipmentEvent;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Books parcels and keeps their status in sync. Courier status changes move
 * the order automatically (picked → Shipped, delivered → Delivered, …) via
 * OrderStatusService, so stock and customer records stay correct.
 */
class ShipmentService
{
    /** Orders in these statuses can be booked. */
    public const BOOKABLE = [OrderStatus::Confirmed, OrderStatus::Processing, OrderStatus::ReadyToShip];

    public function __construct(
        private CourierManager $couriers,
        private OrderStatusService $orders,
        private AuditLogger $audit,
    ) {}

    /** @throws CourierException */
    public function book(Order $order, string $courierKey, ?User $by = null): Shipment
    {
        $driver = $this->couriers->driver($courierKey);
        if (! $driver->isConfigured()) {
            throw CourierException::notConfigured($courierKey);
        }

        // Lock the order row so two clicks cannot book two parcels.
        $booked = null;
        try {
            return DB::transaction(function () use ($order, $driver, $by, &$booked) {
                $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

                $sync = app(OrderSync::class);
                if ($sync->manages($locked)) {
                    throw new CourierException($sync->lockedMessage());
                }
                if (! $locked->isDelivery()) {
                    throw new CourierException('The customer collects this order from the shop, so it needs no courier.');
                }
                if ($locked->rider_id !== null) {
                    throw new CourierException('Your own delivery staff bring this order. Take it back from them first.');
                }
                if (! in_array($locked->status, self::BOOKABLE, true)) {
                    throw new CourierException('Only confirmed orders can be sent to a courier (this order is “'.$locked->status->label().'”).');
                }
                if (Shipment::query()->where('order_id', $locked->id)->where('is_active', true)->exists()) {
                    throw new CourierException('This order already has a parcel booked.');
                }

                $result = $driver->book($locked);
                $booked = $result; // from here on the courier has a real parcel

                $shipment = $this->record($locked, $driver, $result, $by);

                if ($locked->status !== OrderStatus::ReadyToShip && $locked->status->canTransitionTo(OrderStatus::ReadyToShip)) {
                    $this->orders->transition($locked, OrderStatus::ReadyToShip, $by, 'Booked with '.$driver->label().' ('.$result->consignmentId.')');
                }
                if ($by) {
                    $this->audit->log('shipment.booked', $shipment, [], ['courier' => $driver->key(), 'consignment_id' => $result->consignmentId]);
                }

                return $shipment;
            });
        } catch (Throwable $e) {
            if ($booked === null) {
                throw $e; // nothing was booked: the usual error
            }

            // The courier accepted the parcel, but saving it here failed and was rolled back.
            // Keep the parcel's record on its own, so it is never lost (the order keeps its status).
            Log::critical('Courier booked a parcel but the order could not be updated', ['order' => $order->order_number, 'courier' => $driver->key(), 'consignment_id' => $booked->consignmentId, 'error' => $e->getMessage()]);
            try {
                return DB::transaction(fn () => $this->record($order->refresh(), $driver, $booked, $by));
            } catch (Throwable) {
                throw new CourierException($driver->label().' booked this parcel (ID '.$booked->consignmentId.'), but it could not be saved here. Do not book it again: cancel that parcel in the courier panel, or ask for help.');
            }
        }
    }

    /** Save the parcel a courier just accepted, with its first tracking entry. */
    private function record(Order $order, CourierProvider $driver, BookingResult $result, ?User $by): Shipment
    {
        $shipment = (new Shipment)->forceFill([
            'order_id' => $order->id,
            'courier' => $driver->key(),
            'consignment_id' => $result->consignmentId,
            'tracking_code' => $result->trackingCode,
            'status' => $result->status,
            'raw_status' => $result->rawStatus,
            'cod_amount' => $order->amountDue(),
            'courier_fee' => $result->courierFee,
            'response' => $result->response,
            'booked_by' => $by?->id,
            'booked_at' => now(),
            'last_synced_at' => now(),
        ]);
        $shipment->save();
        $this->event($shipment, new TrackingUpdate($result->consignmentId, $result->status, $result->rawStatus, now(), 'Booked with '.$driver->label()), 'booking');

        return $shipment;
    }

    /** @return array{booked: int, failed: array<string, string>} */
    public function bookMany(iterable $orders, string $courierKey, ?User $by = null): array
    {
        $booked = 0;
        $failed = [];
        foreach ($orders as $order) {
            try {
                $this->book($order, $courierKey, $by);
                $booked++;
            } catch (CourierException $e) {
                $failed[$order->order_number] = $e->getMessage();
            }
        }

        return ['booked' => $booked, 'failed' => $failed];
    }

    /** Ask the courier for the latest status. @throws CourierException */
    public function sync(Shipment $shipment): Shipment
    {
        $update = $this->couriers->driver($shipment->courier)->track($shipment);
        $this->apply($shipment, $update, 'poll');
        $shipment->forceFill(['last_synced_at' => now()])->save();

        return $shipment->refresh();
    }

    /** @throws CourierException */
    public function cancel(Shipment $shipment, ?User $by = null): void
    {
        $this->couriers->driver($shipment->courier)->cancel($shipment);
        $shipment->forceFill(['status' => ShipmentStatus::Cancelled, 'raw_status' => 'cancelled', 'is_active' => false])->save();
        $this->event($shipment, new TrackingUpdate($shipment->consignment_id, ShipmentStatus::Cancelled, 'cancelled', now(), 'Cancelled by staff'), 'manual');
        $this->audit->log('shipment.cancelled', $shipment);
    }

    /** Apply a status update from a webhook or poll (idempotent). */
    public function apply(Shipment $shipment, TrackingUpdate $update, string $source): void
    {
        if (! $this->event($shipment, $update, $source)) {
            return; // already processed (duplicate webhook)
        }
        if ($update->status === ShipmentStatus::Unknown || $shipment->status === $update->status) {
            if ($update->rawStatus !== null) { // a "where is it now" note keeps the last status word
                $shipment->forceFill(['raw_status' => $update->rawStatus])->save();
            }

            return;
        }

        $shipment->forceFill([
            'status' => $update->status,
            'raw_status' => $update->rawStatus,
            'delivered_at' => in_array($update->status, [ShipmentStatus::Delivered, ShipmentStatus::PartialDelivered], true) ? ($update->occurredAt ?? now()) : $shipment->delivered_at,
            'is_active' => $update->status !== ShipmentStatus::Cancelled,
        ])->save();

        $this->moveOrder($shipment, $update);
    }

    /** Move the order along the allowed path to the status the courier reports. */
    private function moveOrder(Shipment $shipment, TrackingUpdate $update): void
    {
        $target = $update->status->orderStatus();
        if (! $target) {
            return;
        }
        $order = $shipment->order()->first();
        if (! $order || $order->status === $target) {
            return;
        }

        // e.g. Ready to ship → Shipped → Delivered when the first webhook we get is "delivered"
        $path = in_array($target, [OrderStatus::Delivered, OrderStatus::PartialDelivered, OrderStatus::FailedDelivery, OrderStatus::Returning], true)
            ? [OrderStatus::Shipped, $target] : [$target];

        foreach ($path as $step) {
            $order->refresh();
            if ($order->status === $step) {
                continue;
            }
            if (! $order->status->canTransitionTo($step)) {
                Log::info('Courier update not applied to order', ['order' => $order->order_number, 'from' => $order->status->value, 'to' => $step->value]);

                return;
            }
            try {
                $this->orders->transition($order, $step, null, ucfirst($shipment->courier).': '.($update->rawStatus ?? $update->status->value));
            } catch (Throwable $e) {
                Log::warning('Order transition from courier update failed', ['order' => $order->order_number, 'error' => $e->getMessage()]);

                return;
            }
        }
    }

    /** Store an event once (returns false if this exact update was already stored). */
    private function event(Shipment $shipment, TrackingUpdate $update, string $source): bool
    {
        $occurred = $update->occurredAt ?? now();
        $fingerprint = hash('sha256', ($update->rawStatus ?? $update->status->value).'|'.($source === 'poll' ? $update->status->value : $occurred->toIso8601String())
            // Two "where is it now" notes can share a time: their text tells them apart.
            .($update->rawStatus === null && $update->message !== null ? '|'.$update->message : ''));

        try {
            (new ShipmentEvent)->forceFill([
                'shipment_id' => $shipment->id,
                'status' => $update->status,
                'raw_status' => $update->rawStatus,
                'message' => $update->message,
                'source' => $source,
                'fingerprint' => $fingerprint,
                'occurred_at' => $occurred,
            ])->save();
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }
}
