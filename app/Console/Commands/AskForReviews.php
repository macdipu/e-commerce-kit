<?php

namespace App\Console\Commands;

use App\Domain\Messaging\Jobs\SendOrderEmail;
use App\Domain\Messaging\OrderEmails;
use App\Domain\Orders\Models\Order;
use Illuminate\Console\Command;

/** E-mails "how was it?" some days after delivery, when the owner switched that on (Settings → Email). */
class AskForReviews extends Command
{
    protected $signature = 'hellosquare:ask-for-reviews';

    protected $description = 'Ask customers to review what they received a few days ago';

    public function handle(): int
    {
        if (! OrderEmails::isEnabled('review_request') || ! OrderEmails::canSend() || ! settings('reviews.enabled', true)) {
            return self::SUCCESS;
        }
        $until = now()->subDays(OrderEmails::reviewDays());
        // Only the last three days: switching this on must not write to everybody who ever bought something.
        $ids = Order::query()->where('status', 'delivered')->whereBetween('delivered_at', [$until->copy()->subDays(3), $until])
            ->whereNotNull('customer_email')->where('customer_email', '!=', '')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('email_messages')->whereColumn('email_messages.order_id', 'orders.id')->where('event', 'review_request'))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('order_returns')->whereColumn('order_returns.order_id', 'orders.id'))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('customer_requests')->whereColumn('customer_requests.order_id', 'orders.id'))
            ->orderBy('delivered_at')->limit(50)->pluck('id');
        foreach ($ids as $id) {
            SendOrderEmail::dispatch($id, 'review_request');
        }
        $this->components->info($ids->count().' customer(s) asked for a review.');

        return self::SUCCESS;
    }
}
