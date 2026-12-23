<?php

namespace App\Domain\Digital;

use App\Domain\Digital\Models\ProductFile;
use App\Domain\Handover\Handover;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Events\OrderPlaced;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Orders\OrderStatusService;
use App\Domain\Payments\Events\PaymentReceived;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Products sent online: files, a link or a code. The customer finds them on their order page as soon as the order
 * is paid (or handed over). An order with nothing else in it is then delivered by itself.
 */
class DigitalGoods
{
    /** @return Collection<int, OrderItem> the items of this order that are sent online */
    public static function items(Order $order): Collection
    {
        $order->loadMissing('items.product.files');

        return $order->items->filter(fn (OrderItem $i) => $i->product?->isOnline() && $i->product_id !== null)->unique('product_id')->values();
    }

    /** May the customer have them now? A payment that needs a review, or money that went back, does not count. */
    public static function open(Order $order): bool
    {
        if ($order->status->isVoid() || $order->payment_status === 'refunded' || in_array($order->status, [OrderStatus::PaymentPending, OrderStatus::OnHold], true)) {
            return false;
        }

        return in_array($order->status, [OrderStatus::Delivered, OrderStatus::PartialDelivered], true)
            || (! $order->is_preorder && ($order->onAccount() || $order->paid_amount >= $order->total)); // a pre-order opens when staff hand it over
    }

    /** The file, when this order gives a right to it. */
    public static function file(Order $order, int $fileId): ?ProductFile
    {
        if (! self::open($order)) {
            return null;
        }

        return self::items($order)->flatMap(fn (OrderItem $i) => $i->product->files ?? collect())->firstWhere('id', $fileId);
    }

    /** Paid, and nothing to pack: done. */
    public function handle(OrderPlaced|PaymentReceived $event): void
    {
        if ($event->order->handover !== Handover::ONLINE) {
            return;
        }
        DB::transaction(function () use ($event) {
            $order = Order::query()->whereKey($event->order->id)->lockForUpdate()->firstOrFail();
            if (self::open($order) && $order->status !== OrderStatus::Delivered) {
                app(OrderStatusService::class)->transition($order, OrderStatus::Delivered, null, 'Sent online', correction: true);
            }
        }, attempts: 3);
    }
}
