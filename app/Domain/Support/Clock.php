<?php

namespace App\Domain\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/** Times of the day as people read them, in the page's language. */
final class Clock
{
    /** "16:30" → "4:30 pm" */
    public static function time(string|CarbonInterface $time): string
    {
        return (is_string($time) ? Carbon::parse($time) : $time)->translatedFormat('g:i a');
    }

    public static function range(string|CarbonInterface $from, string|CarbonInterface $until): string
    {
        return self::time($from).' – '.self::time($until);
    }

    /** "Today", "Tomorrow" or "Fri 25 Dec" */
    public static function day(CarbonInterface $day): string
    {
        return $day->isToday() ? __('Today') : ($day->isTomorrow() ? __('Tomorrow') : $day->translatedFormat('D j M'));
    }

    /** Late evening still belongs to the day: things that last "today" end at 5 in the morning. */
    public static function endOfShopDay(): Carbon
    {
        return now()->hour < 5 ? now()->setTime(5, 0) : now()->addDay()->setTime(5, 0);
    }
}
