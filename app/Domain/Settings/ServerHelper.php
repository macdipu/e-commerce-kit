<?php

namespace App\Domain\Settings;

use Illuminate\Support\Facades\File;

/**
 * Talks to the root helper on servers set up with scripts/install.sh (scripts/server-helper.sh).
 * The web app never runs anything as root: it drops a small request file, and the helper (cron,
 * every minute) points Nginx at the new domain, gets HTTPS and writes back a result file.
 * On shared hosting there is no helper: the owner sets the domain in the hosting panel instead.
 */
final class ServerHelper
{
    /** Must match NAME_RE in scripts/server-helper.sh. */
    public const NAME_PATTERN = '/^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]([a-z0-9-]{0,61}[a-z0-9])?$/';

    public static function dir(): string
    {
        return storage_path('app/server');
    }

    /** @return array<string, mixed>|null */
    private static function read(string $file): ?array
    {
        $path = self::dir().'/'.$file;
        if (! is_file($path) || is_link($path)) {
            return null;
        }
        $data = json_decode((string) file_get_contents($path, length: 4096), true);

        return is_array($data) ? $data : null;
    }

    /** True when the helper checked in during the last few minutes. */
    public static function available(): bool
    {
        $beat = self::read('helper.json');

        return $beat !== null && (int) ($beat['seen_at'] ?? 0) >= time() - 180;
    }

    /** The server's HTTPS kind: letsencrypt | cloudflare | none (null without a helper). */
    public static function httpsMode(): ?string
    {
        return self::available() ? (string) (self::read('helper.json')['https'] ?? 'none') : null;
    }

    /** The server's public IPv4 address, for the A record (null when unknown). */
    public static function ip(): ?string
    {
        $ip = self::available() ? (string) (self::read('helper.json')['ip'] ?? '') : '';

        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ? $ip : null;
    }

    /** Turn "https://www.MyShop.com/path" into "www.myshop.com"; null when it is not a domain name. */
    public static function domainFrom(string $input): ?string
    {
        $input = strtolower(trim($input));
        $input = (string) preg_replace('~^[a-z]+://~', '', $input);
        $host = explode('/', $input, 2)[0];
        $host = rtrim(explode(':', $host, 2)[0], '.');

        return strlen($host) <= 253 && preg_match(self::NAME_PATTERN, $host) ? $host : null;
    }

    public static function request(string $domain): void
    {
        File::ensureDirectoryExists(self::dir());
        File::delete(self::dir().'/domain-result.json');
        File::put(self::dir().'/domain-request.json', (string) json_encode(['domain' => $domain, 'requested_at' => time()]));
    }

    /** True while a request waits for the helper or is being worked on. */
    public static function busy(): bool
    {
        return is_file(self::dir().'/domain-request.json') || (self::result()['status'] ?? null) === 'working';
    }

    /** @return array{status: string, message: string, domain: string, finished_at: int}|null */
    public static function result(): ?array
    {
        $r = self::read('domain-result.json');

        return $r === null ? null : [
            'status' => (string) ($r['status'] ?? ''),
            'message' => (string) ($r['message'] ?? ''),
            'domain' => (string) ($r['domain'] ?? ''),
            'finished_at' => (int) ($r['finished_at'] ?? 0),
        ];
    }

    public static function clearResult(): void
    {
        File::delete(self::dir().'/domain-result.json');
    }
}
