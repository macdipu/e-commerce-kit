<?php

namespace App\Domain\Messaging;

use App\Domain\Messaging\Jobs\SendTelegramNote;
use App\Domain\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Limits per day, week and month for each email and SMS account, and a monthly amount of money for all SMS together
 * (Settings → Email, Settings → SMS). An account that is full is passed over until its next day, week or month.
 *
 * A place is taken before a message is sent and given back when sending fails, one at a time, so messages sent at the
 * same second cannot pass a limit. A part of every limit is kept for urgent messages: SMS codes, password resets.
 */
final class SendingLimits
{
    public const SMS = 'sms';

    public const MAIL = 'mail';

    public const PERIODS = ['day' => 'Today', 'week' => 'This week', 'month' => 'This month'];

    /** Carbon day number => name. */
    public const WEEK_STARTS = [6 => 'Saturday', 0 => 'Sunday', 1 => 'Monday'];

    public const SKIP = 'skip';

    public const WAIT = 'wait';

    /** Warning levels: getting near; full for ordinary messages; nothing at all can be sent. */
    public const NEAR = 1;

    public const FULL = 2;

    public const EMPTY = 3;

    /** The money budget, in the place of an account id. */
    public const BUDGET = '*';

    /** Starting values of the choices on the settings pages. */
    private const DEFAULTS = [
        self::SMS => ['limit_when_full' => self::SKIP, 'limit_reserve' => 20],
        self::MAIL => ['limit_when_full' => self::WAIT, 'limit_reserve' => 5],
        'both' => ['limit_wait_hours' => 24, 'limit_warn_at' => 80, 'limit_week_start' => 6, 'budget_month_day' => 1],
    ];

    private function __construct(private readonly string $channel) {}

    public static function sms(): self
    {
        return new self(self::SMS);
    }

    public static function mail(): self
    {
        return new self(self::MAIL);
    }

    public function choice(string $name): mixed
    {
        return settings($this->channel.'.'.$name, self::DEFAULTS[$this->channel][$name] ?? self::DEFAULTS['both'][$name] ?? null);
    }

    /** Ordinary messages wait for room instead of being skipped. */
    public function waits(): bool
    {
        return $this->choice('limit_when_full') === self::WAIT;
    }

    /** Messages older than this do not wait any longer. */
    public function waitingSince(): Carbon
    {
        return now()->subHours(max(1, (int) $this->choice('limit_wait_hours')));
    }

    /**
     * Takes room for one message, or returns null when the account (or the money) has none left.
     *
     * @param  array<string, mixed>  $row  the account
     * @param  int  $units  emails, or SMS parts
     */
    public function take(array $row, int $units = 1, bool $urgent = false): ?SendingPlace
    {
        $place = new SendingPlace((string) $row['id'], now()->toDateString(), $units, $units * (int) ($row['price'] ?? 0));
        if ($this->limits($row) === []) {
            $this->add($place);

            return $place;
        }

        $lock = Cache::lock('sending-limits:'.$this->channel, 10);
        try {
            $lock->block(5);
        } catch (LockTimeoutException) {
            return null;
        }
        try {
            if (! $this->fits($row, $units, $urgent)) {
                return null;
            }
            $this->add($place);
        } finally {
            $lock->release();
        }
        $this->warn($row);

        return $place;
    }

    public function giveBack(SendingPlace $place): void
    {
        DB::table('sending_usage')->where(['channel' => $this->channel, 'account' => $place->account, 'day' => $place->day])
            ->where('units', '>=', $place->units)->where('cost', '>=', $place->cost)
            ->update(['units' => DB::raw('units - '.$place->units), 'cost' => DB::raw('cost - '.$place->cost)]);
    }

    /** @param array<string, mixed> $row */
    public function fits(array $row, int $units = 1, bool $urgent = false): bool
    {
        foreach ($this->limits($row) as $limit) {
            $more = $limit['money'] ? $units * (int) ($row['price'] ?? 0) : $units;
            if ($limit['used'] + $more > ($urgent ? $limit['max'] : $limit['ordinary'])) {
                return false;
            }
        }

        return true;
    }

    /**
     * For the settings page: how much is used, and until when the account is full.
     *
     * @param  array<string, mixed>  $row
     * @return array{text: string, full: string|null, urgent: bool} full = no room for ordinary messages; urgent = codes and password resets still go out
     */
    public function status(array $row): array
    {
        $limits = array_filter($this->limits($row), fn (array $l) => ! $l['money']);
        $text = array_map(fn (array $l) => self::PERIODS[$l['period']].' '.$l['used'].' of '.$l['max'], $limits);
        if ($text === []) {
            $text = ['Today '.$this->used((string) $row['id'], now()).', no limit'];
        }
        $until = null;
        foreach ($this->limits($row) as $l) {
            $one = $l['money'] ? max(1, (int) ($row['price'] ?? 0)) : 1;
            if ($l['ordinary'] < $l['used'] + $one && (! $l['money'] || ($row['price'] ?? 0) > 0) && ($until === null || $l['ends']->gt($until))) {
                $until = $l['ends'];
            }
        }

        return [
            'text' => implode(' · ', $text),
            'full' => $until ? 'Full until '.($until->isTomorrow() ? 'tomorrow' : $until->format('j M')) : null,
            'urgent' => $until !== null && $this->fits($row, 1, true),
        ];
    }

    /**
     * The money budget of this month, or null when there is none.
     *
     * @return array{used: int, max: int, starts: CarbonInterface, ends: CarbonInterface}|null
     */
    public function budget(): ?array
    {
        $max = $this->channel === self::SMS ? (int) $this->choice('budget_month') : 0;
        if ($max <= 0) {
            return null;
        }
        [$from, $ends] = $this->span('month', (int) $this->choice('budget_month_day'));
        $used = (int) DB::table('sending_usage')->where('channel', $this->channel)->where('day', '>=', $from->toDateString())->sum('cost');

        return ['used' => $used, 'max' => $max, 'starts' => $from, 'ends' => $ends];
    }

    /** How many warnings hold now, and when the newest came (the bell in the admin panel). @return array{count: int, latest: int|null} */
    public function warnings(): array
    {
        $accounts = $this->channel === self::SMS ? AccountList::sms() : AccountList::mail();
        $count = 0;
        $seen = false;
        foreach ($accounts->all() as $row) {
            foreach ($row['on'] ? $this->limits($row) : [] as $limit) {
                if ($this->level($limit) !== 0 && ! ($limit['money'] && $seen)) {
                    $count++;
                    $seen = $seen || $limit['money'];
                }
            }
        }
        $latest = $count === 0 ? null : DB::table('sending_alerts')->where('channel', $this->channel)->max('created_at');

        return ['count' => $count, 'latest' => $latest === null ? null : (int) strtotime((string) $latest)];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return list<array{account: string, period: string, money: bool, max: int, ordinary: int, used: int, starts: CarbonInterface, ends: CarbonInterface}>
     */
    private function limits(array $row): array
    {
        $kept = max(0, min(90, (int) $this->choice('limit_reserve')));
        $ordinary = fn (int $max): int => $max - intdiv($max * $kept, 100);
        $out = [];
        foreach (array_keys(self::PERIODS) as $period) {
            $max = (int) ($row['limit_'.$period] ?? 0);
            if ($max > 0) {
                [$starts, $ends] = $this->span($period, (int) ($row['month_day'] ?? 1));
                $out[] = ['account' => (string) $row['id'], 'period' => $period, 'money' => false, 'max' => $max, 'ordinary' => $ordinary($max),
                    'used' => $this->used((string) $row['id'], $starts), 'starts' => $starts, 'ends' => $ends];
            }
        }
        if ($budget = $this->budget()) {
            $out[] = ['account' => self::BUDGET, 'period' => 'month', 'money' => true, 'ordinary' => $ordinary($budget['max'])] + $budget;
        }

        return $out;
    }

    private function used(string $account, CarbonInterface $from): int
    {
        return (int) DB::table('sending_usage')->where(['channel' => $this->channel, 'account' => $account])->where('day', '>=', $from->toDateString())->sum('units');
    }

    /** First day, and the first day after it. @return array{0: Carbon, 1: Carbon} */
    private function span(string $period, int $monthDay): array
    {
        $today = now()->startOfDay();
        if ($period === 'day') {
            return [$today, $today->copy()->addDay()];
        }
        if ($period === 'week') {
            $start = $today->copy()->subDays(($today->dayOfWeek - (int) $this->choice('limit_week_start') + 7) % 7);

            return [$start, $start->copy()->addDays(7)];
        }
        $day = max(1, min(28, $monthDay));
        $start = $today->copy()->setDay($day);
        if ($today->day < $day) {
            $start->subMonth();
        }

        return [$start, $start->copy()->addMonth()];
    }

    private function add(SendingPlace $place): void
    {
        DB::table('sending_usage')->upsert(
            [['channel' => $this->channel, 'account' => $place->account, 'day' => $place->day, 'units' => $place->units, 'cost' => $place->cost]],
            ['channel', 'account', 'day'],
            ['units' => DB::raw('units + '.$place->units), 'cost' => DB::raw('cost + '.$place->cost)],
        );
    }

    /** @param array{money: bool, max: int, ordinary: int, used: int} $limit */
    private function level(array $limit): int
    {
        return match (true) {
            $limit['used'] >= $limit['max'] => self::EMPTY,
            $limit['used'] >= $limit['ordinary'] => self::FULL,
            $limit['used'] * 100 >= $limit['ordinary'] * max(1, min(100, (int) $this->choice('limit_warn_at'))) => self::NEAR,
            default => 0,
        };
    }

    /** One warning per level and period. Never stops the message that caused it. @param array<string, mixed> $row */
    private function warn(array $row): void
    {
        try {
            foreach ($this->limits($row) as $limit) {
                $level = $this->level($limit);
                if ($level === 0 || DB::table('sending_alerts')->insertOrIgnore([
                    'channel' => $this->channel, 'account' => $limit['account'], 'period' => $limit['period'],
                    'starts_on' => $limit['starts']->toDateString(), 'level' => $level, 'created_at' => now(),
                ]) === 0) {
                    continue;
                }
                SendTelegramNote::dispatch('sending_limit', $this->warning($row, $limit, $level))->afterCommit();
            }
        } catch (Throwable $e) {
            Log::warning('Sending limit warning failed', ['channel' => $this->channel, 'error' => $e->getMessage()]);
        }
    }

    /** @param array<string, mixed> $row @param array<string, mixed> $limit */
    private function warning(array $row, array $limit, int $level): string
    {
        $sms = $this->channel === self::SMS;
        $name = $limit['money'] ? 'SMS budget' : ($sms ? 'SMS: ' : 'Email: ').($row['name'] ?? $row['host'] ?? '');
        $show = fn (int $n): string => $limit['money'] ? Money::format($n) : (string) $n;
        $what = match ($level) {
            self::NEAR => 'Almost full.',
            self::FULL => $sms ? 'Full for order messages. The rest is kept for verification codes.' : 'Full for order emails. The rest is kept for password resets.',
            default => 'Full. Nothing more is sent '.($limit['money'] ? 'by SMS' : 'through this account').'.',
        };

        return ($level === self::NEAR ? '⚠️' : '⛔').' <b>'.e($name).'</b>'."\n".$what."\n"
            .self::PERIODS[$limit['period']].': '.e($show($limit['used']).' of '.$show($limit['max'])).'. Starts again on '.$limit['ends']->format('j M').'.';
    }
}
