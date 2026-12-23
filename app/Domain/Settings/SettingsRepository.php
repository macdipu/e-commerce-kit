<?php

namespace App\Domain\Settings;

use App\Domain\Content\StorefrontPreview;
use App\Domain\Settings\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;

/**
 * Central place for business settings.
 *
 * Lookup order for "group.key":
 *   1. Environment override (config('hellosquare.overrides')), if set
 *   2. Value saved in the database (admin panel)
 *   3. Default from config/hellosquare.php
 *   4. The $default argument
 *
 * Secrets are stored encrypted with APP_KEY and stay encrypted in the cache;
 * they are decrypted only when read in PHP and are never sent to the browser.
 */
class SettingsRepository
{
    private const CACHE_KEY = 'hellosquare.settings.v1';

    /** @var array<string, array{value: string|null, secret: bool}>|null */
    private ?array $rows = null;

    public function get(string $key, mixed $default = null): mixed
    {
        $env = $this->envOverride($key);
        if ($env !== null) {
            return $env;
        }

        // Unsaved storefront choices, only for the staff member previewing them (StorefrontPreview).
        if (str_starts_with($key, 'storefront.') || str_starts_with($key, 'business.')) {
            $preview = StorefrontPreview::overrides();
            if (array_key_exists($key, $preview)) {
                return $preview[$key];
            }
        }

        $rows = $this->rows();
        if (array_key_exists($key, $rows)) {
            return $this->decode($key, $rows[$key]);
        }

        return config('hellosquare.'.$key, $default);
    }

    public function has(string $key): bool
    {
        return $this->envOverride($key) !== null || array_key_exists($key, $this->rows());
    }

    /** True when the value comes from .env and cannot be changed in the panel. */
    public function isOverriddenByEnv(string $key): bool
    {
        return $this->envOverride($key) !== null;
    }

    public function set(string $key, mixed $value, bool $secret = false): void
    {
        [$group, $name] = $this->split($key);
        $encoded = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        Setting::query()->updateOrCreate(
            ['group' => $group, 'key' => $name],
            ['value' => $secret ? Crypt::encryptString($encoded) : $encoded, 'is_secret' => $secret],
        );

        $this->flush();
    }

    /**
     * @param  array<string, mixed>  $values  key => value within the group
     * @param  list<string>  $secretKeys  keys within the group that are secret
     */
    public function setMany(string $group, array $values, array $secretKeys = []): void
    {
        foreach ($values as $name => $value) {
            $this->set($group.'.'.$name, $value, in_array($name, $secretKeys, true));
        }
    }

    public function forget(string $key): void
    {
        [$group, $name] = $this->split($key);
        Setting::query()->where('group', $group)->where('key', $name)->delete();
        $this->flush();
    }

    /** @return array<string, mixed> all keys of a group merged over config defaults */
    public function group(string $group): array
    {
        $values = (array) config('hellosquare.'.$group, []);
        foreach (array_keys($this->rows()) as $key) {
            if (str_starts_with($key, $group.'.')) {
                $values[substr($key, strlen($group) + 1)] = null;
            }
        }
        foreach (array_keys($values) as $name) {
            $values[$name] = $this->get($group.'.'.$name);
        }

        return $values;
    }

    /** In a background worker, which runs for hours: read again what other requests saved meanwhile. */
    public function refresh(): void
    {
        $this->rows = null;
    }

    public function flush(): void
    {
        $this->rows = null;
        Cache::forget(self::CACHE_KEY);
    }

    /** @return array<string, array{value: string|null, secret: bool}> */
    private function rows(): array
    {
        return $this->rows ??= Cache::remember(
            self::CACHE_KEY,
            (int) config('hellosquare.settings_cache_ttl', 86400),
            fn () => Setting::query()->get(['group', 'key', 'value', 'is_secret'])
                ->mapWithKeys(fn (Setting $s) => [
                    $s->group.'.'.$s->key => ['value' => $s->value, 'secret' => $s->is_secret],
                ])->all(),
        );
    }

    /** @param array{value: string|null, secret: bool} $row */
    private function decode(string $key, array $row): mixed
    {
        if ($row['value'] === null) {
            return null;
        }

        $raw = $row['value'];
        if ($row['secret']) {
            try {
                $raw = Crypt::decryptString($raw);
            } catch (DecryptException) {
                // Usually means APP_KEY changed. Never crash the shop for it.
                Log::warning("Setting [{$key}] could not be decrypted. Was APP_KEY changed?");

                return null;
            }
        }

        return json_decode($raw, true);
    }

    /**
     * Env overrides are read in config/hellosquare.php ("overrides"), because
     * env() returns null at runtime once `php artisan config:cache` is used.
     */
    private function envOverride(string $key): mixed
    {
        $overrides = (array) config('hellosquare.overrides', []);
        $value = $overrides[$key] ?? null;

        return ($value === null || $value === '') ? null : $value;
    }

    /** @return array{0: string, 1: string} */
    private function split(string $key): array
    {
        $pos = strpos($key, '.');
        if ($pos === false || $pos === 0 || $pos === strlen($key) - 1) {
            throw new \InvalidArgumentException("Setting key [{$key}] must look like \"group.key\".");
        }

        return [substr($key, 0, $pos), substr($key, $pos + 1)];
    }
}
