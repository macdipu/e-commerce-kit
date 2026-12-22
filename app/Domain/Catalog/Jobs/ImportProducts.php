<?php

namespace App\Domain\Catalog\Jobs;

use App\Domain\Catalog\Import\ImportRunner;
use App\Domain\Catalog\Models\ProductImport;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Auth;

/**
 * Works through a product file for up to 20 seconds, then queues itself again: other jobs (SMS, emails)
 * get their turn, and shared hosting (queue run by cron, 50 seconds) copes with long files.
 */
class ImportProducts implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public const SECONDS = 20;

    public int $tries = 3;

    public int $timeout = 80;

    public function __construct(public int $importId)
    {
        $this->afterCommit();
    }

    public function handle(ImportRunner $runner): void
    {
        $import = ProductImport::query()->find($this->importId);
        if (! $import || $import->status !== ProductImport::RUNNING) {
            return;
        }

        // Stock history and the audit log name the person who started the import.
        $before = Auth::user();
        if ($import->user) {
            Auth::setUser($import->user);
        }
        try {
            $until = microtime(true) + self::SECONDS;
            do {
                $more = $runner->next($this->importId);
            } while ($more && microtime(true) < $until);
        } finally {
            $before ? Auth::setUser($before) : Auth::forgetUser();
        }
        if ($more) {
            self::dispatch($this->importId);
        }
    }

    public function failed(): void
    {
        ProductImport::query()->whereKey($this->importId)->where('status', ProductImport::RUNNING)
            ->update(['status' => ProductImport::STOPPED, 'finished_at' => now()]);
    }
}
