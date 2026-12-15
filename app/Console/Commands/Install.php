<?php

namespace App\Console\Commands;

use App\Domain\Access\AccessManager;
use App\Domain\Access\Role;
use App\Domain\Settings\AppMode;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Throwable;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

#[Signature('hellosquare:install
    {--name= : Name of the first Super Admin}
    {--email= : Email of the first Super Admin}
    {--demo : Also load demo products and content (demo mode only)}')]
#[Description('Set up HelloSquare: check the database, create tables, roles and the first Super Admin.')]
class Install extends Command
{
    public function handle(AccessManager $access): int
    {
        $this->components->info('Welcome to HelloSquare! Let\'s set up your store.');

        // 1. App key
        if (blank(config('app.key'))) {
            $this->components->error('APP_KEY is empty. Run: php artisan key:generate   then run this installer again.');

            return self::FAILURE;
        }

        // 2. Database connection
        try {
            DB::connection()->getPdo();
        } catch (Throwable $e) {
            $this->components->error('Cannot connect to the database.');
            $this->line('  What to check in your .env file:');
            $this->line('  • DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME, DB_PASSWORD are correct');
            $this->line('  • The database "'.config('database.connections.'.config('database.default').'.database').'" exists');
            $this->line('  • MariaDB/MySQL is running (on a server: sudo systemctl status mariadb)');
            $this->line('  Technical detail: '.Str::limit($e->getMessage(), 200));

            return self::FAILURE;
        }
        $this->components->task('Database connection', fn () => true);

        // 3. Tables, permissions, storage link
        $this->components->task('Creating database tables', fn () => $this->callSilently('migrate', ['--force' => true]) === 0);
        $this->components->task('Creating roles and permissions', function () use ($access) {
            $access->syncCatalogue();

            return true;
        });
        $this->components->task('Loading Bangladesh districts, thanas and delivery zones', fn () => $this->callSilently('db:seed', ['--class' => 'Database\Seeders\LocationSeeder', '--force' => true]) === 0);
        $this->components->task('Adding starter pages (About, Contact, policies)', fn () => $this->callSilently('db:seed', ['--class' => 'Database\Seeders\ContentSeeder', '--force' => true]) === 0);
        if (! file_exists(public_path('storage'))) {
            $this->components->task('Linking uploaded files folder', fn () => $this->callSilently('storage:link') === 0);
        }

        // 4. First Super Admin
        if (User::role(Role::SuperAdmin->value)->exists()) {
            $this->components->info('A Super Admin already exists — skipping account creation.');
        } elseif (! $this->createSuperAdmin($access)) {
            return self::FAILURE;
        }

        // 5. Optional demo data
        if ($this->option('demo')) {
            if (AppMode::isProduction()) {
                $this->components->warn('Demo data was NOT loaded because APP_MODE=production.');
            } else {
                $this->components->task('Loading demo data', fn () => $this->callSilently('db:seed', ['--class' => 'Database\\Seeders\\DemoSeeder', '--force' => true]) === 0);
            }
        }

        $this->newLine();
        $this->components->info('Done! Sign in at: '.rtrim(config('app.url'), '/').admin_path());
        $this->line('  Next: run  php artisan hellosquare:doctor  to check your setup.');

        return self::SUCCESS;
    }

    private function createSuperAdmin(AccessManager $access): bool
    {
        $this->newLine();
        $this->line('  Create the first Super Admin (the owner account with full control).');

        $name = $this->option('name') ?: text('Your name', required: true);
        $email = $this->option('email') ?: text('Your email (used to sign in)', required: true,
            validate: fn ($v) => filter_var($v, FILTER_VALIDATE_EMAIL) ? null : 'Please enter a valid email address.');
        $weak = fn ($v) => Validator::make(['p' => $v], ['p' => Password::min(10)->letters()->numbers()])->fails()
            ? 'Use at least 10 characters with letters and numbers.' : null;

        // Unattended installs: the password comes from the environment, never from a
        // command-line option (options are visible to every user in the process list).
        $pass = (string) getenv('HELLOSQUARE_ADMIN_PASSWORD');
        if ($pass !== '') {
            if ($problem = $weak($pass)) {
                $this->components->error('HELLOSQUARE_ADMIN_PASSWORD is too weak. '.$problem);

                return false;
            }
        } else {
            $pass = password('Choose a strong password (min. 10 characters, letters and numbers)', required: true, validate: $weak);
        }

        $user = new User(['name' => $name, 'email' => Str::lower($email), 'password' => $pass]);
        $user->is_active = true;
        $user->email_verified_at = now();
        $user->save();
        $user->assignRole(Role::SuperAdmin->value);

        $this->components->info("Super Admin {$user->email} created.");

        return true;
    }
}
