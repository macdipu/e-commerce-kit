<?php

namespace App\Console\Commands;

use App\Domain\Access\AccessManager;
use App\Domain\Access\AuditLogger;
use App\Domain\Access\Role;
use App\Domain\Access\SignedInDevices;
use App\Domain\Settings\AppMode;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * Last resort when the shop owner cannot get into the admin (forgot the password and email
 * sending is not set up, lost the authenticator phone and the recovery codes, or the account
 * was switched off). Only someone with access to the server can run it.
 *
 * The new password is typed in (never a command-line option, which other users of the server
 * can see), or read from HELLOSQUARE_ADMIN_PASSWORD for unattended use, or --generate makes one.
 */
#[Signature('hellosquare:rescue-admin
    {email? : Email the person signs in with (leave out to see the Super Admins)}
    {--generate : Make a strong new password and show it once}
    {--keep-password : Do not change the password}
    {--reset-two-step : Turn two-step verification off (lost authenticator and recovery codes)}
    {--activate : Switch the account back on if it was switched off}
    {--super-admin : Also make this person a Super Admin}')]
#[Description('Get back into the admin: new password, two-step reset, switch the account back on.')]
class RescueAdmin extends Command
{
    public function handle(SignedInDevices $devices, AuditLogger $audit, AccessManager $access): int
    {
        $email = Str::lower(trim((string) ($this->argument('email') ?? '')));
        if ($email === '') {
            $this->listSuperAdmins();
            if (! $this->input->isInteractive()) {
                return self::FAILURE;
            }
            $email = Str::lower(trim(text('Email of the account to rescue', required: true)));
        }

        $user = User::query()->where('email', $email)->first();
        if (! $user) {
            $this->components->error("No staff account signs in with {$email}.");
            $this->listSuperAdmins();

            return self::FAILURE;
        }
        if ($user->isDemoAccount() && AppMode::isProduction()) {
            $this->components->error('This is a demo account: it can never sign in on a live shop. Rescue your own account instead.');

            return self::FAILURE;
        }

        $changes = [];

        // 1. Password
        if (! $this->option('keep-password')) {
            $password = $this->newPassword();
            if ($password === null) {
                return self::FAILURE;
            }
            $user->password = $password;
            $changes[] = 'new password';
        }

        // 2. Two-step verification
        if ($this->option('reset-two-step') && $user->two_factor_secret) {
            $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null]);
            $changes[] = 'two-step verification turned off'.($user->two_factor_required ? ' (they will be asked to set it up again)' : '');
        }

        // 3. Switched off?
        if (! $user->is_active) {
            if ($this->option('activate') || ($this->input->isInteractive() && confirm('This account is switched off. Switch it back on?', default: true))) {
                $user->is_active = true;
                $changes[] = 'account switched back on';
            } else {
                $this->components->warn('The account stays switched off, so it still cannot sign in. Add --activate to switch it on.');
            }
        }

        $user->save();

        // 4. Super Admin
        if ($this->option('super-admin') && ! $access->isSuperAdmin($user)) {
            $user->assignRole(Role::SuperAdmin->value);
            $changes[] = 'made a Super Admin';
        }

        if ($changes === []) {
            $this->components->info('Nothing to change. Use --reset-two-step, --activate or --super-admin, or leave out --keep-password.');

            return self::SUCCESS;
        }

        // Everyone signed in as this person (maybe the reason for the rescue) is signed out.
        $devices->signOutAll($user);
        $audit->log('user.rescued', $user, [], ['changes' => $changes, 'by' => 'server command']);

        $this->components->info("Done for {$user->email}: ".implode(', ', $changes).'. Signed out on every device.');
        $this->line('  Sign in at: '.route('login'));

        return self::SUCCESS;
    }

    private function newPassword(): ?string
    {
        $weak = fn ($v) => Validator::make(['p' => $v], ['p' => Password::min(10)->letters()->numbers()])->fails()
            ? 'Use at least 10 characters with letters and numbers.' : null;

        if ($this->option('generate')) {
            $password = Str::password(16, symbols: false);
            $this->components->warn('New password (shown only now, write it down): '.$password);

            return $password;
        }
        $password = (string) getenv('HELLOSQUARE_ADMIN_PASSWORD');
        if ($password !== '') {
            if ($problem = $weak($password)) {
                $this->components->error('HELLOSQUARE_ADMIN_PASSWORD is too weak. '.$problem);

                return null;
            }

            return $password;
        }
        if (! $this->input->isInteractive()) {
            $this->components->error('Give the new password: use --generate, or set HELLOSQUARE_ADMIN_PASSWORD, or run it without --no-interaction. Or add --keep-password.');

            return null;
        }
        $password = password('New password (min. 10 characters, letters and numbers)', required: true, validate: $weak);
        $again = password('Type it again', required: true);
        if (! hash_equals($password, $again)) {
            $this->components->error('The two passwords are different. Nothing was changed.');

            return null;
        }

        return $password;
    }

    private function listSuperAdmins(): void
    {
        $rows = User::role(Role::SuperAdmin->value)->orderBy('id')->get(['id', 'name', 'email', 'is_active'])
            ->map(fn (User $u) => [$u->name, $u->email, $u->is_active ? 'on' : 'switched off'])->all();
        $this->line('  Super Admins on this shop:');
        $rows === [] ? $this->line('  (none)') : $this->table(['Name', 'Email', 'Account'], $rows);
        $this->line('  Run: php artisan hellosquare:rescue-admin you@example.com');
    }
}
