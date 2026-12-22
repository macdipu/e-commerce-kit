<?php

namespace App\Domain\Resources;

use App\Domain\Orders\Models\Order;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Turns the measurements into what a shop owner wants to know: is the hosting big enough,
 * what uses the most, when was it busy and why, and what to do about it.
 */
class UsageReport
{
    /** Period => [label, hours back, hours per bar]. */
    public const PERIODS = ['day' => ['Last 24 hours', 24, 1], 'week' => ['Last 7 days', 168, 6], 'month' => ['Last 30 days', 720, 24]];

    public const FINE = 'fine';

    public const BUSY = 'busy';

    public const OVERLOADED = 'overloaded';

    private const SUMS = 'sum(requests) requests, sum(visitors) visitors, sum(total_ms) total_ms, sum(cpu_ms) cpu_ms, sum(db_ms) db_ms, max(max_ms) max_ms, max(max_memory_kb) max_memory_kb, sum(slow) slow, sum(errors) errors';

    public function __construct(private ServerProbe $probe) {}

    /** On shared hosting the server's load, memory and disk belong to everyone on it, not to this shop. */
    public static function shared(): bool
    {
        return match (settings('resources.hosting', 'auto')) {
            'shared' => true,
            'own' => false,
            default => (bool) config('hellosquare.queue_via_cron'),
        };
    }

    /** @return array<string, mixed> */
    public function build(string $period): array
    {
        [$label, $hours, $step] = self::PERIODS[$period] ?? self::PERIODS['day'];
        $from = $step === 1 ? now()->subHours($hours - 1)->startOfHour() : now()->subHours($hours - $step)->startOfDay();

        $slots = DB::table('resource_usage')->where('slot', '>=', $from)->selectRaw('slot, '.self::SUMS)->groupBy('slot')->orderBy('slot')->get();
        $areas = DB::table('resource_usage')->where('slot', '>=', $from)->selectRaw('area, '.self::SUMS)->groupBy('area')->orderByDesc('total_ms')->get();
        $totals = $this->totals($slots);
        $now = $this->probe->sample();
        $last = DB::table('resource_samples')->latest('taken_at')->value('taken_at');
        $signals = $this->signals($now);
        $moments = $this->moments($slots);

        return [
            'label' => $label,
            'totals' => $totals,
            'bars' => $this->bars($slots, $from, $step),
            'areas' => $this->areas($areas, max(1, $totals['total_ms'])),
            'split' => $this->split($totals),
            'moments' => $moments,
            'now' => $now,
            'signals' => $signals,
            'state' => collect([self::OVERLOADED, self::BUSY])->first(fn ($s) => in_array($s, array_column($signals, 'state'), true), self::FINE),
            'storage' => $this->storageParts(),
            'advice' => $this->advice($signals, $totals, $areas, $moments),
            'schedulerOk' => $last !== null && Carbon::parse($last)->gt(now()->subMinutes(20)),
            'shared' => self::shared(),
        ];
    }

    /** @return array{requests: int, total_ms: int, cpu_ms: int, db_ms: int, slow: int, errors: int, visitors_peak: int, memory_mb: int, average_ms: int} */
    private function totals(Collection $slots): array
    {
        $requests = (int) $slots->sum('requests');

        return [
            'requests' => $requests,
            'total_ms' => (int) $slots->sum('total_ms'),
            'cpu_ms' => (int) $slots->sum('cpu_ms'),
            'db_ms' => (int) $slots->sum('db_ms'),
            'slow' => (int) $slots->sum('slow'),
            'errors' => (int) $slots->sum('errors'),
            'visitors_peak' => (int) $slots->max('visitors'),
            'memory_mb' => (int) round(((int) $slots->max('max_memory_kb')) / 1024),
            'average_ms' => $requests ? (int) round($slots->sum('total_ms') / $requests) : 0,
        ];
    }

    /**
     * One entry per bar of the charts, empty hours included.
     *
     * @return list<array{at: Carbon, label: string, seconds: float, visitors: int, requests: int, average_ms: int}>
     */
    private function bars(Collection $slots, Carbon $from, int $step): array
    {
        $bars = [];
        for ($at = $from->copy(); $at->lte(now()); $at->addHours($step)) {
            $bars[] = ['at' => $at->copy(), 'end' => $at->copy()->addHours($step), 'total' => 0, 'visitors' => 0, 'requests' => 0];
        }
        foreach ($slots as $slot) {
            $i = (int) floor($from->diffInMinutes(Carbon::parse($slot->slot)) / 60 / $step);
            if (isset($bars[$i])) {
                $bars[$i]['total'] += (int) $slot->total_ms;
                $bars[$i]['requests'] += (int) $slot->requests;
                $bars[$i]['visitors'] = max($bars[$i]['visitors'], (int) $slot->visitors);
            }
        }

        return array_map(fn (array $b) => [
            'at' => $b['at'],
            'label' => $step === 24 ? $b['at']->format('D, j M') : $b['at']->format('j M, g a').' – '.$b['end']->format('g a'),
            'seconds' => round($b['total'] / 1000, 1),
            'visitors' => $b['visitors'],
            'requests' => $b['requests'],
            'average_ms' => $b['requests'] ? (int) round($b['total'] / $b['requests']) : 0,
        ], $bars);
    }

    /** @return list<array{label: string, percent: int, requests: int, average_ms: int, slow: int}> */
    private function areas(Collection $areas, int $total): array
    {
        return $areas->map(fn (stdClass $a) => [
            'label' => Area::tryFrom($a->area)?->label() ?? $a->area,
            'percent' => (int) round($a->total_ms / $total * 100),
            'requests' => (int) $a->requests,
            'average_ms' => (int) round($a->total_ms / max(1, $a->requests)),
            'slow' => (int) $a->slow,
        ])->values()->all();
    }

    /** @return array<string, int> percent of the time spent in program code, in the database and waiting */
    private function split(array $t): array
    {
        if ($t['total_ms'] === 0) {
            return [];
        }
        $database = (int) round($t['db_ms'] / $t['total_ms'] * 100);
        $code = min(100 - $database, (int) round($t['cpu_ms'] / $t['total_ms'] * 100));

        return ['Program code' => $code, 'Database' => $database, 'Waiting (couriers, payment and SMS services, disk)' => 100 - $code - $database];
    }

    /**
     * The times that stood out: much more work than usual, or pages that were slow or failed.
     *
     * @return list<array<string, mixed>>
     */
    private function moments(Collection $slots): array
    {
        $usual = (float) ($slots->median('total_ms') ?? 0);
        $hot = $slots->filter(fn (stdClass $s) => ($s->total_ms >= 30000 && $s->total_ms >= $usual * 3) || $s->slow >= 5 || $s->errors >= 5)->values();

        $groups = [];
        foreach ($hot as $slot) {
            $at = Carbon::parse($slot->slot);
            $i = count($groups) - 1;
            if ($i >= 0 && $groups[$i]['to']->gte($at)) {
                $groups[$i]['to'] = $at->copy()->addMinutes(UsageMeter::SLOT_MINUTES);
                $groups[$i]['slots'][] = $slot;
            } else {
                $groups[] = ['from' => $at, 'to' => $at->copy()->addMinutes(UsageMeter::SLOT_MINUTES), 'slots' => [$slot]];
            }
        }

        return collect($groups)->sortByDesc(fn (array $g) => collect($g['slots'])->sum('total_ms'))->take(6)->sortByDesc('from')
            ->map(function (array $g) use ($usual): array {
                $rows = collect($g['slots']);
                $areas = DB::table('resource_usage')->where('slot', '>=', $g['from'])->where('slot', '<', $g['to'])
                    ->selectRaw('area, sum(total_ms) total_ms, sum(requests) requests')->groupBy('area')->orderByDesc('total_ms')->get();
                $load = DB::table('resource_samples')->where('taken_at', '>=', $g['from'])->where('taken_at', '<', $g['to'])->selectRaw('max(`load` / nullif(cores, 0)) as busy')->value('busy');
                $total = max(1, (int) $rows->sum('total_ms'));
                $requests = (int) $rows->sum('requests');
                $errors = (int) $rows->sum('errors');
                $slow = (int) $rows->sum('slow');

                return [
                    'from' => $g['from'], 'to' => $g['to'],
                    'visitors' => (int) $rows->max('visitors'),
                    'requests' => $requests,
                    'orders' => Order::query()->where('placed_at', '>=', $g['from'])->where('placed_at', '<', $g['to'])->count(),
                    'times' => $usual > 0 ? round($rows->max('total_ms') / $usual, 1) : null,
                    'average_ms' => (int) round($total / max(1, $requests)),
                    'doing' => $areas->take(3)->map(fn (stdClass $a) => ['label' => Area::tryFrom($a->area)?->label() ?? $a->area, 'percent' => (int) round($a->total_ms / $total * 100), 'requests' => (int) $a->requests])->all(),
                    'slow' => $slow, 'errors' => $errors,
                    'load' => ! self::shared() && $load !== null ? (int) round($load * 100) : null,
                    'state' => match (true) {
                        $errors >= 5 || $slow >= max(5, $requests * .1) || (! self::shared() && $load !== null && $load >= 1) => self::OVERLOADED,
                        $slow > 0 => self::BUSY,
                        default => self::FINE,
                    },
                ];
            })->values()->all();
    }

    /**
     * Each thing that can run out, how full it is now, and its state.
     *
     * @return array<string, array{label: string, percent: int|null, text: string, state: string}>
     */
    private function signals(array $now): array
    {
        $hour = DB::table('resource_usage')->where('slot', '>=', now()->subHour())->where('area', '!=', Area::Background->value)->selectRaw(self::SUMS)->first();
        $requests = (int) ($hour->requests ?? 0);
        $average = $requests ? (int) round($hour->total_ms / $requests) : 0;
        $level = fn (float $value, float $busy, float $full): string => $value >= $full ? self::OVERLOADED : ($value >= $busy ? self::BUSY : self::FINE);
        $signals = [];

        $signals['speed'] = [
            'label' => 'Page speed (last hour)', 'percent' => null,
            'text' => $requests ? self::seconds($average).' on average' : 'No visits in the last hour',
            'state' => $requests >= 20 ? $level($average, 1000, 2000) : self::FINE,
        ];
        if (! self::shared()) {
            if ($now['load'] !== null && $now['cores']) {
                $busy = $now['load'] / $now['cores'] * 100;
                $signals['cpu'] = ['label' => 'Processor', 'percent' => (int) round($busy), 'text' => $now['cores'].' '.($now['cores'] === 1 ? 'core' : 'cores'), 'state' => $level($busy, 70, 100)];
            }
            if ($now['memory_total_mb']) {
                $used = $now['memory_used_mb'] / $now['memory_total_mb'] * 100;
                $signals['memory'] = ['label' => 'Memory', 'percent' => (int) round($used), 'text' => self::size($now['memory_used_mb'] * 1048576).' of '.self::size($now['memory_total_mb'] * 1048576), 'state' => $level($used, 80, 92)];
            }
        }
        if ($disk = $this->disk($now)) {
            $signals['disk'] = $disk + ['state' => $level($disk['percent'] ?? 0, 80, 92)];
        }
        if ($now['queue_waiting'] > 100) {
            $signals['queue'] = ['label' => 'Waiting jobs', 'percent' => null, 'text' => number_format($now['queue_waiting']).' SMS, e-mails and syncs in line', 'state' => $level($now['queue_waiting'], 100, 1000)];
        }

        return $signals;
    }

    /** @return array{label: string, percent: int|null, text: string}|null */
    private function disk(array $now): ?array
    {
        $own = array_sum($this->probe->storage()['parts'] ?? []);
        $plan = (float) settings('resources.disk_limit_gb', 0) * 1073741824;
        if ($plan > 0 && $own > 0) {
            return ['label' => 'Storage', 'percent' => (int) round($own / $plan * 100), 'text' => self::size($own).' of your '.self::size($plan).' plan'];
        }
        if (! self::shared() && $now['disk_total_mb']) {
            return ['label' => 'Storage', 'percent' => (int) round($now['disk_used_mb'] / $now['disk_total_mb'] * 100), 'text' => self::size($now['disk_used_mb'] * 1048576).' of '.self::size($now['disk_total_mb'] * 1048576)];
        }

        return $own > 0 ? ['label' => 'Storage', 'percent' => null, 'text' => self::size($own).' used by the shop'] : null;
    }

    /** @return array{measured_at: Carbon, total: int, parts: list<array{label: string, bytes: int, percent: int}>}|null */
    private function storageParts(): ?array
    {
        if (! $storage = $this->probe->storage()) {
            return null;
        }
        $total = max(1, array_sum($storage['parts']));

        return [
            'measured_at' => Carbon::parse($storage['measured_at']),
            'total' => $total,
            'parts' => collect($storage['parts'])->filter(fn (int $bytes) => $bytes >= 1048576)->sortDesc()->map(fn (int $bytes, string $label) => ['label' => $label, 'bytes' => $bytes, 'percent' => (int) round($bytes / $total * 100)])->values()->all(),
        ];
    }

    /**
     * Plain next steps, most important first. Only what the measurements support.
     *
     * @return list<array{tone: string, title: string, text: string}>
     */
    private function advice(array $signals, array $t, Collection $areas, array $moments): array
    {
        $advice = [];
        $add = function (string $tone, string $title, string $text) use (&$advice): void {
            $advice[] = compact('tone', 'title', 'text');
        };
        $state = fn (string $key) => $signals[$key]['state'] ?? self::FINE;
        $share = fn (Area $area) => $t['total_ms'] ? ($areas->firstWhere('area', $area->value)->total_ms ?? 0) / $t['total_ms'] : 0;
        $waiting = $t['total_ms'] ? 1 - ($t['cpu_ms'] + $t['db_ms']) / $t['total_ms'] : 0;
        $slow = $t['requests'] >= 50 && ($t['slow'] / $t['requests'] >= .05 || $t['average_ms'] >= 1000);

        if ($state('disk') !== self::FINE) {
            $biggest = $this->storageParts()['parts'][0]['label'] ?? null;
            $add('bad', 'Storage is almost full', 'When it is full, orders and photos can no longer be saved.'.($biggest ? ' The biggest part of the shop is: '.lcfirst($biggest).'.' : '').' Remove what you do not need or take a plan with more storage.');
        }
        if ($state('memory') !== self::FINE) {
            $add('bad', 'Memory is almost full', 'The server can start refusing visitors. A plan with more memory (RAM) helps most.');
        }
        if ($state('cpu') !== self::FINE) {
            $add('bad', 'The processor is very busy', 'If this happens often, not only during a campaign, take a plan with more processor cores.');
        }
        if ($state('queue') !== self::FINE) {
            $add('bad', 'SMS and e-mails are waiting', 'Messages go out late. Ask your host whether the cron job or queue worker is running.');
        }
        if ($slow && $waiting >= .5) {
            $add('warn', 'Pages wait for outside services', 'Most of the time goes to waiting, often for a courier, payment or SMS service. A bigger plan will not make this faster.');
        } elseif ($slow && array_sum(array_column($moments, 'slow')) >= $t['slow'] * .8 && $t['slow'] > 0) {
            $add('warn', 'Pages were slow during a rush', 'Outside the busy times below, pages were quick. A bigger plan is only worth it if you expect such a rush again, for example before the next campaign.');
        } elseif ($slow) {
            $add('warn', 'Pages are often slow', self::shared()
                ? 'If this keeps happening, move to a bigger shared plan or a small VPS.'
                : 'If this keeps happening, a plan with a faster processor and more memory helps.');
        }
        if ($t['requests'] >= 200 && $share(Area::Bots) >= .3) {
            $add('warn', 'Bots use much of your hosting', (int) round($share(Area::Bots) * 100).'% of the work is for search engines and bots, not customers. A free service such as Cloudflare in front of the shop can block the bad ones.');
        }
        if ($t['requests'] >= 200 && $t['errors'] / $t['requests'] >= .01) {
            $add('bad', 'Some pages fail', number_format($t['errors']).' requests ended in an error in this period. Show this to your developer or host.');
        }
        if ($advice === []) {
            $t['requests'] < 200
                ? $add('good', 'Nothing to do yet', 'There is little traffic to judge so far. This page gets more useful after a few days.')
                : $add('good', 'Your present hosting is enough', 'Pages are quick and nothing is close to full. There is no need to pay for more right now.');
            if (! self::shared() && $t['requests'] >= 200 && ($most = $this->month()) !== null && $most['load'] < 20 && $most['memory'] < 45) {
                $add('good', 'A smaller plan may be enough', 'In the last 30 days the processor never passed '.$most['load'].'% and memory never passed '.$most['memory'].'%. Keep some room for campaigns before you go smaller.');
            }
        }

        return $advice;
    }

    /** @return array{load: int, memory: int}|null the highest values of the last 30 days, once there are two weeks of them */
    private function month(): ?array
    {
        $row = DB::table('resource_samples')->where('taken_at', '>=', now()->subDays(30))
            ->selectRaw('min(taken_at) first_at, max(`load` / nullif(cores, 0)) busy, max(memory_used_mb / nullif(memory_total_mb, 0)) memory')->first();
        if (! $row || $row->busy === null || $row->memory === null || Carbon::parse($row->first_at)->gt(now()->subDays(14))) {
            return null;
        }

        return ['load' => (int) ceil($row->busy * 100), 'memory' => (int) ceil($row->memory * 100)];
    }

    public static function size(float $bytes): string
    {
        return match (true) {
            $bytes >= 1073741824 => rtrim(rtrim(number_format($bytes / 1073741824, 1), '0'), '.').' GB',
            $bytes >= 1048576 => number_format($bytes / 1048576).' MB',
            default => number_format(max(0, $bytes) / 1024).' KB',
        };
    }

    public static function seconds(int $ms): string
    {
        return number_format($ms / 1000, $ms < 10000 ? 2 : 0).' s';
    }
}
