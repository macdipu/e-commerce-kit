<?php

namespace App\Domain\Resources;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Measures one request or background job and adds it to the current ten minutes.
 * Works on any hosting: it uses only what PHP knows about itself. One small write per
 * request, made after the visitor already has the page. Nothing personal is kept.
 */
class UsageMeter
{
    public const SLOT_MINUTES = 10;

    /** A page that takes longer than this feels slow (milliseconds). */
    public const SLOW_MS = 2000;

    private float $startedAt = 0;

    private float $cpuAt = 0;

    private float $dbMs = 0;

    private int $queries = 0;

    public function start(?float $at = null): void
    {
        $this->startedAt = $at ?? microtime(true);
        $this->cpuAt = self::cpuMs();
        $this->dbMs = 0;
        $this->queries = 0;
    }

    public function query(float $ms): void
    {
        $this->dbMs += $ms;
        $this->queries++;
    }

    /** @param  string|null  $visitor  a code for the person (not for staff, bots or jobs) */
    public function record(Area $area, bool $error = false, ?string $visitor = null): void
    {
        if ($this->startedAt <= 0) {
            return;
        }
        $total = max(0, (int) round((microtime(true) - $this->startedAt) * 1000));
        $row = [
            'slot' => self::slot(now())->toDateTimeString(),
            'area' => $area->value,
            'requests' => 1,
            'visitors' => 0,
            'total_ms' => $total,
            'cpu_ms' => min($total, max(0, (int) round(self::cpuMs() - $this->cpuAt))),
            'db_ms' => min($total, (int) round($this->dbMs)),
            'queries' => $this->queries,
            'max_ms' => $total,
            'max_memory_kb' => (int) (memory_get_peak_usage(true) / 1024),
            'slow' => $area !== Area::Background && $total > self::SLOW_MS ? 1 : 0, // nobody waits for a background job
            'errors' => $error ? 1 : 0,
        ];
        $this->startedAt = 0;

        try {
            if ($visitor !== null) {
                $row['visitors'] = DB::table('resource_visitors')->insertOrIgnore(['slot' => $row['slot'], 'visitor' => $visitor]);
            }
            $add = [];
            foreach (['requests', 'visitors', 'total_ms', 'cpu_ms', 'db_ms', 'queries', 'slow', 'errors'] as $column) {
                $add[$column] = DB::raw("`$column` + ".(int) $row[$column]);
            }
            foreach (['max_ms', 'max_memory_kb'] as $column) {
                $add[$column] = DB::raw("greatest(`$column`, ".(int) $row[$column].')');
            }
            DB::table('resource_usage')->upsert([$row], ['slot', 'area'], $add);
        } catch (Throwable) {
            // Measuring must never disturb the shop (for example while an update adds the tables).
        }
    }

    public static function slot(Carbon $at): Carbon
    {
        return $at->copy()->startOfMinute()->subMinutes($at->minute % self::SLOT_MINUTES);
    }

    private static function cpuMs(): float
    {
        $u = function_exists('getrusage') ? getrusage() : false;

        return $u ? ($u['ru_utime.tv_sec'] + $u['ru_stime.tv_sec']) * 1000 + ($u['ru_utime.tv_usec'] + $u['ru_stime.tv_usec']) / 1000 : 0;
    }
}
