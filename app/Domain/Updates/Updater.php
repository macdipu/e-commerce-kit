<?php

namespace App\Domain\Updates;

use Closure;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Installs a new E-Commerce Kit version from the admin panel, without git, Composer or
 * Node on the server (release ZIPs are complete). Runs from the scheduler (cron), so
 * shared hosting time limits do not apply, in two steps:
 *
 *   1. install(): download + checksum, back up the database, maintenance mode, replace
 *      only E-Commerce Kit's own files (release-manifest.json), keeping a copy of each.
 *   2. finish(), on the next run in a fresh PHP process that loads the new code:
 *      database changes, permissions, caches, workers, back online.
 *
 * Any failure puts the old files (and, if database changes started, the old database)
 * back and brings the shop online again. Owner data never lives in replaced files.
 */
class Updater
{
    private const STALE_MINUTES = 30;

    private string $root;

    private Closure $artisan;

    public function __construct(
        private ReleaseSource $source,
        private UpdateState $state,
        private DatabaseBackup $database,
        ?string $root = null,
        ?Closure $artisan = null,
    ) {
        $this->root = rtrim(str_replace('\\', '/', $root ?? base_path()), '/');
        $this->artisan = $artisan ?? fn (string $command, array $args = []) => Artisan::call($command, $args);
    }

    /** @return list<string> why this copy cannot update itself (empty = it can) */
    public function blockers(): array
    {
        $reasons = [];
        if (is_dir($this->root.'/.git')) {
            $reasons[] = 'This copy was installed with git (a developer copy). Update it with git pull or scripts/deploy.sh.';
        }
        if (! class_exists(ZipArchive::class)) {
            $reasons[] = 'The PHP "zip" extension is missing. Ask your hosting company to switch it on.';
        }
        if (! Manifest::load($this->root)) {
            $reasons[] = 'release-manifest.json is missing, so the updater cannot tell E-Commerce Kit files from yours. Install from a release ZIP.';
        }
        foreach (['app', 'vendor', 'public'] as $dir) {
            if (is_dir($this->root.'/'.$dir) && ! is_writable($this->root.'/'.$dir)) {
                $reasons[] = 'PHP cannot write the program files ('.$dir.'/). The files must belong to the user PHP runs as.';
                break;
            }
        }

        return $reasons;
    }

    /** Look for a new version; with $autoInstall, schedule small fixes when automatic updates are on. */
    public function check(bool $autoInstall = false): ?Release
    {
        try {
            $release = $this->source->latest();
        } catch (Throwable $e) {
            $this->state->put(['checked_at' => now()->toIso8601String(), 'check_error' => $e->getMessage()]);

            return null;
        }
        $current = Version::current($this->root);
        $state = $this->state->put(['checked_at' => now()->toIso8601String(), 'check_error' => null, 'latest' => $release?->toArray()]);

        if ($autoInstall && $release && ($state['auto'] ?? true)
            && Version::isPatch($release->version, $current)
            && ($state['failed_version'] ?? null) !== $release->version
            && ! $this->state->busy() && $this->blockers() === [] && Manifest::modified($this->root) === []) {
            $this->schedule($release, automatic: true);
        }

        return $release;
    }

    public function schedule(Release $release, bool $automatic = false): void
    {
        if ($this->state->busy()) {
            throw new RuntimeException('An update is already running.');
        }
        if (! Version::isNewer($release->version, Version::current($this->root))) {
            throw new RuntimeException('Version '.$release->version.' is not newer than the installed one.');
        }
        if ($reasons = $this->blockers()) {
            throw new RuntimeException($reasons[0]);
        }
        $this->state->put([
            'status' => 'scheduled', 'target' => $release->toArray(), 'from' => Version::current($this->root),
            'automatic' => $automatic, 'message' => 'Waiting for the scheduler to start the update (up to a minute)…',
            'log' => [], 'started_at' => null,
        ]);
        $this->state->log(($automatic ? 'Automatic' : 'Manual').' update to '.$release->version.' scheduled.');
    }

    /** Called every minute by the scheduler. */
    public function work(): void
    {
        $state = $this->state->get();
        $stale = ! empty($state['started_at']) && now()->diffInMinutes($state['started_at'], true) > self::STALE_MINUTES;

        match (true) {
            $state['status'] === 'scheduled' => $this->install(Release::fromArray($state['target'])),
            $state['status'] === 'migrating' => $this->finish(),
            $state['status'] === 'installing' && $stale => $this->recoverStale(),
            default => null,
        };
    }

    public function install(Release $release): void
    {
        $version = $release->version;
        $dir = $this->workDir($version);
        $down = false;

        try {
            File::deleteDirectory($dir);
            File::ensureDirectoryExists($dir);
            $this->state->put(['status' => 'installing', 'started_at' => now()->toIso8601String(), 'message' => 'Downloading version '.$version.'…']);
            $this->state->log('Downloading '.Release::zipName($version));

            $zip = $dir.'/'.Release::zipName($version);
            $this->source->download($release->zipUrl, $zip);
            $expected = strtolower(substr(trim($this->source->text($release->checksumUrl)), 0, 64));
            if (strlen($expected) !== 64 || ! hash_equals($expected, hash_file('sha256', $zip))) {
                throw new RuntimeException('The downloaded file is damaged (checksum does not match). Nothing was changed.');
            }
            $this->state->log('Checksum OK');

            $new = $this->extract($zip, $dir.'/new');
            $manifest = Manifest::load($new);
            if (Version::current($new) !== $version || ! $manifest) {
                throw new RuntimeException('The package does not contain E-Commerce Kit '.$version.'. Nothing was changed.');
            }
            // Before anything is touched: every file name in both lists must stay inside the shop folder.
            $this->assertSafeManifest($manifest['files']);
            $this->assertSafeManifest(Manifest::load($this->root)['files'] ?? []);
            if (isset($manifest['php']) && version_compare(PHP_VERSION, (string) $manifest['php'], '<')) {
                throw new RuntimeException('Version '.$version.' needs PHP '.$manifest['php'].' or newer; this server has '.PHP_VERSION.'. Ask your hosting to upgrade PHP.');
            }
            $free = @disk_free_space($this->root);
            if ($free !== false && $free < 3 * filesize($zip)) {
                throw new RuntimeException('Not enough free disk space for the update.');
            }

            $this->state->put(['message' => 'Backing up the database…']);
            $this->database->dump($dir.'/database.sql.gz');
            $this->state->log('Database backed up');

            $this->state->put(['message' => 'Installing new files…', 'was_optimized' => is_file($this->root.'/bootstrap/cache/config.php')]);
            ($this->artisan)('down', ['--refresh' => 15, '--retry' => 60]);
            $down = true;
            $this->state->log('Shop in maintenance mode');

            try {
                $changed = $this->replaceFiles($new, $dir);
            } catch (Throwable $e) {
                $this->restoreFiles($dir);
                throw $e;
            }
            $this->state->log($changed.' files updated');
            File::deleteDirectory($dir.'/new');
            @unlink($zip);

            $this->markOpcacheReset();
            $this->state->put(['status' => 'migrating', 'message' => 'Updating the database…']);
            // The next scheduler run (a fresh PHP process with the new code) finishes the update.
        } catch (Throwable $e) {
            if ($down) {
                $this->markOpcacheReset();
                ($this->artisan)('up');
            }
            $this->fail($version, $e);
        }
    }

    public function finish(): void
    {
        $state = $this->state->get();
        $version = (string) ($state['target']['version'] ?? Version::current($this->root));
        $dir = $this->workDir($version);
        $migrationsStarted = false;

        try {
            $this->state->log('Applying database changes');
            $migrationsStarted = true;
            ($this->artisan)('migrate', ['--force' => true]);
            ($this->artisan)('ecom:sync-permissions');
            ($this->artisan)('optimize:clear');
            if ($state['was_optimized'] ?? false) {
                ($this->artisan)('optimize');
            }
            ($this->artisan)('queue:restart');
        } catch (Throwable $e) {
            if ($migrationsStarted && is_file($dir.'/database.sql.gz')) {
                try {
                    $this->database->restore($dir.'/database.sql.gz');
                    $this->state->log('Database restored from the backup');
                } catch (Throwable $restoreError) {
                    $this->state->log('Could not restore the database: '.$restoreError->getMessage());
                }
            }
            $this->restoreFiles($dir);
            $this->markOpcacheReset();
            ($this->artisan)('optimize:clear');
            ($this->artisan)('up');
            $this->fail($version, $e);

            return;
        }

        $this->markOpcacheReset();
        ($this->artisan)('up');
        $this->cleanup($version);
        $this->state->log('Done: E-Commerce Kit '.$version.' is installed');
        $this->state->put(['status' => 'done', 'message' => 'Updated to version '.$version.'.', 'installed_at' => now()->toIso8601String(), 'failed_version' => null]);
        Log::info('E-Commerce Kit updated', ['from' => $state['from'] ?? null, 'to' => $version]);
    }

    /** Copy the new release over the old one; returns how many files changed. */
    private function replaceFiles(string $new, string $dir): int
    {
        $old = Manifest::load($this->root)['files'] ?? [];
        $incoming = Manifest::load($new)['files'] ?? [];
        // Checked again right where the names are used as paths (install() already checked once).
        $this->assertSafeManifest($incoming);
        $this->assertSafeManifest($old);
        $rollback = ['backed_up' => [], 'added' => []];
        $changed = 0;

        // By reference: an arrow function would save the empty list it captured.
        $save = function () use (&$rollback, $dir) {
            file_put_contents($dir.'/rollback.json', json_encode($rollback));
        };
        $save();

        foreach ($incoming as $path => $hash) {
            $path = (string) $path; // PHP turns a name made only of digits into a number
            if (Manifest::isProtected($path)) {
                continue;
            }
            $target = $this->root.'/'.$path;
            if (is_file($target) && hash_file('sha256', $target) === $hash) {
                continue;
            }
            if (is_file($target)) {
                $this->copy($target, $dir.'/rollback/'.$path);
                $rollback['backed_up'][] = $path;
            } else {
                $rollback['added'][] = $path;
            }
            $save();
            $this->copy($new.'/'.$path, $target);
            $changed++;
        }

        foreach (array_diff_key($old, $incoming) as $path => $hash) {
            $path = (string) $path;
            $target = $this->root.'/'.$path;
            if (! Manifest::isProtected($path) && is_file($target)) {
                $this->copy($target, $dir.'/rollback/'.$path);
                $rollback['backed_up'][] = $path;
                $save();
                @unlink($target);
                $changed++;
            }
        }

        $this->copy($this->root.'/'.Manifest::FILE, $dir.'/rollback/'.Manifest::FILE);
        $rollback['backed_up'][] = Manifest::FILE;
        $save();
        $this->copy($new.'/'.Manifest::FILE, $this->root.'/'.Manifest::FILE);

        return $changed;
    }

    /**
     * Stop the whole update when a manifest lists a file name that could point outside the shop
     * folder ("../x", "/etc/x", "C:\x", ...). The names are used as paths to write and delete.
     *
     * @param  array<array-key, mixed>  $files
     */
    private function assertSafeManifest(array $files): void
    {
        if ($bad = Manifest::unsafePaths($files)) {
            // Show the name without invisible characters, shortened.
            $name = substr((string) preg_replace('/[^\x20-\x7E]/', '?', $bad[0]), 0, 80);
            throw new RuntimeException('The update\'s file list contains an unsafe path ('.$name.'). Nothing was changed.');
        }
    }

    private function restoreFiles(string $dir): void
    {
        $rollback = is_file($dir.'/rollback.json') ? json_decode((string) file_get_contents($dir.'/rollback.json'), true) : null;
        if (! is_array($rollback)) {
            return;
        }
        // rollback.json is a file on disk, so its names get the same check before they are used as paths.
        $safe = fn (array $paths) => array_filter($paths, fn ($path) => is_string($path) && Manifest::isSafePath($path));
        foreach ($safe((array) ($rollback['added'] ?? [])) as $path) {
            @unlink($this->root.'/'.$path);
        }
        foreach ($safe((array) ($rollback['backed_up'] ?? [])) as $path) {
            if (is_file($dir.'/rollback/'.$path)) {
                $this->copy($dir.'/rollback/'.$path, $this->root.'/'.$path);
            }
        }
        $this->state->log('Previous files put back');
    }

    private function recoverStale(): void
    {
        $state = $this->state->get();
        $version = (string) ($state['target']['version'] ?? '');
        $this->restoreFiles($this->workDir($version));
        $this->markOpcacheReset();
        ($this->artisan)('up');
        $this->fail($version, new RuntimeException('The update stopped half-way (the server may have restarted). The previous version was put back.'));
    }

    private function fail(string $version, Throwable $e): void
    {
        Log::error('E-Commerce Kit update failed', ['version' => $version, 'error' => $e->getMessage()]);
        $this->state->log('Failed: '.$e->getMessage());
        $this->state->put(['status' => 'failed', 'message' => $e->getMessage(), 'failed_version' => $version]);
    }

    /** Unpack, refusing paths that would leave the folder; accepts a single top folder inside the ZIP. */
    private function extract(string $zipFile, string $to): string
    {
        $zip = new ZipArchive;
        if ($zip->open($zipFile) !== true) {
            throw new RuntimeException('The downloaded file is not a valid ZIP.');
        }
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = str_replace('\\', '/', (string) $zip->getNameIndex($i));
            if (str_starts_with($name, '/') || preg_match('~(^|/)\.\.(/|$)~', $name) || preg_match('~^[A-Za-z]:~', $name)) {
                $zip->close();
                throw new RuntimeException('The package contains an unsafe path: '.$name);
            }
        }
        $zip->extractTo($to);
        $zip->close();

        if (! is_file($to.'/artisan')) {
            $dirs = glob($to.'/*', GLOB_ONLYDIR) ?: [];
            if (count($dirs) === 1 && is_file($dirs[0].'/artisan')) {
                return $dirs[0];
            }
        }

        return $to;
    }

    private function copy(string $from, string $to): void
    {
        File::ensureDirectoryExists(dirname($to));
        $tmp = $to.'.hs-tmp';
        if (! @copy($from, $tmp) || ! @rename($tmp, $to)) {
            @unlink($tmp);
            throw new RuntimeException('Could not write '.$to.' (check file permissions).');
        }
    }

    /** public/index.php clears PHP's code cache once when this file exists (servers that never re-read files). */
    private function markOpcacheReset(): void
    {
        File::ensureDirectoryExists($this->root.'/storage/framework');
        @touch($this->root.'/storage/framework/hs-opcache-reset');
    }

    private function workDir(string $version): string
    {
        return $this->root.'/storage/app/updates/'.$version;
    }

    /** Keep only the newest update folder (its database backup and replaced files). */
    private function cleanup(string $keep): void
    {
        foreach (glob($this->root.'/storage/app/updates/*', GLOB_ONLYDIR) ?: [] as $dir) {
            if (basename($dir) !== $keep) {
                File::deleteDirectory($dir);
            }
        }
    }
}
