<?php

namespace App\Domain\Messaging\Gateways;

use App\Domain\Messaging\Contracts\SmsGateway;
use App\Domain\Messaging\SmsResult;
use App\Domain\Support\Phone;
use App\Support\PublicHost;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Any SMS provider with a web API, local or global (Settings → SMS). The owner copies the address, the fields and the
 * words that mean "accepted" from the provider's API page; no code is needed and no company is built in.
 *
 * The address must be https and lead to a public website, redirects are not followed, and an answer counts as sent
 * only when it holds the success text: many providers answer HTTP 200 to a message they refused.
 */
class HttpSmsGateway implements SmsGateway
{
    use CleansAnswers;

    /** How the fields are sent => label in the admin panel. */
    public const METHODS = ['form' => 'POST, as a form', 'json' => 'POST, as JSON', 'get' => 'GET, in the address'];

    /** Tags the owner can use in the address, fields and headers. */
    public const TAGS = ['{phone}', '{phone88}', '{phoneplus}', '{message}', '{type}', '{sender}', '{api_key}', '{api_secret}', '{basic_auth}'];

    /** At least one of these must be used. */
    public const PHONE_TAG = '/\{phone(88|plus)?\}/';

    /**
     * @param  array<string, string>  $fields
     * @param  array<string, string>  $headers
     */
    public function __construct(
        private readonly string $key,
        private readonly string $url,
        private readonly string $method,
        private readonly array $fields,
        private readonly array $headers,
        private readonly string $success,
        private readonly string $apiKey,
        private readonly string $apiSecret,
        private readonly string $senderId,
    ) {}

    public function key(): string
    {
        return $this->key;
    }

    public function isConfigured(): bool
    {
        $all = $this->url.implode(' ', $this->fields).implode(' ', $this->headers);

        return self::isValidUrl($this->url) && isset(self::METHODS[$this->method]) && self::successTexts($this->success) !== []
            && str_contains($all, '{message}') && preg_match(self::PHONE_TAG, $all) === 1
            && ($this->apiKey !== '' || ! self::needs($all, 'api_key'))
            && ($this->apiSecret !== '' || ! self::needs($all, 'api_secret'))
            && ($this->senderId !== '' || ! str_contains($all, '{sender}'));
    }

    public function send(string $phone, string $message): SmsResult
    {
        if (! $this->isConfigured()) {
            return SmsResult::fail('The SMS provider is not set up completely (Settings → SMS).');
        }

        $host = (string) parse_url($this->url, PHP_URL_HOST);
        $ip = app(PublicHost::class)->ip($host);
        if ($ip === null) {
            return SmsResult::fail('The API address does not lead to a public website.');
        }

        $tags = [
            '{phone}' => $phone,
            '{phone88}' => Phone::toE164Digits($phone),
            '{phoneplus}' => '+'.Phone::toE164Digits($phone),
            '{message}' => $message,
            '{type}' => mb_check_encoding($message, 'ASCII') ? 'text' : 'unicode',
            '{api_key}' => $this->apiKey,
            '{api_secret}' => $this->apiSecret,
            '{basic_auth}' => $basic = base64_encode($this->apiKey.':'.$this->apiSecret),
            '{sender}' => $this->senderId,
        ];
        // strtr fills each tag once: a customer's text that looks like a tag stays text.
        $url = strtr($this->url, array_map(rawurlencode(...), $tags));
        $fields = array_map(fn (string $v) => strtr($v, $tags), $this->fields);

        $http = Http::withoutRedirecting()->timeout(15)->connectTimeout(5)
            ->withHeaders(array_map(fn (string $v) => str_replace(["\r", "\n"], ' ', strtr($v, $tags)), $this->headers))
            // Go to exactly the address that was checked.
            ->withOptions(['curl' => [CURLOPT_RESOLVE => ["{$host}:443:{$ip}"]]]);

        $response = match ($this->method) {
            // Fields go into the address by hand: a "query" option would drop what the address already has.
            'get' => $http->get($url.($fields === [] ? '' : (str_contains($url, '?') ? '&' : '?').http_build_query($fields, '', '&', PHP_QUERY_RFC3986))),
            'json' => $http->asJson()->post($url, Arr::undot($fields)),
            default => $http->asForm()->post($url, $fields),
        };

        if ($response->serverError()) {
            return SmsResult::fail('Provider HTTP '.$response->status(), retryable: true);
        }

        $answer = self::clean($response->body(), [$this->apiKey, $this->apiSecret, $basic], $phone, $message);
        $safe = ['http' => $response->status(), 'answer' => $answer];

        // The message is taken out before looking, so its own words can never count as "accepted".
        $where = str_replace([$message, trim((string) json_encode($message), '"'), trim((string) json_encode($message, JSON_UNESCAPED_UNICODE), '"')], '', $response->body());
        if ($response->successful() && Str::contains(self::squash($where), self::successTexts($this->success))) {
            return SmsResult::ok($safe);
        }

        return SmsResult::fail('Provider answered: '.($answer !== '' ? $answer : 'HTTP '.$response->status()), response: $safe);
    }

    /**
     * Reads "name = value" lines. Returns null when a line is not written like that.
     *
     * @return array<string, string>|null
     */
    public static function parse(string $lines): ?array
    {
        $out = [];
        foreach (preg_split('/\R/u', $lines) ?: [] as $line) {
            if (trim($line) === '') {
                continue;
            }
            if (preg_match('/^\s*([A-Za-z0-9_.\-\[\]]{1,80})\s*=\s*(.*?)\s*$/u', $line, $m) !== 1) {
                return null;
            }
            $out[$m[1]] = $m[2];
        }

        return $out;
    }

    /** Does this text use the saved key ("api_key") or the second one ("api_secret")? */
    public static function needs(string $text, string $secret): bool
    {
        return str_contains($text, '{'.$secret.'}') || str_contains($text, '{basic_auth}');
    }

    /**
     * The words that mean "accepted"; the owner may give several, with | between them.
     *
     * @return list<string>
     */
    public static function successTexts(string $success): array
    {
        return array_values(array_filter(array_map(self::squash(...), explode('|', $success)), fn (string $t) => mb_strlen($t) >= 2));
    }

    /** https, the usual port, no sign-in part, and no tag in the website name. */
    public static function isValidUrl(string $url): bool
    {
        return preg_match('#^https://[A-Za-z0-9-]+(\.[A-Za-z0-9-]+)+(:443)?([/?][^\s]*)?$#', $url) === 1;
    }

    /** Spaces and capital letters do not matter: {"status": "OK"} equals {"status":"ok"}. */
    private static function squash(string $text): string
    {
        return mb_strtolower((string) preg_replace('/\s+/', '', mb_scrub($text)));
    }
}
