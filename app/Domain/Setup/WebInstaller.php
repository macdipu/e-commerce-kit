<?php

namespace App\Domain\Setup;

use App\Domain\Access\AccessManager;
use App\Domain\Access\Role;
use App\Domain\Settings\SettingsRepository;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PDO;
use RuntimeException;
use Throwable;

/**
 * The web setup for shared hosting (Admin is not reachable until it is done):
 * checks the hosting, connects the database, creates tables, the first Super Admin and the
 * shop name, then switches the copy from "setup" to normal running. Same steps as
 * `php artisan hellosquare:install` (VPS), without a terminal.
 */
class WebInstaller
{
    public const PHP_EXTENSIONS = ['pdo_mysql', 'mbstring', 'openssl', 'tokenizer', 'xml', 'ctype', 'curl', 'fileinfo', 'gd', 'intl', 'zip', 'bcmath'];

    public function __construct(private readonly EnvFile $env) {}

    public static function make(): self
    {
        return new self(new EnvFile(base_path('.env')));
    }

    /** @return list<array{label: string, ok: bool, help: string}> */
    public function requirements(): array
    {
        // Older PHP never gets this far: bootstrap/first-run.php and Composer's platform check stop it first.
        $checks = [['label' => 'PHP '.PHP_VERSION, 'ok' => true, 'help' => '']];
        foreach (self::PHP_EXTENSIONS as $ext) {
            $checks[] = ['label' => 'PHP extension: '.$ext, 'ok' => extension_loaded($ext), 'help' => 'cPanel → Select PHP Version → Extensions → tick "'.$ext.'".'];
        }
        foreach (['storage', 'bootstrap/cache', '.env'] as $path) {
            $checks[] = ['label' => 'Can save files in '.$path, 'ok' => is_writable(base_path($path)), 'help' => 'File Manager → '.$path.' → Permissions → 755 (folders) or 644 (files).'];
        }

        return $checks;
    }

    public function requirementsMet(): bool
    {
        return collect($this->requirements())->every(fn (array $c) => $c['ok']);
    }

    /** Hosts on this same server; any other host needs the setup key (see the wizard). */
    public static function isLocalHost(string $host): bool
    {
        return in_array(strtolower(trim($host)), ['localhost', '127.0.0.1', '::1', ''], true);
    }

    /*
     | Safe shapes for the database details. These values are joined into a connection string
     | ("mysql:host=...;port=...;dbname=..."), where a ";" would start a new setting: a database
     | "name" such as "x;host=203.0.113.9" would silently point the shop at somebody else's server.
     | So only the characters real hosting panels use are allowed. (\A and \z = whole text, no line breaks.)
     */
    public const HOST_PATTERN = '/\A[A-Za-z0-9.:_-]+\z/';

    public const DATABASE_PATTERN = '/\A[A-Za-z0-9_$-]+\z/';

    public const USERNAME_PATTERN = '/\A[A-Za-z0-9_.@$-]+\z/';

    /**
     * Checks the database details before they are used anywhere. Every caller goes through this
     * (the setup page checks too), so an unsafe name can never reach the connection string or .env.
     *
     * @param  array<string, mixed>  $db
     * @return string|null a plain-language problem, or null when the details are safe to use
     */
    public static function unsafeDetail(array $db): ?string
    {
        $text = static fn (string $key): ?string => is_string($db[$key] ?? '') ? (string) ($db[$key] ?? '') : null;
        $host = $text('host');
        $database = $text('database');
        $username = $text('username');
        $port = $db['port'] ?? '';
        $port = $port === '' ? '3306' : (is_int($port) ? (string) $port : $port);

        return match (true) {
            $host === null || strlen($host) > 255 || ($host !== '' && ! preg_match(self::HOST_PATTERN, $host)) => 'The database server name may only contain letters, numbers, dots, dashes, underscores and colons.',
            ! is_string($port) || ! preg_match('/\A[0-9]{1,5}\z/', $port) || (int) $port < 1 || (int) $port > 65535 => 'The database port must be a number between 1 and 65535 (usually 3306).',
            $database === null || $database === '' || strlen($database) > 64 || ! preg_match(self::DATABASE_PATTERN, $database) => 'The database name may only contain letters, numbers, underscores (_), dashes (-) and $, up to 64 characters. Copy it exactly from cPanel → MySQL Databases.',
            $username === null || $username === '' || strlen($username) > 80 || ! preg_match(self::USERNAME_PATTERN, $username) => 'The database user name may only contain letters, numbers and _ . - @ $, up to 80 characters. Copy it exactly from cPanel → MySQL Databases.',
            ! is_string($db['password'] ?? '') => 'The database password is not valid.',
            default => null,
        };
    }

    /**
     * @param  array{host: string, port: int|string, database: string, username: string, password: string}  $db
     * @return string|null a plain-language problem, or null when the connection works
     */
    public function testConnection(array $db): ?string
    {
        if ($problem = self::unsafeDetail($db)) {
            return $problem;
        }
        try {
            $this->pdo($db);
        } catch (Throwable $e) {
            $m = $e->getMessage();

            return match (true) {
                str_contains($m, 'Access denied') && str_contains($m, 'to database') => 'This database user may not use a database called "'.$db['database'].'". Check the database name, and in cPanel → MySQL Databases add the user to that database with ALL PRIVILEGES.',
                str_contains($m, 'Access denied') => 'The database user name or password is not correct, or the user is not added to this database (cPanel → MySQL Databases → Add user to database, tick ALL PRIVILEGES).',
                str_contains($m, 'Unknown database') => 'There is no database called "'.$db['database'].'". Create it in cPanel → MySQL Databases (the name usually starts with your cPanel user name and an underscore).',
                str_contains($m, 'Connection refused'), str_contains($m, 'getaddrinfo'), str_contains($m, 'timed out') => 'Cannot reach the database server "'.$db['host'].'". On most hosting it is "localhost".',
                default => 'The database did not accept the connection: '.Str::limit($m, 160),
            };
        }

        return null;
    }

    /** @param array{host: string, port: int|string, database: string, username: string, password: string} $db */
    private function pdo(array $db): PDO
    {
        // Last line of defence: never build a connection string from details that were not checked.
        if ($problem = self::unsafeDetail($db)) {
            throw new RuntimeException($problem);
        }
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $db['host'] ?: 'localhost', (int) ($db['port'] ?: 3306), $db['database']);

        return new PDO($dsn, $db['username'], $db['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]);
    }

    /**
     * @param  array{host: string, port: int|string, database: string, username: string, password: string}  $db
     * @param  array{url: string, shop: string, name: string, email: string, password: string}  $owner
     * @return array{admin_url: string, cron: string, storage_linked: bool}
     */
    public function install(array $db, array $owner): array
    {
        @set_time_limit(300);
        // Checked again here, before anything is saved to .env (the setup page is not the only possible caller).
        if ($problem = self::unsafeDetail($db)) {
            throw new RuntimeException($problem);
        }
        $version = (string) $this->pdo($db)->getAttribute(PDO::ATTR_SERVER_VERSION);
        $driver = stripos($version, 'mariadb') !== false ? 'mariadb' : 'mysql';
        $url = rtrim($owner['url'], '/');

        // 1. Save the database details and connect with them right away.
        $this->env->set([
            'DB_CONNECTION' => $driver,
            'DB_HOST' => $db['host'] ?: 'localhost',
            'DB_PORT' => (string) ((int) ($db['port'] ?: 3306)),
            'DB_DATABASE' => $db['database'],
            'DB_USERNAME' => $db['username'],
            'DB_PASSWORD' => $db['password'],
            'APP_URL' => $url,
        ]);
        config([
            'database.default' => $driver,
            "database.connections.{$driver}.host" => $db['host'] ?: 'localhost',
            "database.connections.{$driver}.port" => (int) ($db['port'] ?: 3306),
            "database.connections.{$driver}.database" => $db['database'],
            "database.connections.{$driver}.username" => $db['username'],
            "database.connections.{$driver}.password" => $db['password'],
            'app.url' => $url,
            'hellosquare.setup' => false,
            'cache.default' => 'array',
        ]);
        DB::purge($driver);

        // 2. Tables, roles, districts/thanas and starter pages (safe to run again).
        $this->artisan('migrate', ['--force' => true]);
        app(AccessManager::class)->syncCatalogue();
        $this->artisan('db:seed', ['--class' => 'Database\\Seeders\\LocationSeeder', '--force' => true]);
        $this->artisan('db:seed', ['--class' => 'Database\\Seeders\\ContentSeeder', '--force' => true]);

        // 3. The owner account (only if there is no Super Admin yet) and the shop name.
        if (! User::role(Role::SuperAdmin->value)->exists()) {
            $user = new User(['name' => $owner['name'], 'email' => Str::lower($owner['email']), 'password' => $owner['password']]);
            $user->is_active = true;
            $user->email_verified_at = now();
            $user->save();
            $user->assignRole(Role::SuperAdmin->value);
        }
        $settings = app(SettingsRepository::class);
        $settings->set('business.name', $owner['shop']);
        $settings->set('site.url', $url);

        // 4. Uploaded photos: a folder link where the host allows it, otherwise keep them in public/storage.
        $linked = $this->linkStorage();

        // 5. Leave setup mode: normal sessions, cache and queue in the database (the cron line runs the queue).
        $this->env->set([
            'HELLOSQUARE_SETUP' => null,
            'SESSION_DRIVER' => 'database',
            'CACHE_STORE' => 'database',
            'QUEUE_CONNECTION' => 'database',
            'QUEUE_VIA_CRON' => 'true',
            'PUBLIC_STORAGE_IN_PUBLIC' => $linked ? null : 'true',
        ]);
        @unlink(storage_path('app/setup-key.txt'));
        @unlink(storage_path('app/setup-owner.json'));

        return [
            'admin_url' => $url.'/'.($this->env->get('ADMIN_PATH') ?: config('hellosquare.admin_path')),
            'cron' => self::cronLine(),
            'storage_linked' => $linked,
        ];
    }

    /** The one line the owner pastes into cPanel → Cron Jobs (every minute). */
    public static function cronLine(): string
    {
        $php = PHP_BINDIR.DIRECTORY_SEPARATOR.'php';
        if (! is_file($php) && ! is_file($php.'.exe')) {
            $php = 'php';
        }

        return '* * * * * cd '.base_path().' && '.$php.' artisan schedule:run >> /dev/null 2>&1';
    }

    private function linkStorage(): bool
    {
        $link = public_path('storage');
        if (is_link($link) || is_dir($link)) {
            return is_link($link);
        }
        try {
            if (function_exists('symlink') && @symlink(storage_path('app/public'), $link)) {
                return true;
            }
        } catch (Throwable) {
            // symlink() disabled by the host
        }
        @mkdir($link, 0755, true);

        return false;
    }

    /** @param array<string, mixed> $options */
    private function artisan(string $command, array $options): void
    {
        if (Artisan::call($command, $options) !== 0) {
            throw new RuntimeException('Setup step "'.$command.'" failed: '.Str::limit(trim(Artisan::output()), 300));
        }
    }
}
