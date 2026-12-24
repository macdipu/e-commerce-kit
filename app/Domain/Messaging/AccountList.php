<?php

namespace App\Domain\Messaging;

use App\Domain\Settings\SettingsRepository;
use Illuminate\Support\Str;

/**
 * The owner's own list of accounts that do the same job: SMS providers or email accounts. The first one that is on is
 * used, the next ones stand by. No company is built in: every row was added in the admin panel.
 *
 * The rows are one setting (sms.providers, mail.accounts); each password or key is a setting of its own, encrypted.
 *
 * @phpstan-type Row array<string, mixed>
 */
final class AccountList
{
    public const MAX = 20;

    /** The email account of a shop from the time when there was only one. */
    private const FIRST_MAIL = 'main';

    /** @param list<string> $secrets names of the encrypted values of a row */
    private function __construct(private readonly SettingsRepository $s, private readonly string $setting, private readonly array $secrets) {}

    public static function sms(): self
    {
        return new self(app(SettingsRepository::class), 'sms.providers', ['api_key', 'api_secret']);
    }

    public static function mail(?SettingsRepository $s = null): self
    {
        return new self($s ?? app(SettingsRepository::class), 'mail.accounts', ['password']);
    }

    /** @return list<Row> first one used first; each has "id" (string) and "on" (bool) */
    public function all(): array
    {
        $rows = $this->s->get($this->setting);
        if (is_array($rows)) {
            return array_values($rows);
        }
        if ($this->setting === 'mail.accounts' && filled($this->s->get('mail.host'))) {
            return [['id' => self::FIRST_MAIL, 'on' => true, 'host' => $this->s->get('mail.host'), 'port' => $this->s->get('mail.port'),
                'encryption' => $this->s->get('mail.encryption'), 'username' => $this->s->get('mail.username')]];
        }

        return [];
    }

    /** @return Row|null */
    public function find(string $id): ?array
    {
        return collect($this->all())->firstWhere('id', $id);
    }

    public function isFull(): bool
    {
        return count($this->all()) >= self::MAX;
    }

    /**
     * Changes a row, or adds one (switched on, at the end) when the id is unknown.
     *
     * @param  Row  $values
     */
    public function put(string $id, array $values): string
    {
        $rows = $this->all();
        foreach ($rows as $i => $row) {
            if ($row['id'] === $id) {
                $rows[$i] = [...$row, ...$values, 'id' => $id];
                $this->s->set($this->setting, $rows);

                return $id;
            }
        }
        $id = Str::lower(Str::random(10));
        $this->s->set($this->setting, [...$rows, ['on' => true, ...$values, 'id' => $id]]);

        return $id;
    }

    public function toggle(string $id): void
    {
        if ($row = $this->find($id)) {
            $this->put($id, ['on' => ! $row['on']]);
        }
    }

    public function move(string $id, int $by): void
    {
        $rows = $this->all();
        $from = array_search($id, array_column($rows, 'id'), true);
        $to = $from === false ? -1 : $from + ($by < 0 ? -1 : 1);
        if ($from !== false && isset($rows[$to])) {
            [$rows[$from], $rows[$to]] = [$rows[$to], $rows[$from]];
            $this->s->set($this->setting, $rows);
        }
    }

    public function remove(string $id): void
    {
        if (! $this->find($id)) {
            return;
        }
        foreach ($this->secrets as $name) {
            $this->setSecret($id, $name, null);
        }
        $this->s->set($this->setting, array_values(array_filter($this->all(), fn (array $row) => $row['id'] !== $id)));
    }

    public function secret(string $id, string $name): string
    {
        return (string) $this->s->get($this->secretKey($id, $name), '');
    }

    public function setSecret(string $id, string $name, ?string $value): void
    {
        $value === null
            ? $this->s->forget($this->secretKey($id, $name))
            : $this->s->set($this->secretKey($id, $name), $value, secret: true);
    }

    private function secretKey(string $id, string $name): string
    {
        return $id === self::FIRST_MAIL ? 'mail.'.$name : $this->setting.'_'.$id.'_'.$name;
    }
}
