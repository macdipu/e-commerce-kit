<?php

namespace App\Domain\Customers;

use App\Domain\Customers\Models\Customer;
use App\Domain\Fraud\Models\BlocklistEntry;
use App\Domain\Support\Phone;
use Illuminate\Database\Eloquent\Builder;

/**
 * The customer list: search, filters, sorting and the numbers above it.
 * Return rate = returned or failed deliveries ÷ finished orders (delivered + returned),
 * from the counters kept up to date by OrderStatusService on every status change.
 */
class CustomerDirectory
{
    public const FILTERS = [
        '' => 'All customers',
        'new' => 'New this month',
        'repeat' => 'Repeat buyers (2+ delivered)',
        'returns' => 'Has returned orders',
        'high_returns' => 'High return rate (30%+)',
        'never' => 'Never ordered',
        'blocked' => 'Blocked',
    ];

    public const SORTS = [
        '' => 'Default',
        'newest' => 'Newest',
        'orders' => 'Most orders',
        'spent' => 'Most spent',
        'return_rate' => 'Highest return rate',
        'name' => 'Name (A–Z)',
    ];

    private const RETURN_RATE_SQL = 'returned_count / NULLIF(delivered_count + returned_count, 0)';

    /** @return Builder<Customer> */
    public function query(string $search = '', string $filter = '', string $sort = ''): Builder
    {
        $term = trim($search);
        $phone = Phone::normalize($term);

        $query = Customer::query()
            ->when($term !== '', fn ($q) => $q->where(fn ($q) => $q
                ->when($phone, fn ($q) => $q->where('phone', $phone))
                ->orWhere('name', 'like', '%'.$term.'%')
                ->orWhere('email', 'like', '%'.$term.'%')))
            ->when($filter === 'new', fn ($q) => $q->where('created_at', '>=', now()->startOfMonth()))
            ->when($filter === 'repeat', fn ($q) => $q->where('delivered_count', '>=', 2))
            ->when($filter === 'returns', fn ($q) => $q->where('returned_count', '>', 0))
            ->when($filter === 'high_returns', fn ($q) => $q->where('returned_count', '>', 0)
                ->whereRaw(self::RETURN_RATE_SQL.' >= 0.3'))
            ->when($filter === 'never', fn ($q) => $q->where('orders_count', 0))
            ->when($filter === 'blocked', fn ($q) => $q->where('is_blocked', true));

        match ($sort) {
            'newest' => $query->latest('created_at'),
            'orders' => $query->orderByDesc('orders_count'),
            'spent' => $query->orderByDesc('total_spent'),
            'return_rate' => $query->orderByRaw('COALESCE('.self::RETURN_RATE_SQL.', -1) DESC')->orderByDesc('returned_count'),
            'name' => $query->orderBy('name'),
            default => $query->orderByRaw('last_order_at IS NULL')->orderByDesc('last_order_at')->latest('created_at'),
        };

        return $query->orderByDesc('id');
    }

    /** @return array{total: int, new: int, repeat_percent: int|null, blocked: int} */
    public function stats(): array
    {
        $row = Customer::query()->toBase()->selectRaw(
            'COUNT(*) AS total,
             SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END) AS new_month,
             SUM(CASE WHEN delivered_count >= 1 THEN 1 ELSE 0 END) AS buyers,
             SUM(CASE WHEN delivered_count >= 2 THEN 1 ELSE 0 END) AS repeaters',
            [now()->startOfMonth()],
        )->first();

        $blockedPhones = Customer::query()->where('is_blocked', true)->whereNotNull('phone')->pluck('phone')
            ->merge(BlocklistEntry::query()->current()->where('type', 'phone')->pluck('value'))
            ->unique()->count();
        $blockedWithoutPhone = Customer::query()->where('is_blocked', true)->whereNull('phone')->count();

        return [
            'total' => (int) $row->total,
            'new' => (int) $row->new_month,
            'repeat_percent' => (int) $row->buyers > 0 ? (int) round($row->repeaters * 100 / $row->buyers) : null,
            'blocked' => $blockedPhones + $blockedWithoutPhone,
        ];
    }
}
