<?php

namespace App\Domain\Fraud\Providers;

use App\Domain\Fraud\Contracts\CourierHistoryProvider;
use App\Domain\Fraud\CourierRecord;
use App\Domain\Fraud\Models\SteadfastAccount;
use App\Domain\Fraud\ProviderUnavailable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Steadfast customer fraud check through the shop's own Steadfast merchant accounts, the same
 * search the Steadfast mobile app uses (docs/DECISIONS.md D-046):
 *   POST https://packzy.com/api/login                       email + password → access_token
 *   POST https://packzy.com/api/post/fraud/search?lang=en   { phone } with the token
 * One answer gives the delivery ratio, an approximate parcel count, the fraud reports other
 * merchants wrote (with their notes) and the account's own daily limit (limit/current/remaining).
 *
 * Several accounts can be saved. Every answer carries the account's own limit (e.g. used 10 of 10):
 * when it is used up (HTTP 429, remaining = 0 or used = limit), the account is not searched for
 * 24 hours and the next account answers.
 * When every account is resting, the official API (if switched on) answers instead.
 */
class SteadfastAppAccounts implements CourierHistoryProvider
{
    public const SITE = 'https://packzy.com';

    private const TIMEOUT = 10;

    private const USER_AGENT = 'Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/137.0.0.0 Mobile Safari/537.36';

    public function __construct(private readonly ?CourierHistoryProvider $fallback = null) {}

    public function key(): string
    {
        return 'steadfast';
    }

    public function isConfigured(): bool
    {
        return SteadfastAccount::query()->where('is_active', true)->exists()
            || ($this->fallback?->isConfigured() ?? false);
    }

    public function lookup(string $phone): CourierRecord
    {
        $problems = [];
        foreach (SteadfastAccount::query()->usable()->get() as $account) {
            try {
                return $this->search($account, $phone);
            } catch (AccountUsedUp) {
                continue; // next account
            } catch (AccountSignInFailed $e) {
                $problems[] = $e->getMessage();

                continue;
            }
        }

        if ($this->fallback?->isConfigured()) {
            return $this->fallback->lookup($phone);
        }

        $active = SteadfastAccount::query()->where('is_active', true)->count();
        if ($active === 0) {
            throw new ProviderUnavailable('No Steadfast account is set up (Settings → Courier records).');
        }
        if ($problems !== []) {
            throw new ProviderUnavailable($problems[0]);
        }

        throw new ProviderUnavailable("All {$active} Steadfast account(s) have used their searches. Each one is used again 24 hours after it ran out.", quotaExceeded: true);
    }

    /** Sign in with an account without searching (the "Test" button). Searching is what Steadfast counts. */
    public function testSignIn(SteadfastAccount $account): void
    {
        Cache::forget(self::tokenKey($account));
        try {
            $this->token($account);
        } catch (AccountSignInFailed $e) {
            throw new ProviderUnavailable($e->getMessage());
        }
    }

    /** @throws AccountUsedUp|AccountSignInFailed|ProviderUnavailable */
    private function search(SteadfastAccount $account, string $phone): CourierRecord
    {
        try {
            $response = $this->send($account, $phone);
            if (in_array($response->status(), [401, 403, 419], true)) {
                Cache::forget(self::tokenKey($account)); // saved sign-in expired: once more with a fresh one
                $response = $this->send($account, $phone);
            }
        } catch (ConnectionException $e) {
            throw ProviderUnavailable::unreachable('Steadfast', $e);
        }

        $data = (array) $response->json();
        $this->rememberLimit($account, $data);

        if ($response->status() === 429) {
            $account->forceFill(['exhausted_until' => SteadfastAccount::nextReset(), 'remaining' => 0, 'last_error' => null])->save();
            throw new AccountUsedUp;
        }
        if (in_array($response->status(), [401, 403, 419], true)) {
            Cache::forget(self::tokenKey($account));
            $this->rest($account, 'Steadfast refused this account after signing in again.');
        }
        if (! $response->successful() || (! isset($data['delivery_ratio']) && ! isset($data['frauds']))) {
            throw new ProviderUnavailable('Steadfast answered in a way E-Commerce Kit does not understand (HTTP '.$response->status().').');
        }

        $account->forceFill([
            'last_error' => null,
            'exhausted_until' => $account->limitReached() ? SteadfastAccount::nextReset() : null,
        ])->save();

        return self::parse($data);
    }

    private function send(SteadfastAccount $account, string $phone): Response
    {
        return $this->http()->withToken($this->token($account))
            ->post(self::SITE.'/api/post/fraud/search?lang=en', ['phone' => $phone]);
    }

    /** @throws AccountSignInFailed|ProviderUnavailable */
    private function token(SteadfastAccount $account): string
    {
        $cached = Cache::get(self::tokenKey($account));
        if (is_string($cached)) {
            try {
                return Crypt::decryptString($cached);
            } catch (Throwable) {
                // sign in again below
            }
        }

        try {
            $response = $this->http()->post(self::SITE.'/api/login', ['email' => $account->email, 'password' => $account->password]);
        } catch (ConnectionException $e) {
            throw ProviderUnavailable::unreachable('Steadfast', $e);
        }
        $token = trim((string) $response->json('access_token'));
        if ($response->status() >= 500) {
            throw new ProviderUnavailable('Steadfast is not answering right now.');
        }
        if ($response->status() === 429) {
            $this->rest($account, 'Steadfast says too many sign-ins for '.$account->email.'. Trying again in an hour.', now()->addHour());
        }
        if (! $response->successful() || $token === '') {
            $this->rest($account, 'Steadfast did not accept the email or password of '.$account->email.'.', now()->addHour());
        }

        Cache::put(self::tokenKey($account), Crypt::encryptString($token), now()->addMinutes(50));

        return $token;
    }

    /** @throws AccountSignInFailed */
    private function rest(SteadfastAccount $account, string $reason, ?\DateTimeInterface $until = null): never
    {
        $account->forceFill(['last_error' => mb_substr($reason, 0, 250), 'exhausted_until' => $until])->save();

        throw new AccountSignInFailed($reason);
    }

    /** @param array<string, mixed> $data */
    private function rememberLimit(SteadfastAccount $account, array $data): void
    {
        $account->last_checked_at = now();
        foreach (['limit' => 'daily_limit', 'current' => 'used_today', 'remaining' => 'remaining'] as $from => $to) {
            if (isset($data[$from]) && is_numeric($data[$from])) {
                $account->{$to} = max(0, (int) $data[$from]);
            }
        }
    }

    /**
     * Steadfast hides exact counts; it gives a delivery ratio (0–100) and an approximate parcel
     * count ("volume_range", e.g. "4" or "11-20"). Counts are worked out from those (lower end of a
     * range, to stay careful). The reports keep each merchant's note and date.
     *
     * @param  array<string, mixed>  $d
     */
    public static function parse(array $d): CourierRecord
    {
        $reports = [];
        foreach (array_slice(is_array($d['frauds'] ?? null) ? $d['frauds'] : [], 0, 10) as $f) {
            if (is_array($f)) {
                $reports[] = array_filter([
                    'note' => mb_substr(trim((string) ($f['details'] ?? '')), 0, 500),
                    'about' => mb_substr(trim(preg_replace('/\s+/', ' ', (string) ($f['name'] ?? '')) ?? ''), 0, 300),
                    'categories' => array_values(array_filter((array) ($f['category_labels'] ?? []), 'is_string')),
                    'date' => is_string($f['created_at'] ?? null) ? substr($f['created_at'], 0, 10) : null,
                ]);
            }
        }
        $reportCount = match (true) {
            is_numeric($d['fraud_count'] ?? null) => (int) $d['fraud_count'],
            is_numeric($d['fraud_reports'] ?? null) => (int) $d['fraud_reports'],
            default => count($reports),
        };
        $raw = array_filter([
            'reports' => $reports,
            'report_types' => array_values(array_filter((array) ($d['fraud_categories'] ?? []), 'is_string')),
            'volume' => is_string($d['volume_band'] ?? null) ? $d['volume_band'] : null,
            'reported_by_you' => ($d['reported_by_you'] ?? false) === true ? true : null,
        ]);

        if (is_numeric($d['delivered_count'] ?? null) && is_numeric($d['cancelled_count'] ?? null)) {
            $delivered = (int) $d['delivered_count'];

            return CourierRecord::fromCounts($delivered + (int) $d['cancelled_count'], $delivered, $reportCount, raw: $raw);
        }

        $ratio = is_numeric($d['delivery_ratio'] ?? null) ? max(0.0, min(100.0, (float) $d['delivery_ratio'])) : null;
        $volume = $d['volume_range'] ?? null;
        $total = match (true) {
            is_numeric($volume) => (int) $volume,
            is_string($volume) && preg_match('/(\d+)/', $volume, $m) === 1 => (int) $m[1],
            default => null,
        };
        if ($total === 0) {
            return CourierRecord::fromCounts(0, 0, $reportCount, raw: $raw);
        }
        if ($total !== null && $ratio !== null) {
            return CourierRecord::fromCounts($total, (int) round($total * $ratio / 100), $reportCount, raw: $raw + ['estimated' => true]);
        }

        return new CourierRecord(null, null, null, $ratio === null ? null : (int) round($ratio * 100), $reportCount, $raw);
    }

    private function http(): PendingRequest
    {
        return Http::withHeaders(['User-Agent' => self::USER_AGENT, 'Accept' => 'application/json'])
            ->asJson()->timeout(self::TIMEOUT)->connectTimeout(4);
    }

    private static function tokenKey(SteadfastAccount $account): string
    {
        return 'steadfast-app-token:'.$account->id.':'.sha1($account->email);
    }
}
