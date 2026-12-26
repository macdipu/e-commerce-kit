<?php

namespace App\Domain\Reports;

use App\Domain\Access\Permission as P;
use App\Domain\Branches\Branches;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Models\CheckoutSession;
use App\Domain\Expiry\ExpiryDates;
use App\Domain\Expiry\Models\StockBatch;
use App\Domain\Messaging\SendingLimits;
use App\Domain\Orders\Models\Order;
use App\Domain\ShopTypes\Modules;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * "Needs your attention": the work waiting for a staff member, counted live on
 * the server. Used by the sidebar badges, the top bar bell and the dashboard.
 *
 * Every item is filtered by the user's own permissions, so a packer never sees
 * a count (or a link) for something they cannot open. Counts are cached for a
 * short moment per permission set to keep every admin page fast.
 */
class Attention
{
    /** Seconds a set of counts is reused between page loads. */
    private const CACHE_SECONDS = 30;

    public function __construct(private readonly User $user) {}

    public static function for(User $user): self
    {
        return new self($user);
    }

    /**
     * Raw counts the user may see (missing keys = no permission).
     *
     * @return array<string, int>
     */
    public function counts(): array
    {
        $keys = $this->visibleKeys();
        if ($keys === []) {
            return [];
        }

        return array_intersect_key($this->snapshot($keys)['counts'], array_flip($keys));
    }

    /**
     * Newest time something arrived for each item (Unix seconds), so a read item becomes unread again
     * only when there is something new.
     *
     * @return array<string, int|null>
     */
    public function latest(): array
    {
        $keys = $this->visibleKeys();

        return $keys === [] ? [] : array_intersect_key($this->snapshot($keys)['latest'], array_flip($keys));
    }

    /**
     * Items with something waiting that this user has not read since it arrived.
     *
     * @return array<string, bool>
     */
    public function unread(): array
    {
        $counts = $this->counts();
        $latest = $this->latest();
        $seen = DB::table('attention_reads')->where('user_id', $this->user->getKey())->pluck('seen_at', 'key');

        $out = [];
        foreach ($counts as $key => $count) {
            if ($count <= 0) {
                continue;
            }
            $seenAt = isset($seen[$key]) ? strtotime((string) $seen[$key]) : null;
            $out[$key] = $seenAt === null || ($latest[$key] ?? 0) > $seenAt;
        }

        return $out;
    }

    public function unreadCount(): int
    {
        return count(array_filter($this->unread()));
    }

    /** May this user see (and so mark) this item? */
    public function canSee(string $key): bool
    {
        return in_array($key, $this->visibleKeys(), true);
    }

    /**
     * Mark one item, or every item this user can see, as read now.
     *
     * @throws \InvalidArgumentException for an item the user may not see
     */
    public function markRead(?string $key = null): void
    {
        $keys = $key === null ? $this->visibleKeys() : [$key];
        if ($key !== null && ! $this->canSee($key)) {
            throw new \InvalidArgumentException('Unknown attention item.');
        }

        $now = now();
        DB::table('attention_reads')->upsert(
            array_map(fn (string $k) => ['user_id' => $this->user->getKey(), 'key' => $k, 'seen_at' => $now], $keys),
            ['user_id', 'key'],
            ['seen_at'],
        );
    }

    /**
     * @param  list<string>  $keys
     * @return array{counts: array<string, int>, latest: array<string, int|null>}
     */
    private function snapshot(array $keys): array
    {
        return Cache::remember('hs-attention:v2:'.md5(implode(',', $keys).'|'.Branches::of(auth()->user())?->id), self::CACHE_SECONDS, fn () => $this->compute($keys));
    }

    /**
     * Items for the bell and the dashboard, only those with something waiting.
     *
     * @return list<array{key: string, label: string, hint: string, count: int, unread: bool, route: string, params: array<string, string>, tone: string, icon: string}>
     */
    public function items(): array
    {
        $counts = $this->counts();
        $unread = $this->unread();
        $items = [];
        foreach (self::definitions() as $key => $def) {
            if (($counts[$key] ?? 0) > 0) {
                $items[] = ['key' => $key, 'count' => $counts[$key], 'unread' => $unread[$key] ?? false] + $def;
            }
        }

        return $items;
    }

    public function total(): int
    {
        return array_sum(array_column($this->items(), 'count'));
    }

    /**
     * What each item means, where it leads and who may see it.
     *
     * @return array<string, array{label: string, hint: string, route: string, params: array<string, string>, tone: string, icon: string, can: P}>
     */
    public static function definitions(): array
    {
        return [
            'pending' => ['label' => 'To confirm by call', 'hint' => 'Review pending orders', 'route' => 'admin.orders.index', 'params' => ['status' => 'pending'], 'tone' => 'brand', 'icon' => 'phone', 'can' => P::ManageOrders],
            'checkouts' => ['label' => 'Incomplete checkouts', 'hint' => 'Call or SMS them', 'route' => 'admin.orders.index', 'params' => ['status' => 'incomplete'], 'tone' => 'brand', 'icon' => 'clock', 'can' => P::ManageIncompleteCheckouts],
            'risky' => ['label' => 'High fraud risk', 'hint' => 'Check before shipping', 'route' => 'admin.orders.index', 'params' => ['risk' => 'high'], 'tone' => 'bad', 'icon' => 'shield-check', 'can' => P::ManageOrders],
            'failed' => ['label' => 'Failed deliveries', 'hint' => 'Call and retry or return', 'route' => 'admin.orders.index', 'params' => ['status' => 'failed_delivery'], 'tone' => 'bad', 'icon' => 'truck', 'can' => P::ManageOrders],
            'refunds' => ['label' => 'Money to give back', 'hint' => 'Paid twice or paid for a cancelled order', 'route' => 'admin.orders.index', 'params' => ['queue' => 'refund'], 'tone' => 'bad', 'icon' => 'banknotes', 'can' => P::ManageOrders],
            'requests' => ['label' => 'Customer requests', 'hint' => 'Cancel, return or exchange: say yes or no', 'route' => 'admin.requests', 'params' => [], 'tone' => 'brand', 'icon' => 'chat', 'can' => P::ManageOrders],
            'low_stock' => ['label' => 'Low stock', 'hint' => 'Restock products', 'route' => 'admin.products.index', 'params' => ['tab' => 'low'], 'tone' => 'accent', 'icon' => 'cube', 'can' => P::ManageProducts],
            'expiry' => ['label' => 'Expired or expires soon', 'hint' => 'Sell first, or take off the shelf', 'route' => 'admin.expiry', 'params' => [], 'tone' => 'bad', 'icon' => 'clock', 'can' => P::ManageInventory],
            'reviews' => ['label' => 'Reviews to approve', 'hint' => 'Approve or reject', 'route' => 'admin.reviews.index', 'params' => [], 'tone' => 'accent', 'icon' => 'star', 'can' => P::ManageReviews],
            'questions' => ['label' => 'Unanswered questions', 'hint' => 'Answer on the product page', 'route' => 'admin.questions.index', 'params' => [], 'tone' => 'accent', 'icon' => 'question', 'can' => P::ManageQuestions],
            'sms_limit' => ['label' => 'SMS limit', 'hint' => 'Almost or fully used', 'route' => 'admin.settings.sms', 'params' => [], 'tone' => 'bad', 'icon' => 'chat', 'can' => P::ManageSms],
            'mail_limit' => ['label' => 'Email limit', 'hint' => 'Almost or fully used', 'route' => 'admin.settings.email', 'params' => [], 'tone' => 'bad', 'icon' => 'envelope', 'can' => P::ManageSettings],
        ];
    }

    /** @return list<string> */
    private function visibleKeys(): array
    {
        $keys = [];
        foreach (self::definitions() as $key => $def) {
            if ($this->user->can($def['can']->value) && ($key !== 'expiry' || Modules::on('expiry'))) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    /**
     * Count each item and find when its newest entry arrived (one small query each).
     *
     * @param  list<string>  $keys
     * @return array{counts: array<string, int>, latest: array<string, int|null>}
     */
    private function compute(array $keys): array
    {
        $want = array_flip($keys);
        $counts = [];
        $latest = [];
        $add = function (string $key, $query, string $timeColumn) use (&$counts, &$latest): void {
            $base = $query instanceof Builder ? $query->toBase() : $query;
            $row = $base->selectRaw('count(*) as n, max('.$timeColumn.') as newest')->first();
            $counts[$key] = (int) ($row->n ?? 0);
            $latest[$key] = isset($row->newest) ? strtotime((string) $row->newest) : null;
        };

        if (isset($want['pending'])) {
            $add('pending', Order::query()->seenBy(auth()->user())->where('status', 'pending'), 'placed_at');
        }
        if (isset($want['risky'])) {
            $add('risky', Order::query()->seenBy(auth()->user())->whereIn('status', DashboardStats::OPEN)->where('risk_score', '>=', DashboardStats::riskyFrom()), 'placed_at');
        }
        if (isset($want['failed'])) {
            $add('failed', Order::query()->seenBy(auth()->user())->where('status', 'failed_delivery'), 'updated_at');
        }
        if (isset($want['refunds'])) {
            $add('refunds', Order::query()->seenBy(auth()->user())->owedRefund(), 'updated_at');
        }
        if (isset($want['requests'])) {
            $add('requests', DB::table('customer_requests')->where('status', 'waiting'), 'created_at');
        }
        if (isset($want['checkouts'])) {
            // Fresh ones only: a checkout older than a week is no longer worth a call.
            $add('checkouts', CheckoutSession::query()->whereIn('status', ['started', 'abandoned'])
                ->whereNull('order_id')->where('updated_at', '>=', now()->subDays(7)), 'updated_at');
        }
        if (isset($want['low_stock'])) {
            $add('low_stock', Product::query()->where('status', 'active')->lowStock(), 'updated_at');
        }
        if (isset($want['expiry'])) {
            $soon = ExpiryDates::list(Branches::of(auth()->user()), ExpiryDates::SOON);
            $counts['expiry'] = $soon->count();
            // New in the list: the day it came within the time that counts as soon, or the day it was entered.
            $latest['expiry'] = $soon->map(fn (StockBatch $b) => max($b->expires_on->copy()->subDays(ExpiryDates::SOON)->getTimestamp(), (int) $b->created_at?->getTimestamp()))->max();
        }
        if (isset($want['reviews'])) {
            $add('reviews', DB::table('reviews')->where('status', 'pending'), 'created_at');
        }
        if (isset($want['questions'])) {
            $add('questions', DB::table('product_questions')->whereNull('answered_at')->where('is_hidden', false), 'created_at');
        }

        foreach (['sms_limit' => SendingLimits::sms(...), 'mail_limit' => SendingLimits::mail(...)] as $key => $limits) {
            if (isset($want[$key])) {
                ['count' => $counts[$key], 'latest' => $latest[$key]] = $limits()->warnings();
            }
        }

        return ['counts' => $counts, 'latest' => $latest];
    }
}
