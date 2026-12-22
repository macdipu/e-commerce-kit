<?php

namespace App\Domain\Messaging\Jobs;

use App\Domain\Checkout\OrderQuestions;
use App\Domain\Messaging\Telegram\TelegramBot;
use App\Domain\Orders\Models\Order;
use App\Domain\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/** One staff alert in the shop's Telegram group. Sent once per order and event, retried on network trouble. */
class SendTelegramAlert implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 300];

    public function __construct(public int $orderId, public string $event) {}

    public function handle(TelegramBot $bot): void
    {
        if (! $bot->enabled($this->event)) {
            return;
        }
        $order = Order::query()->with('items')->find($this->orderId);
        if (! $order) {
            return;
        }
        $key = 'telegram.sent.'.$order->id.'.'.$this->event;
        if (Cache::has($key)) {
            return;
        }

        try {
            $bot->send(self::message($order, $this->event));
        } catch (Throwable $e) {
            Log::warning('Telegram alert failed', ['order' => $order->order_number, 'event' => $this->event, 'error' => $e->getMessage()]);
            throw $e; // the queue retries
        }
        Cache::put($key, true, now()->addDays(30));
    }

    public static function message(Order $order, string $event): string
    {
        $e = fn (?string $text) => htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $title = match ($event) {
            'payment_received' => '💳 Payment received',
            'order_cancelled' => '❌ Order cancelled',
            'order_returned' => '↩️ Order '.$e($order->status->label()),
            default => '🛒 New order',
        };

        $lines = ['<b>'.$title.' · #'.$e($order->order_number).'</b>'];
        $lines[] = '👤 '.$e($order->shipping_name).' · '.$e($order->shipping_phone);
        if ($place = trim(implode(', ', array_filter([$order->thana_name, $order->district_name])))) {
            $lines[] = '📍 '.$e($place);
        }
        if ($event === 'order_placed') {
            foreach ($order->items->take(10) as $item) {
                $lines[] = '• '.$item->quantity.' × '.$e($item->name.($item->variant_title ? ' ('.$item->variant_title.')' : '').($item->answers ? ' ['.str((string) OrderQuestions::text($item->answers))->limit(120).']' : '')).' — '.$e(Money::format($item->line_total));
            }
            if ($order->items->count() > 10) {
                $lines[] = '• … '.($order->items->count() - 10).' more';
            }
            if ($order->answers) {
                $lines[] = '❓ '.$e(str((string) OrderQuestions::text($order->answers))->limit(300));
            }
            if ($order->customer_note) {
                $lines[] = '📝 '.$e(str($order->customer_note)->limit(200));
            }
        }
        $lines[] = '💰 <b>'.$e(Money::format($event === 'payment_received' ? $order->paid_amount : $order->total)).'</b> · '.$e(strtoupper($order->payment_method));
        $lines[] = '<a href="'.$e(url(admin_path('orders/'.$order->order_number))).'">Open order</a>';

        return implode("\n", $lines);
    }
}
