<?php

namespace App\Console\Commands;

use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderStatusService;
use Illuminate\Console\Command;
use Throwable;

/**
 * "Scheduled" orders whose follow-up date has come go back to Pending, so
 * they show up in the call list again (the reminder).
 */
class DueFollowUps extends Command
{
    protected $signature = 'hellosquare:due-follow-ups';

    protected $description = 'Move scheduled orders whose follow-up date has come back to Pending';

    public function handle(OrderStatusService $orders): int
    {
        $moved = 0;
        Order::query()->where('status', OrderStatus::Scheduled->value)
            ->where('follow_up_at', '<=', now())
            ->orderBy('follow_up_at')->limit(200)->get()
            ->each(function (Order $order) use ($orders, &$moved) {
                try {
                    $orders->transition($order, OrderStatus::Pending, null, 'Reminder: follow-up date reached ('.$order->follow_up_at?->format('d M Y, h:i A').')');
                    $moved++;
                } catch (Throwable $e) {
                    $this->components->warn($order->order_number.': '.$e->getMessage());
                }
            });

        $this->components->info("{$moved} scheduled order(s) are back in Pending.");

        return self::SUCCESS;
    }
}
