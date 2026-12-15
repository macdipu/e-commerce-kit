<?php

namespace App\Domain\Updates;

/**
 * Progress of an update, kept in a small JSON file (not the database, which may be
 * mid-migration). status: idle | scheduled | installing | migrating | done | failed.
 */
class UpdateState
{
    private const MAX_LOG = 80;

    public function __construct(private ?string $file = null)
    {
        $this->file ??= storage_path('app/updates/state.json');
    }

    /** @return array<string, mixed> */
    public function get(): array
    {
        $data = is_file($this->file) ? json_decode((string) file_get_contents($this->file), true) : null;

        return (is_array($data) ? $data : []) + ['status' => 'idle', 'log' => [], 'auto' => true];
    }

    /** @param array<string, mixed> $changes */
    public function put(array $changes): array
    {
        $state = array_merge($this->get(), $changes, ['updated_at' => now()->toIso8601String()]);
        if (! is_dir(dirname($this->file))) {
            mkdir(dirname($this->file), 0775, true);
        }
        file_put_contents($this->file.'.tmp', json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        rename($this->file.'.tmp', $this->file);

        return $state;
    }

    public function log(string $line): void
    {
        $log = $this->get()['log'];
        $log[] = now()->format('H:i:s').'  '.$line;
        $this->put(['log' => array_slice($log, -self::MAX_LOG)]);
    }

    public function status(): string
    {
        return (string) $this->get()['status'];
    }

    /**
     * What anyone on the internet may see (the progress address works without signing in, because
     * the admin panel is closed while the shop is in maintenance mode): the status word and one
     * fixed sentence for it. Never the real message, error text, file paths or version number;
     * those stay in Admin → Updates for signed-in staff.
     */
    public const PUBLIC_MESSAGES = [
        'idle' => 'No update is running.',
        'scheduled' => 'The update will start within a minute…',
        'installing' => 'Installing the update…',
        'migrating' => 'Finishing the update…',
        'done' => 'The update is finished.',
        'failed' => 'The update did not finish. Open Admin → Updates for details.',
    ];

    /** @return array{status: string, message: string} */
    public function publicSummary(): array
    {
        $status = $this->status();
        if (! isset(self::PUBLIC_MESSAGES[$status])) {
            $status = 'idle'; // an unknown word in the file is never passed on
        }

        return ['status' => $status, 'message' => self::PUBLIC_MESSAGES[$status]];
    }

    public function busy(): bool
    {
        return in_array($this->status(), ['scheduled', 'installing', 'migrating'], true);
    }
}
