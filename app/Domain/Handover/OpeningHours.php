<?php

namespace App\Domain\Handover;

use App\Domain\ShopTypes\Modules;
use App\Domain\Support\Clock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

/**
 * When customers can order (Settings → Opening & times). Staff can always add an order. Nothing is limited until
 * the owner fills in the week. Closing before opening means past midnight: 18:00 to 02:00.
 */
final class OpeningHours
{
    public const DAYS = [6 => 'Saturday', 0 => 'Sunday', 1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday'];

    /** @return array<int, array{0: string, 1: string}> weekday => [opens, closes]; a missing day is closed */
    public static function week(): array
    {
        return Modules::on('restaurant') ? array_filter((array) settings('hours.week', [])) : [];
    }

    /** "Stop taking orders", pressed by staff: until the morning at most, so nobody forgets to open again. */
    public static function paused(): bool
    {
        $until = Modules::on('restaurant') ? settings('hours.paused_until') : null;

        return $until !== null && Carbon::parse($until)->isFuture();
    }

    public static function isOpen(?CarbonImmutable $at = null): bool
    {
        if (self::paused()) {
            return false;
        }
        $week = self::week();
        if ($week === []) {
            return true;
        }
        $at ??= CarbonImmutable::now();
        foreach ([$at, $at->subDay()] as $day) {
            [$from, $until] = self::on($day) ?? [null, null];
            if ($from && $at >= $from && $at < $until) {
                return true;
            }
        }

        return false;
    }

    /** When it opens next, or null when that is not known. */
    public static function opensAt(): ?CarbonImmutable
    {
        $now = self::paused() ? CarbonImmutable::parse(settings('hours.paused_until')) : CarbonImmutable::now();
        for ($i = -1; $i <= 7; $i++) {
            [$from, $until] = self::on($now->addDays($i)) ?? [null, null];
            if ($from && $until > $now) {
                return $from->max($now);
            }
        }

        return null;
    }

    public static function closedMessage(): string
    {
        $next = self::opensAt();

        return $next === null ? __('We are not taking orders right now.')
            : __('We are closed now. We open again: :time.', ['time' => Clock::day($next).', '.Clock::time($next)]);
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable}|null */
    private static function on(CarbonImmutable $day): ?array
    {
        $hours = self::week()[$day->dayOfWeek] ?? null;
        if (! $hours) {
            return null;
        }
        $from = $day->setTimeFromTimeString($hours[0]);
        $until = $day->setTimeFromTimeString($hours[1]);

        return [$from, $until <= $from ? $until->addDay() : $until];
    }
}
