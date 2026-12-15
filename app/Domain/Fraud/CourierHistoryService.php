<?php

namespace App\Domain\Fraud;

use App\Domain\Fraud\Contracts\CourierHistoryProvider;
use App\Domain\Fraud\Models\CourierHistory;
use App\Domain\Fraud\Models\SteadfastAccount;
use App\Domain\Fraud\Providers\MerchantLogin\CarrybeeMerchantLogin;
use App\Domain\Fraud\Providers\MerchantLogin\MerchantLoginProvider;
use App\Domain\Fraud\Providers\MerchantLogin\PathaoMerchantLogin;
use App\Domain\Fraud\Providers\MockCourierHistory;
use App\Domain\Fraud\Providers\SteadfastAppAccounts;
use App\Domain\Fraud\Providers\SteadfastFraudCheck;
use App\Domain\Settings\AppMode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Collects courier delivery history for a phone from every source the owner switched on
 * (Settings → Courier records). Every answer is saved for 10 days (then deleted by
 * hellosquare:prune) and shown from the database during that time, so a number uses a courier
 * check at most once in 10 days. The couriers' own daily limits are the only limits (D-046).
 * A source that says "too many" is paused for an hour, any other failure for 10 minutes, so
 * checkouts never wait on a courier that is down.
 */
class CourierHistoryService
{
    public const NAMES = [
        'steadfast' => 'Steadfast',
        'pathao' => 'Pathao',
        'carrybee' => 'Carrybee',
        'mock' => 'Demo courier',
    ];

    /** Couriers read through the shop's own merchant login (no official API). */
    public const MERCHANT_LOGIN = [
        'pathao' => PathaoMerchantLogin::class,
        'carrybee' => CarrybeeMerchantLogin::class,
    ];

    /** Shown when a courier fails in an unexpected way. */
    public const ERROR_REASON = 'Error from this courier';

    /** Saved answers are shown for this many days, then deleted. */
    public const DEFAULT_CACHE_DAYS = 10;

    public static function cacheDays(): int
    {
        return max(1, (int) settings('fraud.courier_cache_days', self::DEFAULT_CACHE_DAYS));
    }

    /** @return list<CourierHistoryProvider> every source that is switched on and has its keys/login */
    public function providers(): array
    {
        $providers = [];
        // Steadfast: the shop's merchant accounts first (richest answer, one daily limit per
        // account); the official API answers when no account is saved or all are used up.
        $api = settings('fraud.steadfast_enabled', false)
            ? new SteadfastFraudCheck(settings('couriers.steadfast_api_key'), settings('couriers.steadfast_secret_key'))
            : null;
        if (SteadfastAccount::query()->where('is_active', true)->exists()) {
            $providers[] = new SteadfastAppAccounts($api);
        } elseif ($api) {
            $providers[] = $api;
        }
        foreach (array_keys(self::MERCHANT_LOGIN) as $key) {
            if (settings("fraud.{$key}_enabled", false)) {
                $providers[] = self::merchantLogin($key);
            }
        }
        if (AppMode::isDemo() && settings('fraud.mock_courier_enabled', true)) {
            $providers[] = new MockCourierHistory;
        }

        return array_values(array_filter($providers, fn (CourierHistoryProvider $p) => $p->isConfigured()));
    }

    /** A merchant-login source with the saved login (or the given one, while testing). */
    public static function merchantLogin(string $key, ?string $login = null, ?string $password = null): MerchantLoginProvider
    {
        $class = self::MERCHANT_LOGIN[$key] ?? throw new \InvalidArgumentException("Unknown courier {$key}");

        return new $class($login ?? settings("fraud.{$key}_login"), $password ?? settings("fraud.{$key}_password"));
    }

    /**
     * @param  list<CourierHistoryProvider>|null  $providers
     * @param  bool  $fresh  ask the couriers again even if a saved answer exists
     * @return array{records: array<string, CourierRecord>, unavailable: list<string>, reasons: array<string, string>, checked_at: array<string, Carbon>, saved: array<string, bool>}
     */
    public function lookup(string $phone, ?array $providers = null, bool $fresh = false): array
    {
        $records = [];
        $unavailable = [];
        $reasons = [];
        $checkedAt = [];
        $saved = [];
        $ttlDays = self::cacheDays();

        foreach ($providers ?? $this->providers() as $provider) {
            $key = $provider->key();
            $cached = $fresh ? null : CourierHistory::query()->where('phone', $phone)->where('provider', $key)
                ->where('fetched_at', '>=', now()->subDays($ttlDays))->first();
            if ($cached) {
                $raw = (array) $cached->raw;
                $records[$key] = new CourierRecord($cached->total, $cached->delivered, $cached->cancelled, $cached->success_ratio_bp, $cached->fraud_reports,
                    $raw, isset($raw['_label']) ? (string) $raw['_label'] : null, isset($raw['_level']) ? (string) $raw['_level'] : null);
                $checkedAt[$key] = $cached->fetched_at;
                $saved[$key] = true;

                continue;
            }

            $pauseKey = 'courier-history-paused:'.$key;
            if (Cache::has($pauseKey)) {
                $unavailable[] = $key;
                $reasons[$key] = (string) Cache::get($pauseKey);

                continue;
            }
            try {
                $record = $provider->lookup($phone);
            } catch (ProviderUnavailable $e) {
                $reason = $e->getMessage();
                Cache::put($pauseKey, $reason.' (paused, will try again later)', $e->quotaExceeded ? now()->addHour() : now()->addMinutes(10));
                Log::warning('Courier history unavailable', ['provider' => $key, 'reason' => $reason]);
                $unavailable[] = $key;
                $reasons[$key] = $reason;

                continue;
            } catch (\Throwable $e) {
                // Any other failure (timeout, odd answer, bug in one courier's reader) only marks
                // that courier as errored; the other couriers and the page keep working.
                Cache::put($pauseKey, self::ERROR_REASON.' (paused, will try again later)', now()->addMinutes(5));
                Log::error('Courier history lookup failed', ['provider' => $key, 'error' => $e::class, 'message' => mb_substr($e->getMessage(), 0, 300)]);
                $unavailable[] = $key;
                $reasons[$key] = self::ERROR_REASON;

                continue;
            }

            (new CourierHistory)->newQuery()->updateOrInsert(
                ['phone' => $phone, 'provider' => $key],
                [
                    'total' => $record->total, 'delivered' => $record->delivered, 'cancelled' => $record->cancelled,
                    'success_ratio_bp' => $record->successRatioBp, 'fraud_reports' => $record->fraudReports,
                    'raw' => json_encode(array_merge($record->raw, array_filter(['_label' => $record->label, '_level' => $record->level]))),
                    'fetched_at' => now(),
                ],
            );
            $records[$key] = $record;
            $checkedAt[$key] = now();
        }

        return ['records' => $records, 'unavailable' => $unavailable, 'reasons' => $reasons, 'checked_at' => $checkedAt, 'saved' => $saved];
    }
}
