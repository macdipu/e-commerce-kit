<?php

namespace App\Domain\Catalog\Import;

use App\Domain\Media\UploadRules;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Downloads a photo from an address in a product file.
 *
 * The address comes from outside, so it may only lead to a public website: the name is looked up here,
 * every address it has must be public, and the download goes to exactly the address that was checked.
 * The same check runs again for every redirect. The file must be a photo within the usual limits.
 */
class RemotePhoto
{
    private const REDIRECTS = 3;

    private const SECONDS = 12;

    /** @return string path of a temporary file; the caller deletes it */
    public function fetch(string $url): string
    {
        for ($i = 0; $i <= self::REDIRECTS; $i++) {
            [$host, $port, $ip] = $this->check($url);
            $file = (string) tempnam(sys_get_temp_dir(), 'hs-photo');
            $keep = false;
            try {
                $response = Http::withOptions([
                    'allow_redirects' => false,
                    'sink' => $file,
                    'proxy' => '',
                    'curl' => [CURLOPT_RESOLVE => ["{$host}:{$port}:{$ip}"]],
                    // Stops a file that is too big while it is still coming in.
                    'progress' => function ($total, $done): void {
                        if (max($total, $done) > UploadRules::MAX_KB * 1024) {
                            throw new ImportException('the file is too big (up to '.(UploadRules::MAX_KB / 1024).' MB).');
                        }
                    },
                ])->withHeaders(['Accept' => 'image/webp,image/png,image/jpeg'])->withUserAgent('Mozilla/5.0 (compatible; product import)')
                    ->connectTimeout(5)->timeout(self::SECONDS)->get($url);

                if ($response->redirect()) {
                    $url = $this->absolute($response->header('Location'), $url);

                    continue;
                }
                if (! $response->successful()) {
                    throw new ImportException('the website answered “'.$response->status().'”.');
                }
                $this->checkPhoto($file);
                $keep = true;

                return $file;
            } catch (ConnectionException) {
                throw new ImportException('the website did not answer.');
            } finally {
                if (! $keep) {
                    @unlink($file);
                }
            }
        }

        throw new ImportException('the address keeps leading somewhere else.');
    }

    /** @return array{0: string, 1: int, 2: string} host, port and the checked public address */
    private function check(string $url): array
    {
        $parts = parse_url($url) ?: [];
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = strtolower($parts['host'] ?? '');
        $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
        if (! in_array($scheme, ['http', 'https'], true) || $host === '' || isset($parts['user']) || ! in_array($port, [80, 443], true)
            || preg_match('/^[a-z0-9.-]+$/', $host) !== 1) {
            throw new ImportException('this address cannot be used.');
        }
        $ips = $this->lookup($host);
        if ($ips === []) {
            throw new ImportException('the website was not found.');
        }
        foreach ($ips as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE) === false) {
                throw new ImportException('this address is not a public website.');
            }
        }

        return [$host, $port, $ips[0]];
    }

    /** @return list<string> */
    protected function lookup(string $host): array
    {
        return gethostbynamel($host) ?: [];
    }

    private function absolute(string $location, string $from): string
    {
        if (preg_match('#^https?://#i', $location) === 1) {
            return $location;
        }
        $parts = parse_url($from) ?: [];
        if (str_starts_with($location, '//')) {
            return ($parts['scheme'] ?? 'https').':'.$location;
        }
        if (! str_starts_with($location, '/')) {
            throw new ImportException('this address leads to a page that cannot be used.');
        }

        return ($parts['scheme'] ?? 'https').'://'.($parts['host'] ?? '').(isset($parts['port']) ? ':'.$parts['port'] : '').$location;
    }

    private function checkPhoto(string $file): void
    {
        clearstatcache(true, $file);
        if (filesize($file) > UploadRules::MAX_KB * 1024) {
            throw new ImportException('the file is too big (up to '.(UploadRules::MAX_KB / 1024).' MB).');
        }
        $info = @getimagesize($file);
        if ($info === false || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            throw new ImportException('this address does not lead to a photo (JPG, PNG or WebP). Use the address of the picture itself, not of a page.');
        }
        if ($info[0] > UploadRules::MAX_PIXELS || $info[1] > UploadRules::MAX_PIXELS) {
            throw new ImportException('the photo is too big in pixels (at most '.UploadRules::MAX_PIXELS.' × '.UploadRules::MAX_PIXELS.').');
        }
    }
}
