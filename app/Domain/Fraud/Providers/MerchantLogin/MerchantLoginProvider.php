<?php

namespace App\Domain\Fraud\Providers\MerchantLogin;

use App\Domain\Fraud\Contracts\CourierHistoryProvider;
use App\Domain\Fraud\CourierRecord;
use App\Domain\Fraud\ProviderUnavailable;
use App\Domain\Support\Phone;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Couriers with no official "history by phone" API (Pathao, Carrybee).
 * Owner's choice, off by default (docs/DECISIONS.md D-045): E-Commerce Kit signs in to the shop's
 * OWN merchant account, as the courier's website does, and reads the customer record that the
 * courier already shows the merchant there. These are not public APIs: they can change without
 * notice, so every failure is reported as "unavailable" and never blocks a customer.
 *
 * The sign-in token is kept encrypted in the cache for 50 minutes; the password never leaves the server
 * except to that courier, and is never logged.
 */
abstract class MerchantLoginProvider implements CourierHistoryProvider
{
    protected const TIMEOUT = 8;

    protected const USER_AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/137.0.0.0 Safari/537.36';

    public function __construct(protected readonly ?string $login, protected readonly ?string $password) {}

    abstract public function name(): string;

    /**
     * Sign in and return what later requests need (token, ids …).
     *
     * @return array<string, mixed>
     *
     * @throws ProviderUnavailable
     */
    abstract protected function signIn(): array;

    /** @param array<string, mixed> $session */
    abstract protected function request(array $session, string $phone): Response;

    /** @throws ProviderUnavailable */
    abstract protected function parse(Response $response): CourierRecord;

    public function isConfigured(): bool
    {
        return filled($this->login) && filled($this->password);
    }

    public function lookup(string $phone): CourierRecord
    {
        if (! $this->isConfigured()) {
            throw new ProviderUnavailable($this->name().' login is not set.');
        }
        $phone = Phone::normalize($phone) ?? throw new ProviderUnavailable('Not a valid mobile number.');

        try {
            $response = $this->request($this->session(), $phone);
            if (in_array($response->status(), [401, 403, 419], true)) {
                $this->forgetSession();
                $response = $this->request($this->session(), $phone);
            }
        } catch (ConnectionException $e) {
            throw ProviderUnavailable::unreachable($this->name(), $e);
        }
        if ($response->status() === 429) {
            throw new ProviderUnavailable($this->name().' says too many checks; paused for a while.', quotaExceeded: true);
        }
        if (in_array($response->status(), [401, 403, 419], true)) {
            $this->forgetSession();
            throw new ProviderUnavailable($this->name().' refused the sign-in. Check the login in Settings → Courier records.');
        }

        return $this->parse($response);
    }

    /** Sign in fresh (for the "Test" button). @throws ProviderUnavailable */
    public function testSignIn(): void
    {
        $this->forgetSession();
        try {
            $this->session();
        } catch (ConnectionException $e) {
            throw ProviderUnavailable::unreachable($this->name(), $e);
        }
    }

    /** @return array<string, mixed> */
    protected function session(): array
    {
        $cached = Cache::get($this->cacheKey());
        if (is_string($cached)) {
            try {
                $session = json_decode(Crypt::decryptString($cached), true);
                if (is_array($session)) {
                    return $session;
                }
            } catch (Throwable) {
                // fall through to a fresh sign-in
            }
        }
        $session = $this->signIn();
        Cache::put($this->cacheKey(), Crypt::encryptString((string) json_encode($session)), now()->addMinutes(50));

        return $session;
    }

    protected function forgetSession(): void
    {
        Cache::forget($this->cacheKey());
    }

    private function cacheKey(): string
    {
        return 'courier-login:'.$this->key().':'.sha1((string) $this->login);
    }

    /** @param array<string, string> $headers */
    protected function http(string $site, array $headers = []): PendingRequest
    {
        return Http::withHeaders(array_merge([
            'User-Agent' => self::USER_AGENT,
            'Accept' => 'application/json, text/plain, */*',
            'Accept-Language' => 'en-US,en;q=0.9',
            'Origin' => $site,
            'Referer' => $site.'/',
        ], $headers))->timeout(self::TIMEOUT)->connectTimeout(4);
    }

    /** @throws ProviderUnavailable */
    protected function failedSignIn(Response $response): never
    {
        throw new ProviderUnavailable($response->status() >= 500 || $response->status() === 0
            ? $this->name().' is not answering right now.'
            : $this->name().' did not accept the login. Check the '.$this->loginLabel().' and password.');
    }

    public function loginLabel(): string
    {
        return 'mobile number';
    }

    /** @throws ProviderUnavailable */
    protected function unexpected(): never
    {
        throw new ProviderUnavailable($this->name().' answered in a way we do not understand (their website may have changed).');
    }

    /** @param array<array-key, mixed> ...$sources */
    protected static function firstInt(array $keys, array ...$sources): ?int
    {
        foreach ($sources as $source) {
            foreach ($keys as $key) {
                if (isset($source[$key]) && is_numeric($source[$key])) {
                    return (int) $source[$key];
                }
            }
        }

        return null;
    }
}
