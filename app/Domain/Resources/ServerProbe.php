<?php

namespace App\Domain\Resources;

use FilesystemIterator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Throwable;

/**
 * What the server itself says: load, memory, disk, waiting jobs and what fills the storage.
 * Every value is null when the hosting does not let PHP read it (common on shared hosting).
 */
class ServerProbe
{
    public const STORAGE_KEY = 'resources.storage';

    /** @return array{load: float|null, cores: int|null, memory_used_mb: int|null, memory_total_mb: int|null, disk_used_mb: int|null, disk_total_mb: int|null, queue_waiting: int} */
    public function sample(): array
    {
        [$memoryUsed, $memoryTotal] = $this->memory();
        $free = @disk_free_space(base_path());
        $total = @disk_total_space(base_path());
        $load = function_exists('sys_getloadavg') ? @sys_getloadavg() : false;

        return [
            'load' => is_array($load) ? round((float) $load[1], 2) : null, // average of the last 5 minutes
            'cores' => $this->cores(),
            'memory_used_mb' => $memoryUsed,
            'memory_total_mb' => $memoryTotal,
            'disk_used_mb' => $free !== false && $total ? (int) (($total - $free) / 1048576) : null,
            'disk_total_mb' => $free !== false && $total ? (int) ($total / 1048576) : null,
            'queue_waiting' => $this->waitingJobs(),
        ];
    }

    /** @return array{measured_at: string, parts: array<string, int>}|null bytes per part, measured by the scheduler */
    public function storage(): ?array
    {
        return Cache::get(self::STORAGE_KEY);
    }

    /** @return array{measured_at: string, parts: array<string, int>} */
    public function measureStorage(): array
    {
        $app = storage_path('app');
        $public = $this->folder($app.'/public');
        $backups = $this->folder($app.'/updates') + $this->folder($app.'/backups');
        $logs = $this->folder(storage_path('logs'));
        $temporary = $this->folder(storage_path('framework'));
        $allStorage = $this->folder(storage_path());

        $result = ['measured_at' => now()->toIso8601String(), 'parts' => [
            'Photos and videos' => $public,
            'Database (orders, products, customers)' => $this->databaseBytes(),
            'Backups made before updates' => $backups,
            'Log files' => $logs,
            'Temporary files' => $temporary,
            'Other saved files' => max(0, $allStorage - $public - $backups - $logs - $temporary),
            'E-Commerce Kit program files' => max(0, $this->folder(base_path()) - $allStorage),
        ]];
        Cache::forever(self::STORAGE_KEY, $result);

        return $result;
    }

    private function databaseBytes(): int
    {
        try {
            return (int) DB::table('information_schema.tables')->where('table_schema', DB::getDatabaseName())->sum(DB::raw('data_length + index_length'));
        } catch (Throwable) {
            return 0;
        }
    }

    private function folder(string $path): int
    {
        if (! is_dir($path)) {
            return 0;
        }
        $bytes = 0;
        // Links are not followed (public/storage points back into storage).
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::LEAVES_ONLY, RecursiveIteratorIterator::CATCH_GET_CHILD);
        foreach ($files as $file) {
            try {
                $bytes += $file->isFile() && ! $file->isLink() ? $file->getSize() : 0;
            } catch (Throwable) {
                continue; // removed while counting
            }
        }

        return $bytes;
    }

    private function waitingJobs(): int
    {
        try {
            return DB::table('jobs')->where('available_at', '<=', now()->getTimestamp())->count();
        } catch (Throwable) {
            return 0;
        }
    }

    private function cores(): ?int
    {
        $count = substr_count((string) @file_get_contents('/proc/cpuinfo'), "\nprocessor") + (str_starts_with((string) @file_get_contents('/proc/cpuinfo', length: 9), 'processor') ? 1 : 0);

        return $count ?: ((int) getenv('NUMBER_OF_PROCESSORS') ?: null);
    }

    /** @return array{0: int|null, 1: int|null} */
    private function memory(): array
    {
        $info = (string) @file_get_contents('/proc/meminfo');
        if (preg_match('/MemTotal:\s+(\d+)/', $info, $total) && preg_match('/MemAvailable:\s+(\d+)/', $info, $free)) {
            return [(int) (((int) $total[1] - (int) $free[1]) / 1024), (int) ((int) $total[1] / 1024)];
        }

        return [null, null];
    }
}
