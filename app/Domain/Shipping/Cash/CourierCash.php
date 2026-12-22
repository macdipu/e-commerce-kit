<?php

namespace App\Domain\Shipping\Cash;

use App\Domain\Access\AuditLogger;
use App\Domain\Payments\Gateways\PaymentException;
use App\Domain\Payments\PaymentService;
use App\Domain\Shipping\Enums\PayoutLineState;
use App\Domain\Shipping\Enums\ShipmentStatus;
use App\Domain\Shipping\Models\CourierPayout;
use App\Domain\Shipping\Models\CourierPayoutLine;
use App\Domain\Shipping\Models\Shipment;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Cash on delivery: what couriers collected, what they paid out and what they still owe.
 *
 *  - A payout is saved as a draft and compared with the parcels; nothing changes yet.
 *  - Confirming it records the cash as a payment on each order (PaymentService::recordCourierCash).
 *  - Lines of parcels this shop does not know, or that were paid before, never count.
 *  - A confirmed payout can be undone when it was wrong.
 */
class CourierCash
{
    /** Cash not paid out this many days after the delivery is late. */
    public const LATE_DAYS = 7;

    private const DELIVERED = [ShipmentStatus::Delivered->value, ShipmentStatus::PartialDelivered->value];

    private const PAID_SQL = '(SELECT COALESCE(SUM(l.collected), 0) FROM courier_payout_lines l WHERE l.shipment_id = shipments.id AND l.posted = 1)';

    public const DATE_SQL = 'COALESCE(shipments.delivered_at, shipments.booked_at, shipments.created_at)';

    public function __construct(private PaymentService $payments, private AuditLogger $audit) {}

    /**
     * Delivered parcels whose cash has not (fully) been paid out, with `owed` in poisha.
     * A partly delivered parcel is settled by its first payout, because the courier then
     * collects less than the order's amount.
     *
     * @return Builder<Shipment>
     */
    public static function owed(): Builder
    {
        $from = self::countFrom();

        return Shipment::query()->select('shipments.*')
            ->selectRaw('shipments.cod_amount - '.self::PAID_SQL.' AS owed')
            ->whereIn('shipments.status', self::DELIVERED)
            ->where('shipments.is_active', true)
            ->whereRaw('shipments.cod_amount > '.self::PAID_SQL)
            ->whereNotExists(fn ($q) => $q->from('courier_payout_lines AS a')->whereColumn('a.shipment_id', 'shipments.id')->where('a.posted', true)
                ->where(fn ($w) => $w->whereNotNull('a.accepted_at')
                    ->orWhere(fn ($p) => $p->where('a.collected', '>', 0)->where('shipments.status', ShipmentStatus::PartialDelivered->value))))
            ->when($from, fn (Builder $q) => $q->whereRaw(self::DATE_SQL.' >= ?', [$from]));
    }

    /** Parcels delivered before this day are not followed (settled before the shop used this page). */
    public static function countFrom(): ?CarbonInterface
    {
        $date = (string) settings('couriers.cash_from', '');

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 ? Carbon::parse($date)->startOfDay() : null;
    }

    /**
     * @param  list<array{ref: string, collected: int, fee: int}>  $lines
     *
     * @throws PayoutException
     */
    public function draft(string $courier, ?string $reference, CarbonInterface $paidOn, int $received, array $lines, User $by): CourierPayout
    {
        if ($lines === []) {
            throw new PayoutException('There are no parcels in this list.');
        }
        $payout = DB::transaction(function () use ($courier, $reference, $paidOn, $received, $lines, $by) {
            $payout = (new CourierPayout)->forceFill([
                'courier' => $courier, 'reference' => $reference, 'paid_on' => $paidOn->toDateString(),
                'received_amount' => $received, 'status' => 'draft', 'created_by' => $by->id,
            ]);
            $payout->save();
            $found = $this->findParcels($courier, array_column($lines, 'ref'));
            foreach (array_chunk($lines, 200) as $chunk) {
                CourierPayoutLine::query()->insert(array_map(fn (array $l) => [
                    'courier_payout_id' => $payout->id, 'parcel_ref' => $l['ref'], 'shipment_id' => $found[mb_strtolower($l['ref'])] ?? null,
                    'collected' => $l['collected'], 'fee' => $l['fee'], 'created_at' => now(), 'updated_at' => now(),
                ], $chunk));
            }
            $this->compare($payout);

            return $payout;
        });
        $this->audit->log('courier_payout.created', $payout, [], ['courier' => $courier, 'reference' => $reference, 'received' => $received, 'parcels' => count($lines)]);

        return $payout;
    }

    /**
     * Parcel numbers → shipment ids: the courier's number first, then its tracking code, then our order number.
     *
     * @param  list<string>  $refs
     * @return array<string, int>
     */
    private function findParcels(string $courier, array $refs): array
    {
        $found = [];
        foreach (array_chunk($refs, 300) as $chunk) {
            $parcels = Shipment::query()->where('courier', $courier)
                ->where(fn (Builder $q) => $q->whereIn('consignment_id', $chunk)->orWhereIn('tracking_code', $chunk)
                    ->orWhereHas('order', fn (Builder $o) => $o->whereIn('order_number', $chunk)))
                ->with('order:id,order_number')
                // A cancelled booking of the same order never wins from the real parcel.
                ->orderByDesc('is_active')->orderByDesc('id')->get();
            foreach ([fn ($s) => $s->order?->order_number, fn ($s) => $s->tracking_code, fn ($s) => $s->consignment_id] as $name) {
                $names = [];
                foreach ($parcels as $parcel) {
                    if (filled($key = $name($parcel))) {
                        $names[mb_strtolower((string) $key)] ??= $parcel->id;
                    }
                }
                $found = array_replace($found, $names); // later names are stronger
            }
        }

        return $found;
    }

    /**
     * Compares every line of a draft with its parcel. Run again when the draft is opened and
     * confirmed, because another payout may have been confirmed in between.
     *
     * @return Collection<int, CourierPayoutLine>
     */
    public function compare(CourierPayout $payout, bool $lock = false): Collection
    {
        $lines = $payout->lines()->orderBy('id')->get();
        $ids = $lines->pluck('shipment_id')->filter()->unique()->sort()->values();
        // Locked parcels: two payouts with the same parcel are confirmed one after the other,
        // and the second one sees what the first one paid.
        $parcels = Shipment::query()->whereIn('id', $ids)->orderBy('id')->when($lock, fn ($q) => $q->lockForUpdate())->get()->keyBy('id');
        $before = CourierPayoutLine::query()->whereIn('shipment_id', $ids)->where('posted', true)->where('courier_payout_id', '!=', $payout->id)
            ->when($lock, fn ($q) => $q->lockForUpdate())->get(['id', 'shipment_id', 'collected'])->groupBy('shipment_id');

        $seen = [];
        foreach ($lines as $line) {
            $parcel = $parcels->get($line->shipment_id);
            $paid = $before->get($line->shipment_id);
            $line->expected = $parcel ? max(0, $parcel->cod_amount - (int) $paid?->sum('collected')) : 0;
            $line->state = match (true) {
                $parcel === null => PayoutLineState::Unknown,
                isset($seen[$parcel->id]) => PayoutLineState::Already, // e.g. listed by tracking code and by order number
                default => self::state($line, $parcel, $paid !== null),
            };
            if ($parcel) {
                $seen[$parcel->id] = true;
            }
            if ($line->isDirty()) {
                $line->save();
            }
            $parcel ? $line->setRelation('shipment', $parcel) : null;
        }

        return $lines;
    }

    private static function state(CourierPayoutLine $line, Shipment $parcel, bool $paidBefore): PayoutLineState
    {
        if ($line->collected === 0) {
            $delivered = in_array($parcel->status->value, self::DELIVERED, true);

            return $delivered && $line->expected > 0 && ! $paidBefore ? PayoutLineState::Short : PayoutLineState::Charge;
        }

        return match (true) {
            $paidBefore && $line->collected > $line->expected => PayoutLineState::Already,
            $line->collected > $line->expected => PayoutLineState::Over,
            $line->collected < $line->expected => PayoutLineState::Short,
            default => PayoutLineState::Ok,
        };
    }

    /**
     * Records the cash on the orders.
     *
     * @throws PayoutException
     */
    public function confirm(CourierPayout $payout, User $by, string $courierName, ?string $note = null): CourierPayout
    {
        $payout = DB::transaction(function () use ($payout, $by, $courierName, $note) {
            $locked = CourierPayout::query()->whereKey($payout->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isDraft()) {
                throw new PayoutException('This payout is already confirmed.');
            }
            $lines = $this->compare($locked, lock: true);
            if ($lines->isEmpty()) {
                throw new PayoutException('There are no parcels in this payout.');
            }
            $loose = $lines->reject(fn (CourierPayoutLine $l) => $l->state->counts())->count();
            if (blank($note) && ($loose > 0 || $lines->sum('collected') - $lines->sum('fee') !== $locked->received_amount)) {
                throw new PayoutException('The payout does not add up. Correct it, or write a note that explains the difference.');
            }

            // Orders in one fixed order, so two confirmations never wait for each other.
            foreach ($lines->filter(fn (CourierPayoutLine $l) => $l->state->counts())->sortBy(fn (CourierPayoutLine $l) => $l->shipment->order_id) as $line) {
                $line->posted = true;
                if ($line->collected > 0) {
                    $line->payment_id = $this->payments->recordCourierCash($line->shipment, $line->collected, 'CC'.$locked->id.'-'.$line->shipment_id, $courierName, $locked->reference, $by)->id;
                }
                $line->save();
            }
            $locked->forceFill(['status' => 'confirmed', 'note' => $note, 'confirmed_by' => $by->id, 'confirmed_at' => now()])->save();

            return $locked;
        }, attempts: 3);
        $this->audit->log('courier_payout.confirmed', $payout, [], ['courier' => $payout->courier, 'reference' => $payout->reference, 'received' => $payout->received_amount, 'note' => $note]);

        return $payout;
    }

    /**
     * Takes a confirmed payout back to a draft and the cash off the orders.
     *
     * @throws PayoutException
     */
    public function undo(CourierPayout $payout, User $by): CourierPayout
    {
        $payout = DB::transaction(function () use ($payout, $by) {
            $locked = CourierPayout::query()->whereKey($payout->id)->lockForUpdate()->firstOrFail();
            if ($locked->isDraft()) {
                throw new PayoutException('This payout is not confirmed.');
            }
            $lines = $locked->lines()->where('posted', true)->with('payment')->lockForUpdate()->get();
            foreach ($lines->sortBy(fn (CourierPayoutLine $l) => $l->payment?->order_id) as $line) {
                try {
                    if ($line->payment) {
                        $this->payments->voidCourierCash($line->payment, $by);
                    }
                } catch (PaymentException $e) {
                    throw new PayoutException("Parcel {$line->parcel_ref}: ".$e->getMessage());
                }
                $line->forceFill(['posted' => false, 'payment_id' => null, 'accepted_at' => null])->save();
            }
            $locked->forceFill(['status' => 'draft', 'confirmed_by' => null, 'confirmed_at' => null])->save();
            $this->compare($locked);

            return $locked;
        }, attempts: 3);
        $this->audit->log('courier_payout.undone', $payout, [], ['courier' => $payout->courier, 'reference' => $payout->reference]);

        return $payout;
    }

    /** Staff expect no more money for a parcel that was paid short (or change their mind). */
    public function accept(CourierPayoutLine $line, bool $accepted): void
    {
        if (! $line->posted || $line->state !== PayoutLineState::Short) {
            throw new PayoutException('Only a short payment that is confirmed can be accepted.');
        }
        $line->forceFill(['accepted_at' => $accepted ? now() : null])->save();
        $this->audit->log($accepted ? 'courier_payout.short_accepted' : 'courier_payout.short_reopened', $line->payout, [], ['parcel' => $line->parcel_ref, 'short' => $line->expected - $line->collected]);
    }
}
