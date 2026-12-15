<?php

namespace App\Domain\Checkout;

use App\Domain\Checkout\Models\CheckoutSession;
use App\Domain\Support\Phone;
use Illuminate\Database\Eloquent\Builder;

/**
 * Incomplete checkouts list and its numbers.
 *  - Abandoned today: not ordered, last seen today.
 *  - Recovered: the order came after the customer had left the checkout
 *    (abandoned, idle for hours or contacted). Value = those orders' totals.
 *  - Recovery rate (30 days): recovered ÷ every checkout that was left in that time.
 */
class CheckoutRecovery
{
    public const PERIODS = ['today' => 'Today', '7d' => 'Last 7 days', '30d' => 'Last 30 days', '90d' => 'Last 90 days', 'all' => 'Any time'];

    /** The "Show" choice on the orders page's Incomplete tab. "open" = still to follow up. */
    public const STATUSES = ['open' => 'To follow up', 'new' => 'Not called yet', 'contacted' => 'Called or texted', 'converted' => 'Became an order', 'declined' => 'Not interested', 'all' => 'All'];

    /** @return Builder<CheckoutSession> */
    public function query(string $search = '', string $step = '', string $period = 'all', string $status = 'open'): Builder
    {
        $term = trim($search);
        $phone = Phone::normalize($term);

        return CheckoutSession::query()
            ->when($term !== '', fn ($q) => $q->where(fn ($q) => $q
                ->when($phone, fn ($q) => $q->where('phone', $phone))
                ->orWhere('name', 'like', '%'.$term.'%')))
            ->when(array_key_exists($step, CheckoutSession::STEPS), fn ($q) => $q->stoppedAt($step))
            // "Recovered" already says what happened, so the status choice does not apply to it.
            ->when($step !== 'recovered', fn ($q) => match ($status) {
                'open' => $q->whereIn('status', CheckoutSession::OPEN_STATUSES),
                'new' => $q->whereIn('status', ['started', 'abandoned']),
                'contacted', 'converted', CheckoutSession::DECLINED => $q->where('status', $status),
                default => $q,
            })
            ->when($period === 'today', fn ($q) => $q->where('updated_at', '>=', now()->startOfDay()))
            ->when($period === '7d', fn ($q) => $q->where('updated_at', '>=', now()->subDays(7)))
            ->when($period === '30d', fn ($q) => $q->where('updated_at', '>=', now()->subDays(30)))
            ->when($period === '90d', fn ($q) => $q->where('updated_at', '>=', now()->subDays(90)))
            ->latest('updated_at')->orderByDesc('id');
    }

    /** @return array{abandoned_today: int, abandoned_today_value: int, recovered_week: int, recovered_week_value: int, recovery_rate: int|null} */
    public function stats(): array
    {
        $today = CheckoutSession::query()->whereIn('status', CheckoutSession::OPEN_STATUSES)
            ->where('updated_at', '>=', now()->startOfDay())
            ->toBase()->selectRaw('COUNT(*) AS n, COALESCE(SUM(subtotal), 0) AS v')->first();

        $week = CheckoutSession::query()->where('checkout_sessions.recovered_at', '>=', now()->startOfWeek())
            ->leftJoin('orders', 'orders.id', '=', 'checkout_sessions.order_id')
            ->toBase()->selectRaw('COUNT(*) AS n, COALESCE(SUM(orders.total), 0) AS v')->first();

        $since = now()->subDays(30);
        $recovered = CheckoutSession::query()->where('created_at', '>=', $since)->whereNotNull('recovered_at')->count();
        $stillLeft = CheckoutSession::query()->where('created_at', '>=', $since)
            ->whereIn('status', CheckoutSession::OPEN_STATUSES)->left()->count();
        $left = $recovered + $stillLeft;

        return [
            'abandoned_today' => (int) $today->n,
            'abandoned_today_value' => (int) $today->v,
            'recovered_week' => (int) $week->n,
            'recovered_week_value' => (int) $week->v,
            'recovery_rate' => $left > 0 ? (int) round($recovered * 100 / $left) : null,
        ];
    }
}
