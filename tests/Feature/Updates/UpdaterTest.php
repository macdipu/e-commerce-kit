<?php

use App\Domain\Updates\DatabaseBackup;
use App\Domain\Updates\Manifest;
use App\Domain\Updates\Release;
use App\Domain\Updates\ReleaseSource;
use App\Domain\Updates\Updater;
use App\Domain\Updates\UpdateState;
use App\Domain\Updates\Version;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

/** A tiny fake installation: version, manifest and a few files. */
function fakeInstall(string $root, string $version, array $files): void
{
    File::deleteDirectory($root);
    foreach ($files as $path => $content) {
        File::ensureDirectoryExists(dirname($root.'/'.$path));
        file_put_contents($root.'/'.$path, $content);
    }
    file_put_contents($root.'/VERSION', $version."\n");
    Manifest::write($root, $version);
}

/** Build hellosquare-X.zip (top folder "hellosquare/") and serve it with its checksum. */
function fakeRelease(string $work, string $version, array $files, ?string $badChecksum = null, ?Closure $tamper = null): Release
{
    $src = $work.'/src-'.$version;
    fakeInstall($src.'/hellosquare', $version, $files + ['artisan' => '<?php // artisan']);
    if ($tamper) {
        $tamper($src.'/hellosquare'); // change the package before it is zipped (tests of bad packages)
    }
    $zipPath = $work.'/'.Release::zipName($version);
    $zip = new ZipArchive;
    $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    foreach (File::allFiles($src) as $file) {
        $zip->addFile($file->getPathname(), str_replace('\\', '/', $file->getRelativePathname()));
    }
    $zip->close();
    $sum = $badChecksum ?? hash_file('sha256', $zipPath);
    Http::fake([
        'https://example.test/zip' => Http::response(file_get_contents($zipPath)),
        'https://example.test/sum' => Http::response($sum.'  '.Release::zipName($version)),
    ]);

    return new Release($version, '## Fixes', 'https://example.test/zip', 'https://example.test/sum');
}

beforeEach(function () {
    $this->work = sys_get_temp_dir().'/hs-update-test-'.uniqid();
    $this->root = $this->work.'/site';
    fakeInstall($this->root, '1.0.0', [
        'artisan' => '<?php // artisan',
        'app/Keep.php' => 'same',
        'app/Changed.php' => 'old',
        'app/Removed.php' => 'gone soon',
    ]);
    // Owner data that an update must never touch.
    file_put_contents($this->root.'/.env', 'APP_KEY=secret');
    File::ensureDirectoryExists($this->root.'/custom');
    file_put_contents($this->root.'/custom/theme.css', 'mine');
    File::ensureDirectoryExists($this->root.'/storage/app/public');
    file_put_contents($this->root.'/storage/app/public/logo.png', 'png');

    $this->commands = [];
    $this->failOn = null;
    $this->db = new class extends DatabaseBackup
    {
        public array $calls = [];

        public function dump(string $file): void
        {
            $this->calls[] = 'dump';
            file_put_contents($file, 'sql');
        }

        public function restore(string $file): void
        {
            $this->calls[] = 'restore';
        }
    };
    $this->state = new UpdateState($this->work.'/state.json');
    $this->updater = new Updater(app(ReleaseSource::class), $this->state, $this->db, $this->root, function (string $cmd, array $args = []) {
        $this->commands[] = $cmd;
        if ($cmd === $this->failOn) {
            throw new RuntimeException('Migration broke');
        }

        return 0;
    });
});

afterEach(fn () => File::deleteDirectory($this->work));

it('installs a new version in two steps and leaves owner data alone', function () {
    $release = fakeRelease($this->work, '1.0.1', ['app/Keep.php' => 'same', 'app/Changed.php' => 'new', 'app/Added.php' => 'added']);

    $this->updater->schedule($release);
    $this->updater->work();
    expect($this->state->status())->toBe('migrating')
        ->and(file_get_contents($this->root.'/app/Changed.php'))->toBe('new')
        ->and(file_get_contents($this->root.'/app/Added.php'))->toBe('added')
        ->and(file_exists($this->root.'/app/Removed.php'))->toBeFalse()
        ->and(Version::current($this->root))->toBe('1.0.1')
        ->and(file_exists($this->root.'/storage/framework/hs-opcache-reset'))->toBeTrue()
        ->and($this->db->calls)->toBe(['dump'])
        ->and($this->commands)->toBe(['down']);

    $this->updater->work();
    expect($this->state->status())->toBe('done')
        ->and($this->commands)->toBe(['down', 'migrate', 'hellosquare:sync-permissions', 'optimize:clear', 'queue:restart', 'up'])
        ->and(file_get_contents($this->root.'/.env'))->toBe('APP_KEY=secret')
        ->and(file_get_contents($this->root.'/custom/theme.css'))->toBe('mine')
        ->and(file_get_contents($this->root.'/storage/app/public/logo.png'))->toBe('png');
});

it('changes nothing when the download is damaged', function () {
    $release = fakeRelease($this->work, '1.0.1', ['app/Changed.php' => 'new'], badChecksum: str_repeat('a', 64));

    $this->updater->schedule($release);
    $this->updater->work();

    expect($this->state->status())->toBe('failed')
        ->and($this->state->get()['message'])->toContain('checksum')
        ->and(file_get_contents($this->root.'/app/Changed.php'))->toBe('old')
        ->and(Version::current($this->root))->toBe('1.0.0')
        ->and($this->commands)->toBe([]);
});

it('puts the old files and database back when the database step fails', function () {
    $release = fakeRelease($this->work, '1.0.1', ['app/Keep.php' => 'same', 'app/Changed.php' => 'new', 'app/Added.php' => 'added']);
    $this->failOn = 'migrate';

    $this->updater->schedule($release);
    $this->updater->work();
    $this->updater->work();

    expect($this->state->status())->toBe('failed')
        ->and(file_get_contents($this->root.'/app/Changed.php'))->toBe('old')
        ->and(file_get_contents($this->root.'/app/Removed.php'))->toBe('gone soon')
        ->and(file_exists($this->root.'/app/Added.php'))->toBeFalse()
        ->and(Version::current($this->root))->toBe('1.0.0')
        ->and(Manifest::load($this->root)['version'])->toBe('1.0.0')
        ->and($this->db->calls)->toBe(['dump', 'restore'])
        ->and(end($this->commands))->toBe('up');
});

it('installs only small fixes automatically, and not over hand-changed files', function () {
    $patch = fakeRelease($this->work, '1.0.1', ['app/Changed.php' => 'new']);
    $source = Mockery::mock(ReleaseSource::class)->makePartial();
    $source->shouldReceive('latest')->andReturn($patch);
    $updater = new Updater($source, $this->state, $this->db, $this->root, fn () => 0);

    file_put_contents($this->root.'/app/Keep.php', 'edited by owner');
    $updater->check(autoInstall: true);
    expect($this->state->status())->toBe('idle');

    file_put_contents($this->root.'/app/Keep.php', 'same');
    $updater->check(autoInstall: true);
    expect($this->state->status())->toBe('scheduled');

    $this->state->put(['status' => 'idle']);
    $source2 = Mockery::mock(ReleaseSource::class)->makePartial();
    $source2->shouldReceive('latest')->andReturn(new Release('1.1.0', '', 'x', 'y'));
    (new Updater($source2, $this->state, $this->db, $this->root, fn () => 0))->check(autoInstall: true);
    expect($this->state->status())->toBe('idle')->and($this->state->get()['latest']['version'])->toBe('1.1.0');
});

it('lists hand-changed HelloSquare files', function () {
    file_put_contents($this->root.'/app/Keep.php', 'edited');
    unlink($this->root.'/app/Removed.php');

    expect(Manifest::modified($this->root))->toBe(['app/Keep.php', 'app/Removed.php']);
});

it('refuses developer copies and unsafe packages', function () {
    mkdir($this->root.'/.git');
    expect($this->updater->blockers())->not->toBeEmpty();
    expect(fn () => $this->updater->schedule(new Release('1.0.1', '', 'x', 'y')))->toThrow(RuntimeException::class);
    rmdir($this->root.'/.git');

    $zipPath = $this->work.'/evil.zip';
    $zip = new ZipArchive;
    $zip->open($zipPath, ZipArchive::CREATE);
    $zip->addFromString('../../escape.php', 'x');
    $zip->close();
    Http::fake(['https://example.test/zip' => Http::response(file_get_contents($zipPath)), 'https://example.test/sum' => Http::response(hash_file('sha256', $zipPath))]);

    $this->updater->schedule(new Release('1.0.1', '', 'https://example.test/zip', 'https://example.test/sum'));
    $this->updater->work();
    expect($this->state->get()['message'])->toContain('unsafe path')
        ->and(file_exists($this->work.'/escape.php'))->toBeFalse();
});

it('recovers an update that stopped half-way', function () {
    $this->state->put(['status' => 'installing', 'target' => ['version' => '1.0.1'], 'started_at' => now()->subHour()->toIso8601String()]);
    $this->updater->work();

    expect($this->state->status())->toBe('failed')->and($this->commands)->toBe(['up']);
});

it('compares versions', function () {
    expect(Version::isPatch('1.4.3', '1.4.2'))->toBeTrue()
        ->and(Version::isPatch('1.5.0', '1.4.2'))->toBeFalse()
        ->and(Version::isNewer('1.10.0', '1.9.9'))->toBeTrue()
        ->and(Version::normalise('v2.0.1'))->toBe('2.0.1')
        ->and(Version::normalise('2.0.1-beta'))->toBeNull();
});

it('reads the newest release from GitHub and ignores releases without a package', function () {
    Http::fake(['api.github.com/*' => Http::response([
        'tag_name' => 'v1.2.0', 'body' => 'Notes', 'draft' => false, 'prerelease' => false, 'published_at' => '2026-12-01T00:00:00Z',
        'assets' => [
            ['name' => 'hellosquare-1.2.0.zip', 'browser_download_url' => 'https://dl/zip', 'url' => 'https://api/zip'],
            ['name' => 'hellosquare-1.2.0.zip.sha256', 'browser_download_url' => 'https://dl/sum', 'url' => 'https://api/sum'],
        ],
    ])]);
    $release = app(ReleaseSource::class)->latest();
    expect($release->version)->toBe('1.2.0')->and($release->zipUrl)->toBe('https://dl/zip');
});

it('ignores releases without the ready-made package', function () {
    Http::fake(['api.github.com/*' => Http::response(['tag_name' => 'v1.3.0', 'assets' => []])]);
    expect(app(ReleaseSource::class)->latest())->toBeNull();
});

// ---- file names in release-manifest.json are used as paths: they must stay inside the shop folder ----

it('refuses the whole update when the file list points outside the shop folder', function (string $badPath) {
    $release = fakeRelease($this->work, '1.0.1', ['app/Keep.php' => 'same', 'app/Changed.php' => 'new'], tamper: function (string $src) use ($badPath) {
        $manifest = json_decode(file_get_contents($src.'/'.Manifest::FILE), true);
        $manifest['files'][$badPath] = hash('sha256', 'x');
        file_put_contents($src.'/'.Manifest::FILE, json_encode($manifest));
    });

    $this->updater->schedule($release);
    $this->updater->work();

    expect($this->state->status())->toBe('failed')
        ->and($this->state->get()['message'])->toContain('unsafe path')
        ->and(file_get_contents($this->root.'/app/Changed.php'))->toBe('old')
        ->and(file_get_contents($this->root.'/app/Removed.php'))->toBe('gone soon')
        ->and(Version::current($this->root))->toBe('1.0.0')
        ->and(file_exists($this->work.'/escape.php'))->toBeFalse()
        ->and($this->db->calls)->toBe([])
        ->and($this->commands)->toBe([]); // stopped before the backup and before maintenance mode
})->with([
    'a parent folder' => ['../escape.php'],
    'a parent folder in the middle' => ['app/../../escape.php'],
    'a path from the top of the disk' => ['/tmp/escape.php'],
    'a backslash' => ['app\..\escape.php'],
    'a Windows drive' => ['C:/escape.php'],
    'a hidden NUL byte' => ["app/Changed.php\0.txt"],
    'a dot folder that dodges the protected list' => ['./.env'],
]);

it('refuses the update when the installed file list was tampered with', function () {
    $manifest = json_decode(file_get_contents($this->root.'/'.Manifest::FILE), true);
    $manifest['files']['../escape.php'] = hash('sha256', 'x');
    file_put_contents($this->root.'/'.Manifest::FILE, json_encode($manifest));
    file_put_contents($this->work.'/escape.php', 'not ours'); // would be "removed" as an old file
    $release = fakeRelease($this->work, '1.0.1', ['app/Keep.php' => 'same', 'app/Changed.php' => 'new']);

    $this->updater->schedule($release);
    $this->updater->work();

    expect($this->state->status())->toBe('failed')
        ->and($this->state->get()['message'])->toContain('unsafe path')
        ->and(file_get_contents($this->work.'/escape.php'))->toBe('not ours')
        ->and(file_get_contents($this->root.'/app/Changed.php'))->toBe('old')
        ->and($this->commands)->toBe([]);
});

it('knows which manifest file names are safe and which are protected', function () {
    expect(Manifest::isSafePath('app/Models/User.php'))->toBeTrue()
        ->and(Manifest::isSafePath('public/build/app-123.css'))->toBeTrue()
        ->and(Manifest::isSafePath(''))->toBeFalse()
        ->and(Manifest::isSafePath('../x.php'))->toBeFalse()
        ->and(Manifest::isSafePath('app/../x.php'))->toBeFalse()
        ->and(Manifest::isSafePath('/etc/passwd'))->toBeFalse()
        ->and(Manifest::isSafePath('app\x.php'))->toBeFalse()
        ->and(Manifest::isSafePath('c:/x.php'))->toBeFalse()
        ->and(Manifest::isSafePath("app/x.php\0"))->toBeFalse()
        ->and(Manifest::unsafePaths(['app/A.php' => 'h', '../b.php' => 'h', 123 => 'h']))->toBe(['../b.php'])
        // Uploaded photos: the folder itself and everything beneath it.
        ->and(Manifest::isProtected('public/storage'))->toBeTrue()
        ->and(Manifest::isProtected('public/storage/products/shell.php'))->toBeTrue()
        ->and(Manifest::isProtected('public/storagex/file.php'))->toBeFalse()
        ->and(Manifest::isProtected('.env'))->toBeTrue()
        ->and(Manifest::isProtected('app/Models/User.php'))->toBeFalse();
});

it('never writes into public/storage, even when a package lists a file there', function () {
    $release = fakeRelease($this->work, '1.0.1', ['app/Changed.php' => 'new', 'public/storage/shell.php' => '<?php // bad'], tamper: function (string $src) {
        // Manifest::write() leaves protected paths out, so a hostile package would add the name by hand.
        $manifest = json_decode(file_get_contents($src.'/'.Manifest::FILE), true);
        $manifest['files']['public/storage/shell.php'] = hash_file('sha256', $src.'/public/storage/shell.php');
        file_put_contents($src.'/'.Manifest::FILE, json_encode($manifest));
    });

    $this->updater->schedule($release);
    $this->updater->work();

    expect($this->state->status())->toBe('migrating')
        ->and(file_get_contents($this->root.'/app/Changed.php'))->toBe('new')
        ->and(file_exists($this->root.'/public/storage/shell.php'))->toBeFalse();
});
