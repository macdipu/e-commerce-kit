<?php

namespace App\Domain\Reports;

use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Models\CheckoutSession;
use App\Domain\Fraud\RiskEngine;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Shipping\Models\Shipment;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Numbers for the admin dashboard. Every figure is counted on the server from
 * real orders, shipments, checkouts and visits; nothing comes from the browser.
 *
 * A period ("today", "7d", "30d") is compared with the same length of time just
 * before it, ending at the same clock time, so a half-finished day is compared
 * fairly with yesterday up to the same hour.
 */
class DashboardStats
{
    /** What an order sold for: its total, less money given back for goods that came back (CounterReturns, ReturnedGoods). */
    private const SALE_VALUE = 'orders.total - coalesce((select sum(cr.amount) from counter_returns cr where cr.order_id = orders.id), 0)
        - coalesce((select sum(rt.amount) from order_returns rt where rt.order_id = orders.id), 0)';

    /** Open order stages the board shows, in the order staff work them. */
    /** Board groups: waiting for the call, parked, waiting for a courier booking, failed delivery. */
    public const CONFIRM = ['pending', 'no_answer'];

    public const HOLD = ['payment_pending', 'pre_order', 'on_hold', 'scheduled'];

    public const BOOK = ['confirmed', 'processing', 'ready_to_ship'];

    public const OPEN = [...self::CONFIRM, ...self::HOLD, ...self::BOOK, 'failed_delivery'];

    /** A sent parcel that came (or is coming) back from the courier, fully or in part. */
    public const BACK = ['returning', 'returned', 'partial_delivered', 'cancelled'];

    /** Minutes an order may sit in a stage before it counts as late. */
    private const LATE_AFTER = [
        'pending' => 120,
        'no_answer' => 180,
        'payment_pending' => 720,
        'pre_order' => 10080,
        'on_hold' => 360,
        'scheduled' => 60,
        'confirmed' => 720,
        'processing' => 720,
        'ready_to_ship' => 360,
        'failed_delivery' => 1440,
    ];

    public readonly CarbonImmutable $from;

    public readonly CarbonImmutable $to;

    public readonly CarbonImmutable $prevFrom;

    public readonly CarbonImmutable $prevTo;

    public function __construct(public readonly string $period = 'today', ?CarbonImmutable $now = null)
    {
        $now ??= CarbonImmutable::now();
        $this->to = $now;
        $this->from = match ($period) {
            '7d' => $now->subDays(6)->startOfDay(),
            '30d' => $now->subDays(29)->startOfDay(),
            default => $now->startOfDay(),
        };
        $this->prevFrom = $this->from->subDays(match ($period) {
            '7d' => 7,
            '30d' => 30,
            default => 1,
        });
        $this->prevTo = $this->prevFrom->addSeconds((int) $this->from->diffInSeconds($this->to));
    }

    /** @return array{0: int, 1: int} [this period, previous period] */
    private function pair(callable $count): array
    {
        return [(int) $count($this->from, $this->to), (int) $count($this->prevFrom, $this->prevTo)];
    }

    /** @return array<string, mixed> */
    public function strip(): array
    {
        $placed = fn ($a, $b) => Order::query()->seenBy(auth()->user())->whereBetween('placed_at', [$a, $b]);
        $history = fn (array $to, $a, $b) => DB::table('order_status_histories')->whereIn('to_status', $to)->whereBetween('created_at', [$a, $b])->distinct()->count('order_id');

        $pending = Order::query()->seenBy(auth()->user())->whereIn('status', self::CONFIRM);
        $oldestPending = (clone $pending)->min('placed_at');

        return [
            'sales' => $this->pair(fn ($a, $b) => $placed($a, $b)->whereNotIn('status', OrderStatus::voidValues())->sum(DB::raw(self::SALE_VALUE))),
            'orders' => $this->pair(fn ($a, $b) => $placed($a, $b)->count()),
            'toConfirm' => (int) $pending->count(),
            'oldestPending' => $oldestPending ? CarbonImmutable::parse($oldestPending) : null,
            'confirmed' => $this->pair(fn ($a, $b) => Order::query()->seenBy(auth()->user())->whereBetween('confirmed_at', [$a, $b])->count()),
            'confirmedValue' => (int) Order::query()->seenBy(auth()->user())->whereBetween('confirmed_at', [$this->from, $this->to])->sum('total'),
            'shipped' => $this->pair(fn ($a, $b) => Order::query()->seenBy(auth()->user())->whereBetween('shipped_at', [$a, $b])->count()),
            'toBook' => (int) Order::query()->seenBy(auth()->user())->whereIn('status', self::BOOK)->count(),
            'delivered' => $this->pair(fn ($a, $b) => Order::query()->seenBy(auth()->user())->whereBetween('delivered_at', [$a, $b])->count()),
            'returned' => $this->pair(fn ($a, $b) => $history(['returning', 'returned'], $a, $b)),
            'cancelled' => $this->pair(fn ($a, $b) => Order::query()->seenBy(auth()->user())->whereBetween('cancelled_at', [$a, $b])->count()),
            'checkouts' => (int) CheckoutSession::query()->whereIn('status', ['started', 'abandoned'])->whereBetween('created_at', [$this->from, $this->to])->count(),
            'carts' => (int) DB::table('carts')->whereBetween('updated_at', [$this->from, $this->to])
                ->whereExists(fn ($q) => $q->from('cart_items')->whereColumn('cart_items.cart_id', 'carts.id'))->count(),
            'visitors' => $this->pair(fn ($a, $b) => DB::table('daily_visits')->whereBetween('day', [$a->toDateString(), $b->toDateString()])->sum('visitors')),
            'rates' => $this->rates(),
        ];
    }

    /**
     * Delivery success and return rate in the chosen period (Today / 7 / 30 days),
     * from parcels that finished in it. $previous gives the same length of time just before.
     *
     * @return array{delivered: ?float, returned: ?float}
     */
    public function rates(bool $previous = false): array
    {
        [$since, $end] = $previous ? [$this->prevFrom, $this->prevTo] : [$this->from, $this->to];
        // Parcels only: a counter sale is handed over in the shop.
        $delivered = Order::query()->seenBy(auth()->user())->whereBetween('delivered_at', [$since, $end])->where('source', '!=', Order::COUNTER)->count();
        $returned = DB::table('order_status_histories as h')->join('orders as o', 'o.id', '=', 'h.order_id')->where('o.source', '!=', Order::COUNTER)
            ->whereIn('h.to_status', ['returning', 'returned'])->whereBetween('h.created_at', [$since, $end])->distinct()->count('h.order_id');
        $finished = $delivered + $returned;

        return [
            'delivered' => $finished ? round($delivered / $finished * 100, 1) : null,
            'returned' => $finished ? round($returned / $finished * 100, 1) : null,
        ];
    }

    /** The risk score from which an order counts as risky (the first band that asks for an advance or a manual review). */
    public static function riskyFrom(): int
    {
        $bands = collect((array) RiskEngine::setting('bands'))->sortBy('min');
        $band = $bands->first(fn ($b) => in_array($b['action'] ?? '', ['advance_delivery', 'manual_review'], true));

        return (int) ($band['min'] ?? 60);
    }

    /**
     * Open orders ranked by urgency: how long each has waited compared with how
     * long that stage should take, with risky orders pulled up.
     *
     * @return Collection<int, array{order: Order, stage: string, since: CarbonImmutable, late: bool, risky: bool, urgency: float}>
     */
    public function board(string $filter = 'all', int $limit = 12): Collection
    {
        $risky = self::riskyFrom();
        $now = $this->to;

        $orders = Order::query()->seenBy(auth()->user())
            ->whereIn('status', self::OPEN)
            ->when($filter === 'confirm', fn ($q) => $q->whereIn('status', self::CONFIRM))
            ->when($filter === 'hold', fn ($q) => $q->whereIn('status', self::HOLD))
            ->when($filter === 'book', fn ($q) => $q->whereIn('status', self::BOOK))
            ->when($filter === 'failed', fn ($q) => $q->where('status', 'failed_delivery'))
            ->when($filter === 'risky', fn ($q) => $q->whereIn('status', [...self::CONFIRM, ...self::HOLD])->where('risk_score', '>=', $risky))
            ->select(['id', 'order_number', 'status', 'total', 'paid_amount', 'shipping_name', 'shipping_phone', 'district_name', 'thana_name', 'risk_score', 'placed_at', 'confirmed_at', 'updated_at', 'customer_id'])
            ->with('customer:id,delivered_count,returned_count,cancelled_count')
            ->oldest('placed_at')
            ->limit(400)
            ->get();

        return $orders->map(function (Order $o) use ($risky, $now) {
            $status = $o->status->value;
            $since = CarbonImmutable::parse(match ($status) {
                'pending', 'no_answer', 'payment_pending', 'pre_order' => $o->placed_at,
                'scheduled' => $o->follow_up_at ?? $o->updated_at, // late once the follow-up date has passed
                'confirmed', 'processing', 'ready_to_ship' => $o->confirmed_at ?? $o->updated_at,
                default => $o->updated_at,
            });
            $isRisky = in_array($status, [...self::CONFIRM, ...self::HOLD], true) && (int) $o->risk_score >= $risky;
            $waited = max(1, $since->diffInMinutes($now));
            $urgency = $waited / self::LATE_AFTER[$status] * ($isRisky ? 3 : 1);

            return ['order' => $o, 'stage' => $status, 'since' => $since, 'late' => $waited >= self::LATE_AFTER[$status], 'risky' => $isRisky, 'urgency' => $urgency];
        })->sortByDesc('urgency')->take($limit)->values();
    }

    /** @return array<string, int> */
    public function boardCounts(): array
    {
        $by = Order::query()->seenBy(auth()->user())->whereIn('status', self::OPEN)->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');

        return [
            'all' => (int) $by->sum(),
            'confirm' => (int) $by->only(self::CONFIRM)->sum(),
            'hold' => (int) $by->only(self::HOLD)->sum(),
            'book' => (int) $by->only(self::BOOK)->sum(),
            'failed' => (int) ($by['failed_delivery'] ?? 0),
            'risky' => (int) Order::query()->seenBy(auth()->user())->whereIn('status', [...self::CONFIRM, ...self::HOLD])->where('risk_score', '>=', self::riskyFrom())->count(),
        ];
    }

    /** Couriers over the last 30 days, by bookings made in that time. @return list<array{courier: string, sent: int, delivered: int, returned: int, rate: ?float}> */
    public function couriers(): array
    {
        return Shipment::query()
            ->whereBetween('booked_at', [$this->from, $this->to])
            ->selectRaw("courier, count(*) as sent, sum(status in ('delivered','partial_delivered')) as delivered, sum(status = 'returned') as returned")
            ->groupBy('courier')->orderByDesc('sent')->toBase()->get()
            ->map(fn (object $r) => [
                'courier' => (string) $r->courier,
                'sent' => (int) $r->sent,
                'delivered' => (int) $r->delivered,
                'returned' => (int) $r->returned,
                'rate' => ($r->delivered + $r->returned) ? round($r->delivered / ($r->delivered + $r->returned) * 100, 1) : null,
            ])->all();
    }

    public function inTransit(): int
    {
        return Shipment::query()->where('is_active', true)->whereIn('status', ['pending', 'picked', 'in_transit', 'out_for_delivery', 'on_hold'])->count();
    }

    /** @return array{out: int, low: int, waitlist: int, backInStock: int} */
    public function stock(): array
    {
        $tracked = Product::query()->where('status', 'active')->where('track_stock', true)->where('preorder_mode', 'off');

        return [
            'out' => (clone $tracked)->where('stock', '<=', 0)->count(),
            'low' => (clone $tracked)->belowAlertLevel()->count(),
            'waitlist' => (int) DB::table('product_alerts')->where('kind', 'preorder_waitlist')->whereNull('notified_at')->count(),
            'backInStock' => (int) DB::table('product_alerts')->where('kind', 'back_in_stock')->whereNull('notified_at')->count(),
        ];
    }

    /** @return array{reviews: int, questions: int} */
    public function moderation(): array
    {
        return [
            'reviews' => (int) DB::table('reviews')->where('status', 'pending')->count(),
            'questions' => (int) DB::table('product_questions')->whereNull('answered_at')->where('is_hidden', false)->count(),
        ];
    }

    /* ---- Redesigned dashboard widgets (2026-12 admin redesign) ---------- */

    /** Where each orders.source value is shown, in this order. Anything else counts as "Other". */
    public const SOURCES = [
        'web' => 'Website checkout',
        'landing' => 'Landing pages',
        'phone' => 'Phone / Facebook orders',
        'admin' => 'Added by staff',
    ];

    /** Sales this calendar month so far (void orders not counted). */
    public function monthSales(): int
    {
        return (int) Order::query()->seenBy(auth()->user())->whereBetween('placed_at', [$this->to->startOfMonth(), $this->to])
            ->whereNotIn('status', OrderStatus::voidValues())->sum(DB::raw(self::SALE_VALUE));
    }

    /**
     * Orders placed in the dashboard period (the Period button), split into delivered /
     * still in progress / cancelled or returned.
     *
     * @return array{delivered: int, progress: int, closed: int, total: int}
     */
    public function orderMix(): array
    {
        $by = Order::query()->seenBy(auth()->user())->whereBetween('placed_at', [$this->from, $this->to])
            ->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status')->map(fn ($c) => (int) $c);

        $delivered = (int) $by->only(['delivered', 'partial_delivered'])->sum();
        $closed = (int) $by->only(['cancelled', 'returning', 'returned', 'duplicate', 'fraud'])->sum();
        $total = (int) $by->sum();

        return ['delivered' => $delivered, 'progress' => $total - $delivered - $closed, 'closed' => $closed, 'total' => $total];
    }

    /**
     * "Order statistics" card: count and value (order totals, poisha) of parcels
     * with the courier now, delivered in the period, and on the way back now.
     *
     * @return list<array{key: string, label: string, count: int, amount: int, tone: string, params: array<string, string>}>
     */
    public function parcelMoney(): array
    {
        $open = fn (array $statuses) => Order::query()->seenBy(auth()->user())->whereIn('status', $statuses)
            ->selectRaw('count(*) as c, coalesce(sum(total), 0) as t')->first();
        $transit = $open(['shipped', 'failed_delivery']);
        // Every parcel coming back from any courier: on its way back now, or came back in the
        // period as returned, partly delivered (some items back) or cancelled after it was sent.
        // Value is the order total: a rough figure (a partial delivery counts in full).
        $backIn = DB::table('order_status_histories')->select('order_id')
            ->whereIn('to_status', self::BACK)->whereBetween('created_at', [$this->from, $this->to]);
        $returning = Order::query()->seenBy(auth()->user())->whereNotNull('shipped_at')
            ->where(fn ($q) => $q->where('status', 'returning')
                ->orWhere(fn ($q) => $q->whereIn('status', self::BACK)->whereIn('id', $backIn)))
            ->selectRaw('count(*) as c, coalesce(sum(total), 0) as t')->first();
        $delivered = Order::query()->seenBy(auth()->user())->whereBetween('delivered_at', [$this->from, $this->to])->where('source', '!=', Order::COUNTER)
            ->selectRaw('count(*) as c, coalesce(sum(total), 0) as t')->first();

        $row = fn (string $key, string $label, $r, string $tone, array $params) => [
            'key' => $key, 'label' => $label, 'count' => (int) $r->c, 'amount' => (int) $r->t, 'tone' => $tone, 'params' => $params,
        ];

        return [
            $row('transit', 'In transit', $transit, 'violet', ['status' => 'shipped']),
            $row('delivered', 'Delivered', $delivered, 'good', ['status' => 'delivered']),
            $row('returning', 'Returning', $returning, 'bad', ['status' => 'returning']),
        ];
    }

    /**
     * Visitor cards (Reports\StoreVisits) for the dashboard period, by calendar day:
     * visitors, organic and from ads, and per visitor the seconds on the shop, clicks
     * and pages opened.
     *
     * @return array{visitors: int, ads: int, organic: int, seconds: int, clicks: float, pages: float}
     */
    public function traffic(): array
    {
        $r = DB::table('store_visits')->whereBetween('day', [$this->from->toDateString(), $this->to->toDateString()])
            ->selectRaw("count(*) as v, coalesce(sum(case when source = 'ads' then 1 else 0 end), 0) as ads, coalesce(sum(pages), 0) as p, coalesce(sum(clicks), 0) as c, coalesce(sum(seconds), 0) as s")
            ->first();
        $v = (int) ($r->v ?? 0);
        $ads = (int) ($r->ads ?? 0);

        return [
            'visitors' => $v,
            'ads' => $ads,
            'organic' => $v - $ads,
            'seconds' => $v ? (int) round((int) $r->s / $v) : 0,
            'clicks' => $v ? round((int) $r->c / $v, 1) : 0.0,
            'pages' => $v ? round((int) $r->p / $v, 1) : 0.0,
        ];
    }

    /**
     * One number per day for the last 7 days (oldest first, today last).
     *
     * @param  Builder|\Illuminate\Database\Eloquent\Builder<Order>  $query
     * @return list<int>
     */
    private function lastSevenDays($query, string $column, string $aggregate = 'count(*)'): array
    {
        $start = $this->to->subDays(6)->startOfDay();
        $rows = $query->whereBetween($column, [$start, $this->to])
            ->selectRaw("date({$column}) as d, {$aggregate} as n")->groupBy('d')->pluck('n', 'd');

        return array_map(fn (int $ago) => (int) ($rows[$this->to->subDays($ago)->toDateString()] ?? 0), range(6, 0));
    }

    /** @return list<int> orders reaching one of these statuses per day, last 7 days */
    private function reachedPerDay(array $statuses): array
    {
        return $this->lastSevenDays(DB::table('order_status_histories')->whereIn('to_status', $statuses), 'created_at', 'count(distinct order_id)');
    }

    /**
     * Status cards: how many orders sit in each stage, with a 7-day trend line.
     * Waiting stages count what is open now; delivered and returned count the chosen period.
     *
     * @return list<array{key: string, label: string, count: int, spark: list<int>, tone: string, params: array<string, string>}>
     */
    public function pipeline(): array
    {
        $open = Order::query()->seenBy(auth()->user())->whereIn('status', [...self::CONFIRM, ...self::BOOK, 'shipped', 'failed_delivery'])
            ->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');
        $strip = [
            'delivered' => (int) Order::query()->seenBy(auth()->user())->whereBetween('delivered_at', [$this->from, $this->to])->count(),
            'returned' => (int) DB::table('order_status_histories')->whereIn('to_status', ['returning', 'returned'])->whereBetween('created_at', [$this->from, $this->to])->distinct()->count('order_id'),
        ];

        return [
            ['key' => 'pending', 'label' => 'Pending', 'count' => (int) $open->only(self::CONFIRM)->sum(), 'spark' => $this->lastSevenDays(Order::query()->seenBy(auth()->user()), 'placed_at'), 'tone' => 'accent', 'params' => ['queue' => 'confirm']],
            ['key' => 'confirmed', 'label' => 'Confirmed', 'count' => (int) $open->only(self::BOOK)->sum(), 'spark' => $this->reachedPerDay(['confirmed']), 'tone' => 'brand', 'params' => ['queue' => 'book']],
            ['key' => 'courier', 'label' => 'With courier', 'count' => (int) $open->only(['shipped', 'failed_delivery'])->sum(), 'spark' => $this->reachedPerDay(['shipped']), 'tone' => 'violet', 'params' => ['status' => 'shipped']],
            ['key' => 'delivered', 'label' => 'Delivered', 'count' => $strip['delivered'], 'spark' => $this->lastSevenDays(Order::query()->seenBy(auth()->user()), 'delivered_at'), 'tone' => 'good', 'params' => ['status' => 'delivered']],
            ['key' => 'returned', 'label' => 'Returned', 'count' => $strip['returned'], 'spark' => $this->reachedPerDay(['returning', 'returned']), 'tone' => 'bad', 'params' => ['status' => 'returned']],
        ];
    }

    /** "Sales growth" chart spans: days per line. */
    public const GROWTH_SPANS = ['weekly' => 7, 'monthly' => 30];

    /**
     * Sales per day for the last 7 days and the 7 days before (void orders not counted).
     *
     * @return array{this: list<int>, last: list<int>, days: list<string>, thisTotal: int, lastTotal: int}
     */
    public function salesWeeks(): array
    {
        return $this->salesSeries(7);
    }

    /**
     * Sales per day for the last $days days and the $days days before (void orders not counted).
     *
     * @return array{this: list<int>, last: list<int>, days: list<string>, thisTotal: int, lastTotal: int}
     */
    public function salesSeries(int $days = 7): array
    {
        $days = max(2, min(90, $days));
        $start = $this->to->subDays($days * 2 - 1)->startOfDay();
        $daily = Order::query()->seenBy(auth()->user())->whereBetween('placed_at', [$start, $this->to])->whereNotIn('status', OrderStatus::voidValues())
            ->selectRaw('date(placed_at) as d, sum('.self::SALE_VALUE.') as t')->groupBy('d')->pluck('t', 'd');
        $day = fn (int $ago) => (int) ($daily[$this->to->subDays($ago)->toDateString()] ?? 0);
        $current = array_map($day, range($days - 1, 0));
        $last = array_map($day, range($days * 2 - 1, $days));

        return [
            'this' => $current,
            'last' => $last,
            'days' => array_map(fn (int $ago) => $this->to->subDays($ago)->toDateString(), range($days - 1, 0)),
            'thisTotal' => array_sum($current),
            'lastTotal' => array_sum($last),
        ];
    }

    /**
     * Where orders came from in the last 30 days (orders.source), biggest first.
     *
     * @return list<array{key: string, label: string, count: int, percent: int}>
     */
    public function sources(): array
    {
        $by = Order::query()->seenBy(auth()->user())->where('placed_at', '>=', $this->to->subDays(30))
            ->selectRaw('source, count(*) as c')->groupBy('source')->pluck('c', 'source')->map(fn ($c) => (int) $c);
        $total = (int) $by->sum();
        if ($total === 0) {
            return [];
        }

        $rows = [];
        foreach (self::SOURCES as $key => $label) {
            $rows[$key] = ['key' => $key, 'label' => $label, 'count' => (int) ($by[$key] ?? 0)];
        }
        $rows['other'] = ['key' => 'other', 'label' => 'Other', 'count' => (int) $by->except(array_keys(self::SOURCES))->sum()];

        return collect($rows)->filter(fn ($r) => $r['count'] > 0)
            ->map(fn ($r) => $r + ['percent' => (int) round($r['count'] / $total * 100)])
            ->sortByDesc('count')->values()->all();
    }

    /** @return Collection<int, Order> the latest orders with their active parcel */
    public function recent(int $limit = 5): Collection
    {
        return Order::query()->seenBy(auth()->user())
            ->select(['id', 'order_number', 'status', 'total', 'paid_amount', 'payment_method', 'payment_status', 'shipping_name', 'shipping_phone', 'placed_at'])
            ->with(['shipments' => fn ($q) => $q->where('is_active', true)->select(['id', 'order_id', 'courier', 'is_active'])])
            ->latest('placed_at')->limit($limit)->get();
    }

    /** Orders placed in the last hour (the "+N new" chip on recent orders). */
    public function newLastHour(): int
    {
        return Order::query()->seenBy(auth()->user())->where('placed_at', '>=', $this->to->subHour())->count();
    }
}
