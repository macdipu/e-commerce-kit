<?php

namespace App\Domain\Customers;

use App\Domain\Customers\Models\Customer;
use App\Domain\Messaging\Models\SmsMessage;
use App\Domain\Messaging\StaffSms;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderStatusHistory;
use App\Domain\Reviews\Models\Review;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * "Recent activity" on the customer page, newest first, from real records:
 * orders placed, delivery results (delivered / returned / failed / cancelled),
 * reviews written and messages sent by staff.
 */
class CustomerActivity
{
    private const RESULTS = [
        'delivered' => ['delivered', 'truck', 'done'],
        'partial_delivered' => ['partly delivered', 'truck', 'done'],
        'failed_delivery' => ['delivery failed', 'x-circle', 'bad'],
        'returned' => ['returned', 'arrow-path', 'bad'],
        'cancelled' => ['cancelled', 'x-circle', ''],
    ];

    /** @return Collection<int, array{icon: string, text: string, at: Carbon, tone: string, url: string|null}> */
    public function for(Customer $customer, int $limit = 8): Collection
    {
        $orders = Order::query()->where('customer_id', $customer->id)->latest('placed_at')->limit(50)
            ->get(['id', 'order_number', 'placed_at']);

        $items = [];
        foreach ($orders as $o) {
            $items[] = ['icon' => 'cart', 'text' => 'Placed order #'.$o->order_number, 'at' => $o->placed_at, 'tone' => '', 'url' => route('admin.orders.show', $o)];
        }

        $numbers = $orders->pluck('order_number', 'id');
        $results = OrderStatusHistory::query()->whereIn('order_id', $orders->pluck('id'))
            ->whereIn('to_status', array_keys(self::RESULTS))->latest('id')->limit(50)->get();
        foreach ($results as $h) {
            [$label, $icon, $tone] = self::RESULTS[$h->to_status->value];
            $items[] = ['icon' => $icon, 'text' => 'Order #'.$numbers[$h->order_id].' '.$label, 'at' => $h->created_at, 'tone' => $tone, 'url' => null];
        }

        $reviews = Review::query()->where('customer_id', $customer->id)->with('product:id,name')->latest('id')->limit(20)->get();
        foreach ($reviews as $r) {
            $items[] = ['icon' => 'star', 'text' => 'Reviewed '.($r->product->name ?? 'a product').' ('.$r->rating.' '.str('star')->plural($r->rating).')', 'at' => $r->created_at, 'tone' => '', 'url' => null];
        }

        if ($customer->phone) {
            $sms = SmsMessage::query()->where('phone', $customer->phone)->where('event', StaffSms::EVENT)->latest('id')->limit(20)->get(['id', 'status', 'created_at']);
            foreach ($sms as $m) {
                $items[] = ['icon' => 'chat', 'text' => $m->status === 'sent' ? 'Shop sent an SMS' : 'SMS from the shop failed', 'at' => $m->created_at, 'tone' => '', 'url' => null];
            }
        }

        return collect($items)->filter(fn ($i) => $i['at'] instanceof Carbon)->sortByDesc(fn ($i) => $i['at']->getTimestamp())->take($limit)->values();
    }

    /** Short list of what was ordered, e.g. "Cotton panjabi ×2, Wallet". */
    public static function itemsSummary(Order $order, int $max = 2): string
    {
        $items = $order->items;
        $text = $items->take($max)->map(fn ($i) => $i->name.($i->quantity > 1 ? ' ×'.$i->quantity : ''))->implode(', ');

        return $items->count() > $max ? $text.' +'.($items->count() - $max).' more' : $text;
    }
}
