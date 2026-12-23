<?php

namespace App\Domain\Handover;

use App\Domain\Checkout\CheckoutException;
use App\Domain\Handover\Models\TimeSlot;
use App\Domain\Orders\Models\Order;
use App\Domain\ShopTypes\Modules;
use App\Domain\Support\Clock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Times a customer can choose for a delivery or pickup (Settings → Opening & times). A choice is a key,
 * "2026-12-24.3" (day and slot); it is worked out again on the server, and its places are counted under a lock.
 */
final class TimeSlots
{
    public const DEFAULTS = ['days_ahead' => 3, 'lead_minutes' => 60];

    public static function enabled(string $handover): bool
    {
        return Modules::on('slots') && in_array($handover, [Handover::DELIVERY, Handover::PICKUP], true) && TimeSlot::query()->whereIn('for', ['both', $handover])->exists();
    }

    /** Off: every customer must choose a time. */
    public static function asapAllowed(): bool
    {
        return (bool) settings('slots.asap', true);
    }

    /** @return array<string, array<string, array{label: string, full: bool}>> day => key => time */
    public static function choices(string $handover): array
    {
        if (! self::enabled($handover)) {
            return [];
        }
        $slots = TimeSlot::query()->whereIn('for', ['both', $handover])->orderBy('starts')->get();
        $taken = self::holding()->whereIn('time_slot_id', $slots->modelKeys())->where('wanted_from', '>=', now())
            ->toBase()->selectRaw('time_slot_id, wanted_from, count(*) as orders')->groupBy('time_slot_id', 'wanted_from')->get()
            ->mapWithKeys(fn (object $r) => [$r->time_slot_id.' '.$r->wanted_from => (int) $r->orders]);
        $out = [];
        for ($i = 0; $i <= self::setting('days_ahead'); $i++) {
            $day = CarbonImmutable::today()->addDays($i);
            foreach ($slots as $slot) {
                [$from] = self::times($slot, $day);
                if (! in_array($day->dayOfWeek, $slot->days, true) || $from < self::earliest()) {
                    continue;
                }
                $out[Clock::day($day)][$day->toDateString().'.'.$slot->id] = [
                    'label' => $slot->label(),
                    'full' => $slot->max_orders !== null && ($taken[$slot->id.' '.$from->toDateTimeString()] ?? 0) >= $slot->max_orders,
                ];
            }
        }

        return $out;
    }

    /**
     * Turn a choice into order columns. Call it inside a transaction: the slot stays locked until the order is saved.
     *
     * @return array{time_slot_id: int, wanted_from: CarbonImmutable, wanted_until: CarbonImmutable}
     *
     * @throws CheckoutException
     */
    public static function take(string $key, string $handover, ?Order $except = null): array
    {
        $gone = new CheckoutException(__('This time can no longer be chosen. Please pick another one.'));
        if (! self::enabled($handover) || ! preg_match('/^(\d{4}-\d{2}-\d{2})\.(\d{1,9})$/', $key, $m) || ! checkdate((int) substr($m[1], 5, 2), (int) substr($m[1], 8, 2), (int) substr($m[1], 0, 4))) {
            throw $gone;
        }
        $slot = TimeSlot::query()->whereIn('for', ['both', $handover])->lockForUpdate()->find((int) $m[2]);
        $day = CarbonImmutable::parse($m[1]);
        if (! $slot || ! in_array($day->dayOfWeek, $slot->days, true) || $day > CarbonImmutable::today()->addDays(self::setting('days_ahead'))) {
            throw $gone;
        }
        [$from, $until] = self::times($slot, $day);
        $taken = fn (): int => self::holding()->where('time_slot_id', $slot->id)->where('wanted_from', $from)->when($except, fn ($q) => $q->whereKeyNot($except->id))->count();
        if ($from < self::earliest() || ($slot->max_orders !== null && $taken() >= $slot->max_orders)) {
            throw $gone;
        }

        return ['time_slot_id' => $slot->id, 'wanted_from' => $from, 'wanted_until' => $until];
    }

    public static function setting(string $key): int
    {
        return max(0, (int) settings('slots.'.$key, self::DEFAULTS[$key]));
    }

    private static function earliest(): CarbonImmutable
    {
        return CarbonImmutable::now()->addMinutes(self::setting('lead_minutes'));
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private static function times(TimeSlot $slot, CarbonImmutable $day): array
    {
        return [$day->setTimeFromTimeString($slot->starts), $day->setTimeFromTimeString($slot->ends)];
    }

    /** Cancelled orders give their place back. @return \Illuminate\Database\Eloquent\Builder<Order> */
    private static function holding(): Builder
    {
        return Order::query()->whereNotIn('status', Order::NEVER_SENT);
    }
}
