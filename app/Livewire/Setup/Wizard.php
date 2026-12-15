<?php

namespace App\Livewire\Setup;

use App\Domain\Setup\WebInstaller;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Throwable;

/**
 * The web setup (shared hosting): requirements → database → shop & owner account → done.
 * Only open while HELLOSQUARE_SETUP=true. The first browser that opens it "owns" the setup
 * for 2 hours; any other browser (or a database on another server) must type the setup key
 * from storage/app/setup-key.txt, so a stranger who finds a fresh copy cannot take it over.
 */
#[Layout('layouts::setup')]
class Wizard extends Component
{
    public const OWNER_COOKIE = 'hs_setup_owner';

    public const OWNER_MINUTES = 120;

    #[Locked]
    public string $step = 'requirements';

    public string $setupKey = '';

    /** @var array{host: string, port: string, database: string, username: string, password: string} */
    public array $db = ['host' => 'localhost', 'port' => '3306', 'database' => '', 'username' => '', 'password' => ''];

    public string $url = '';

    public string $shop = '';

    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    /** @var array{admin_url: string, cron: string, storage_linked: bool}|null */
    #[Locked]
    public ?array $done = null;

    public function mount(): void
    {
        abort_unless(config('hellosquare.setup'), 404);
        $this->url = rtrim((string) config('app.url'), '/');
        self::claimOwner();
    }

    public function next(): void
    {
        $this->guard();
        if ($this->step === 'requirements' && $this->installer()->requirementsMet()) {
            $this->step = 'database';
        }
    }

    public function back(): void
    {
        $this->guard();
        $this->step = match ($this->step) {
            'shop' => 'database',
            default => 'requirements',
        };
    }

    public function checkDatabase(): void
    {
        $this->guard();
        if (! $this->databaseDetailsAllowed()) {
            return;
        }
        if ($problem = $this->installer()->testConnection($this->db)) {
            $this->addError('db.host', $problem);

            return;
        }
        $this->step = 'shop';
    }

    public function install(): void
    {
        $this->guard();
        abort_unless($this->step === 'shop', 403);
        // The browser can change the database boxes after the database step, so the very same
        // checks run again here, before anything is written to .env.
        if (! $this->databaseDetailsAllowed()) {
            $this->step = 'database';

            return;
        }
        $this->validate([
            'url' => ['required', 'url:http,https', 'max:255'],
            'shop' => ['required', 'string', 'max:120'],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190'],
            'password' => ['required', 'confirmed', 'max:190', Password::min(10)->letters()->numbers()],
        ], [], ['url' => 'website address', 'shop' => 'shop name', 'name' => 'your name']);

        if ($problem = $this->installer()->testConnection($this->db)) {
            $this->step = 'database';
            $this->addError('db.host', $problem);

            return;
        }

        try {
            $this->done = $this->installer()->install($this->db, [
                'url' => $this->url, 'shop' => $this->shop, 'name' => $this->name,
                'email' => $this->email, 'password' => $this->password,
            ]);
        } catch (Throwable $e) {
            Log::error('Web setup failed', ['error' => $e->getMessage()]);
            $this->addError('install', 'Setup stopped: '.Str::limit($e->getMessage(), 300).' Fix it and press "Install" again (it is safe to repeat).');

            return;
        }

        $this->reset('password', 'password_confirmation');
        $this->db['password'] = '';
        $this->step = 'done';
    }

    public function render()
    {
        return view('livewire.setup.wizard', [
            'checks' => $this->step === 'requirements' ? $this->installer()->requirements() : [],
            'ready' => $this->step !== 'requirements' || $this->installer()->requirementsMet(),
            'isOwner' => self::isOwner() || $this->keyMatches(),
            'keyPath' => 'storage/app/setup-key.txt',
        ])->title('Set up your shop');
    }

    protected function installer(): WebInstaller
    {
        return app()->bound(WebInstaller::class) ? app(WebInstaller::class) : WebInstaller::make();
    }

    /**
     * The database details are safe to use: only the characters hosting panels use (nothing that
     * could redirect the connection to another server), and a database on another server only
     * with the setup key. Used by the database step AND again by install(). Adds the error
     * messages itself and returns false when something is wrong.
     */
    private function databaseDetailsAllowed(): bool
    {
        $check = Validator::make(['db' => $this->db], [
            'db.host' => ['required', 'string', 'max:255', 'regex:'.WebInstaller::HOST_PATTERN],
            'db.port' => ['required', 'integer', 'between:1,65535'],
            'db.database' => ['required', 'string', 'max:64', 'regex:'.WebInstaller::DATABASE_PATTERN],
            'db.username' => ['required', 'string', 'max:80', 'regex:'.WebInstaller::USERNAME_PATTERN],
            'db.password' => ['nullable', 'string', 'max:255'],
        ], [
            'db.host.regex' => 'The database server may only contain letters, numbers, dots, dashes, underscores and colons. On most hosting it is "localhost".',
            'db.port.integer' => 'The port must be a number between 1 and 65535 (usually 3306).',
            'db.port.between' => 'The port must be a number between 1 and 65535 (usually 3306).',
            'db.database.regex' => 'The database name may only contain letters, numbers, underscores (_), dashes (-) and $. Copy it exactly from cPanel → MySQL Databases.',
            'db.username.regex' => 'The database user may only contain letters, numbers and _ . - @ $. Copy it exactly from cPanel → MySQL Databases.',
        ], ['db.host' => 'database server', 'db.port' => 'port', 'db.database' => 'database name', 'db.username' => 'database user', 'db.password' => 'database password']);

        $this->resetErrorBag();
        if ($check->fails()) {
            $this->setErrorBag($check->errors());

            return false;
        }
        if (! WebInstaller::isLocalHost($this->db['host']) && ! $this->keyMatches()) {
            $this->addError('setupKey', 'A database on another server needs the setup key (see below).');

            return false;
        }

        return true;
    }

    /** Every button: still in setup, and this browser owns the setup or typed the key. */
    private function guard(): void
    {
        abort_unless(config('hellosquare.setup') || $this->step === 'done', 404);
        abort_unless(self::isOwner() || $this->keyMatches(), 403, 'Setup key needed.');
    }

    private function keyMatches(): bool
    {
        $file = storage_path('app/setup-key.txt');
        $key = is_file($file) ? strtoupper(trim((string) file_get_contents($file))) : '';

        return $key !== '' && hash_equals($key, strtoupper(trim($this->setupKey)));
    }

    /** First browser to open the setup (or the same one again within 2 hours) becomes the owner. */
    private static function claimOwner(): void
    {
        $file = storage_path('app/setup-owner.json');
        $owner = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        $mine = (string) request()->cookie(self::OWNER_COOKIE, '');
        $live = is_array($owner) && ($owner['until'] ?? 0) > time();

        if ($live && $mine !== '' && hash_equals((string) $owner['token'], hash('sha256', $mine))) {
            return; // already the owner
        }
        if ($live) {
            return; // someone else owns it: they need the key
        }
        $token = Str::random(40);
        @file_put_contents($file, json_encode(['token' => hash('sha256', $token), 'until' => time() + self::OWNER_MINUTES * 60]), LOCK_EX);
        Cookie::queue(Cookie::make(self::OWNER_COOKIE, $token, self::OWNER_MINUTES, '/', null, null, true, false, 'lax'));
        request()->cookies->set(self::OWNER_COOKIE, $token);
    }

    private static function isOwner(): bool
    {
        $file = storage_path('app/setup-owner.json');
        $owner = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        $mine = (string) request()->cookie(self::OWNER_COOKIE, '');

        return is_array($owner) && ($owner['until'] ?? 0) > time() && $mine !== ''
            && hash_equals((string) ($owner['token'] ?? ''), hash('sha256', $mine));
    }
}
