<?php

namespace App\Domain\Fraud\Providers\MerchantLogin;

use App\Domain\Fraud\CourierRecord;
use Illuminate\Http\Client\Response;

/**
 * Carrybee merchant panel: three-step website sign-in (security token → login → session), then the
 * customer page of the merchant's business. "Not found" means the courier has no parcels for the number.
 */
class CarrybeeMerchantLogin extends MerchantLoginProvider
{
    private const SITE = 'https://merchant.carrybee.com';

    private const API = 'https://api-merchant.carrybee.com';

    public function key(): string
    {
        return 'carrybee';
    }

    public function name(): string
    {
        return 'Carrybee';
    }

    protected function signIn(): array
    {
        $csrf = $this->http(self::SITE, ['Referer' => self::SITE.'/login'])->get(self::SITE.'/api/auth/csrf');
        $csrfToken = (string) $csrf->json('csrfToken');
        if (! $csrf->successful() || $csrfToken === '') {
            $this->failedSignIn($csrf);
        }
        $cookies = self::cookies($csrf);

        $login = $this->http(self::SITE, ['Referer' => self::SITE.'/login', 'x-auth-return-redirect' => '1'])
            ->withCookies($cookies, 'merchant.carrybee.com')->withoutRedirecting()->asForm()
            ->post(self::SITE.'/api/auth/callback/login', [
                'phone' => '+88'.ltrim((string) $this->login, '+'),
                'password' => $this->password,
                'csrfToken' => $csrfToken,
                'callbackUrl' => self::SITE.'/login',
            ]);
        $cookies = array_merge($cookies, self::cookies($login));
        if (! collect($cookies)->keys()->contains(fn (string $name) => str_contains($name, 'authjs.session-token'))) {
            $this->failedSignIn($login);
        }

        $session = $this->http(self::SITE)->withCookies($cookies, 'merchant.carrybee.com')->get(self::SITE.'/api/auth/session');
        $token = (string) ($session->json('accessToken') ?? $session->json('user.accessToken') ?? '');
        $business = (string) ($session->json('user.selectedBusinessId') ?? $session->json('user.businessId') ?? $session->json('user.merchantBusinesses.0.businessId') ?? '');
        if (! $session->successful() || $token === '' || $business === '') {
            $this->failedSignIn($session);
        }

        return ['token' => $token, 'business' => $business];
    }

    protected function request(array $session, string $phone): Response
    {
        return $this->http(self::SITE)->withToken((string) $session['token'])
            ->get(self::API.'/api/v2/businesses/'.rawurlencode((string) $session['business']).'/customers/'.rawurlencode('+88'.$phone));
    }

    protected function parse(Response $response): CourierRecord
    {
        if ($response->status() === 404) {
            return CourierRecord::fromCounts(0, 0);
        }
        $data = $response->json('data');
        if (! $response->successful() || ! is_array($data) || ($response->json('error') ?? false) === true || ! is_numeric($data['total_order'] ?? null)) {
            $this->unexpected();
        }
        $total = (int) $data['total_order'];
        // Carrybee also gives the name the customer used on their parcels: shown on Courier check.
        $name = is_string($data['name'] ?? null) ? mb_substr(trim(preg_replace('/\s+/', ' ', $data['name']) ?? ''), 0, 100) : '';

        return CourierRecord::fromCounts($total, $total - (int) ($data['cancelled_order'] ?? 0), (int) ($data['fraud_count'] ?? 0),
            raw: array_filter(['customer_name' => $name]));
    }

    /** @return array<string, string> */
    private static function cookies(Response $response): array
    {
        $out = [];
        foreach ($response->cookies()->toArray() as $cookie) {
            $out[(string) $cookie['Name']] = (string) $cookie['Value'];
        }

        return $out;
    }
}
