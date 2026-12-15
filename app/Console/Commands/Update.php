<?php

namespace App\Console\Commands;

use App\Domain\Updates\Manifest;
use App\Domain\Updates\Updater;
use App\Domain\Updates\UpdateState;
use App\Domain\Updates\Version;
use Illuminate\Console\Command;
use Symfony\Component\Process\Process;

/**
 * hellosquare:update --check [--auto]   look for a new version (nightly; --auto installs small fixes)
 * hellosquare:update --work             continue a scheduled update (every minute, from cron)
 * hellosquare:update --now              check and install the newest version right away (SSH users)
 * hellosquare:update --manifest         write release-manifest.json (used when building a release)
 */
class Update extends Command
{
    protected $signature = 'hellosquare:update {--check} {--auto} {--work} {--now} {--manifest}';

    protected $description = 'Check for and install HelloSquare updates';

    public function handle(Updater $updater, UpdateState $state): int
    {
        if ($this->option('manifest')) {
            Manifest::write(base_path(), Version::current());
            $this->info('release-manifest.json written for '.Version::current());

            return self::SUCCESS;
        }

        if ($this->option('work')) {
            $state->put(['heartbeat' => now()->toIso8601String()]);
            $updater->work();

            return self::SUCCESS;
        }

        $release = $updater->check($this->option('auto'));
        $current = Version::current();
        if (! $release || ! Version::isNewer($release->version, $current)) {
            $this->info('HelloSquare '.$current.' is up to date.'.(($e = $state->get()['check_error'] ?? null) ? ' ('.$e.')' : ''));

            return self::SUCCESS;
        }
        $this->info('New version available: '.$release->version.' (installed: '.$current.')');

        if ($this->option('now')) {
            $updater->schedule($release);
            $updater->work(); // step 1: files
            // Step 2 (database, caches) must run in a fresh PHP process that loads the new code.
            (new Process([PHP_BINARY, base_path('artisan'), 'hellosquare:update', '--work'], base_path(), null, null, 900))
                ->run(fn ($type, $out) => $this->output->write($out));
            $s = $state->get();
            $this->line($s['message'] ?? '');

            return $s['status'] === 'done' ? self::SUCCESS : self::FAILURE;
        }

        return self::SUCCESS;
    }
}
