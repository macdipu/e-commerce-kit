<?php

namespace App\Console\Commands;

use App\Domain\Access\Role;
use App\Domain\Settings\AppMode;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Health check that explains problems in plain language.
 * Exit code 1 when any "error" is found (useful in deploy scripts).
 */
#[Signature('hellosquare:doctor')]
#[Description('Check your HelloSquare installation and explain any problems in simple words.')]
class Doctor extends Command
{
    private int $errors = 0;

    private int $warnings = 0;

    public function handle(): int
    {
        $live = AppMode::isProduction();
        $this->components->info('Checking HelloSquare ('.($live ? 'PRODUCTION' : 'DEMO').' mode)…');

        $this->check(version_compare(PHP_VERSION, '8.3.0', '>='), 'error', 'PHP version '.PHP_VERSION,
            'HelloSquare needs PHP 8.3 or newer.');

        foreach (['pdo_mysql', 'mbstring', 'openssl', 'curl', 'gd', 'intl', 'fileinfo', 'bcmath', 'zip'] as $ext) {
            $this->check(extension_loaded($ext), 'error', "PHP extension: {$ext}",
                "Install it, e.g. on Debian: sudo apt install php-{$ext} (then restart php-fpm).");
        }
        $this->check(extension_loaded('Zend OPcache') && (bool) ini_get('opcache.enable'), $live ? 'warning' : 'info',
            'OPcache enabled', 'OPcache makes PHP much faster. Enable it in php.ini (opcache.enable=1).');

        $this->check(filled(config('app.key')), 'error', 'APP_KEY is set', 'Run: php artisan key:generate');

        $dbOk = false;
        try {
            DB::connection()->getPdo();
            $dbOk = true;
        } catch (Throwable) {
        }
        $this->check($dbOk, 'error', 'Database connection', 'Check DB_* values in .env and that MariaDB is running.');

        if ($dbOk) {
            $this->check(Schema::hasTable('settings') && Schema::hasTable('roles'), 'error', 'Database tables exist',
                'Run: php artisan hellosquare:install');
            if (Schema::hasTable('roles')) {
                $this->check(User::role(Role::SuperAdmin->value)->where('is_active', true)->exists(), 'error',
                    'An active Super Admin exists', 'Run: php artisan hellosquare:install');
            }
        }

        $this->check(is_writable(storage_path()) && is_writable(base_path('bootstrap/cache')), 'error',
            'storage/ and bootstrap/cache are writable', 'Fix permissions: sudo chown -R www-data:www-data storage bootstrap/cache');
        $this->check(file_exists(public_path('storage')), 'warning', 'Public storage link exists',
            'Run: php artisan storage:link   (otherwise uploaded images will not show)');
        $this->check(file_exists(public_path('build/manifest.json')), 'error', 'Frontend assets are built',
            'Run: npm ci && npm run build   (or download the release package that includes public/build)');

        if ($live) {
            $this->check(! config('app.debug'), 'error', 'APP_DEBUG is off',
                'Set APP_DEBUG=false in .env. With debug on, visitors can see secret error details.');
            $this->check(config('app.env') === 'production', 'warning', 'APP_ENV=production',
                'Set APP_ENV=production in .env.');
            $this->check(str_starts_with((string) config('app.url'), 'https://'), 'warning', 'APP_URL uses https://',
                'Set APP_URL=https://yourdomain.com in .env.');
            $this->check((bool) config('session.secure'), 'warning', 'Secure session cookies',
                'Set SESSION_SECURE_COOKIE=true in .env (your site uses HTTPS).');
            if ($dbOk && Schema::hasTable('users')) {
                $this->check(! User::query()->where('email', 'like', '%@'.DemoSeeder::DEMO_EMAIL_DOMAIN)->exists(),
                    'warning', 'No demo staff accounts', 'Delete the demo staff accounts in Admin → Employees (they cannot sign in in production).');
            }
        } else {
            $this->line('  <fg=gray>ℹ Demo mode: payments, couriers and SMS are simulated. Set APP_MODE=production when you go live.</>');
        }

        $this->newLine();
        if ($this->errors === 0 && $this->warnings === 0) {
            $this->components->info('Everything looks good!');
        } else {
            $this->components->warn("{$this->errors} problem(s) and {$this->warnings} warning(s) found. Fix the items marked above.");
        }

        return $this->errors > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function check(bool $ok, string $level, string $label, string $fix): void
    {
        if ($ok) {
            $this->line("  <fg=green>✔</> {$label}");

            return;
        }
        match ($level) {
            'error' => $this->errors++,
            'warning' => $this->warnings++,
            default => null,
        };
        $icon = match ($level) {
            'error' => '<fg=red>✘</>',
            'warning' => '<fg=yellow>!</>',
            default => '<fg=gray>ℹ</>',
        };
        $this->line("  {$icon} {$label}");
        $this->line("     <fg=gray>→ {$fix}</>");
    }
}
