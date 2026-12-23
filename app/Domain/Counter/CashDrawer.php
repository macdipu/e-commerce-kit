<?php

namespace App\Domain\Counter;

use App\Domain\Access\AuditLogger;
use App\Domain\Branches\Branches;
use App\Domain\Branches\Models\Branch;
use App\Domain\Counter\Models\CounterDrawer;
use App\Domain\Counter\Models\CounterReturn;
use App\Domain\Payments\Models\Payment;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Each cashier opens their own drawer with the cash already in it, sells (every sale belongs to the open drawer),
 * then counts the cash and closes it. Expected cash = cash at opening + cash taken − cash given back for returns;
 * the difference is kept.
 */
class CashDrawer
{
    public function __construct(private AuditLogger $audit) {}

    public static function openFor(User $cashier): ?CounterDrawer
    {
        return CounterDrawer::query()->where('user_id', $cashier->id)->where('is_open', true)->first();
    }

    /** @throws CounterException */
    public function open(User $cashier, int $openingCash, ?Branch $branch = null): CounterDrawer
    {
        $branch = Branches::of($cashier) ?? $branch;
        if ($branch && ! $branch->is_active) {
            throw new CounterException('This branch is switched off.');
        }
        if ($openingCash < 0) {
            throw new CounterException('Enter the cash in the drawer, or 0.');
        }
        try {
            $drawer = (new CounterDrawer)->forceFill(['user_id' => $cashier->id, 'is_open' => true, 'opened_at' => now(), 'opening_cash' => $openingCash, 'branch_id' => $branch?->key()]);
            $drawer->save();
        } catch (UniqueConstraintViolationException) {
            throw new CounterException('Your drawer is already open.');
        }
        $this->audit->log('counter.drawer_opened', $drawer, [], ['opening_cash' => $openingCash]);

        return $drawer;
    }

    /**
     * What the drawer took, by payment method (poisha), and the cash that should be in it.
     *
     * @return array{sales: int, methods: array<string, int>, cash: int, returned: array<string, int>, expected: int}
     */
    public function totals(CounterDrawer $drawer): array
    {
        $rows = Payment::query()->join('orders', 'orders.id', '=', 'payments.order_id')
            ->where('orders.counter_drawer_id', $drawer->id)->where('payments.gateway', Payment::COUNTER)
            ->whereIn('payments.status', ['paid', 'refunded'])
            ->groupBy('payments.purpose')->selectRaw('payments.purpose as purpose, sum(payments.amount) as amount')
            ->pluck('amount', 'purpose');
        $methods = [];
        foreach (SellAtCounter::METHODS as $key => $label) {
            $methods[$key] = (int) ($rows['counter_'.$key] ?? 0);
        }

        $back = CounterReturn::query()->where('counter_drawer_id', $drawer->id)->groupBy('method')->selectRaw('method, sum(amount) as amount')->pluck('amount', 'method');
        $returned = [];
        foreach (SellAtCounter::METHODS as $key => $label) {
            $returned[$key] = (int) ($back[$key] ?? 0);
        }

        return [
            'sales' => $drawer->orders()->count(),
            'methods' => $methods,
            'cash' => $methods['cash'],
            'returned' => $returned,
            'expected' => max(0, $drawer->opening_cash + $methods['cash'] - $returned['cash']),
        ];
    }

    /**
     * Count and close. A difference needs a few words of why.
     *
     * @throws CounterException
     */
    public function close(CounterDrawer $drawer, int $counted, ?string $note, User $by): CounterDrawer
    {
        if ($counted < 0) {
            throw new CounterException('Enter the cash you counted.');
        }

        return DB::transaction(function () use ($drawer, $counted, $note, $by) {
            $locked = CounterDrawer::query()->whereKey($drawer->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isOpen()) {
                throw new CounterException('This drawer is already closed.');
            }
            $expected = $this->totals($locked)['expected'];
            $note = trim((string) $note);
            if ($counted !== $expected && $note === '') {
                throw new CounterException('The cash is not what it should be. Write a few words about why.');
            }
            $locked->forceFill([
                'is_open' => null, 'closed_at' => now(), 'closed_by' => $by->id,
                'expected_cash' => $expected, 'counted_cash' => $counted, 'note' => $note !== '' ? mb_substr($note, 0, 255) : null,
            ])->save();
            $this->audit->log('counter.drawer_closed', $locked, [], ['expected_cash' => $expected, 'counted_cash' => $counted, 'difference' => $counted - $expected]);

            return $locked;
        });
    }
}
