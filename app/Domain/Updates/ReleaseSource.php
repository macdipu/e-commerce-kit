<?php

namespace App\Domain\Updates;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Reads releases of the official HelloSquare repository (config hellosquare.updates.repo)
 * from the GitHub API. Each release carries hellosquare-X.Y.Z.zip and its .sha256 file.
 * HELLOSQUARE_UPDATE_TOKEN is only needed while the repository is private.
 */
class ReleaseSource
{
    public function latest(): ?Release
    {
        $response = $this->api()->get($this->base().'/releases/latest');
        if ($response->status() === 404) {
            return null;
        }
        if (! $response->successful()) {
            throw new RuntimeException('GitHub answered '.$response->status().' while checking for updates.');
        }

        return $this->toRelease((array) $response->json());
    }

    public function download(string $url, string $to): void
    {
        $request = Http::timeout(600)->connectTimeout(15)->withUserAgent('HelloSquare-Updater')->sink($to);
        if ($token = config('hellosquare.updates.token')) {
            $request = $request->withToken($token)->accept('application/octet-stream');
        }
        $response = $request->get($url);
        if (! $response->successful()) {
            @unlink($to);
            throw new RuntimeException('Download failed (HTTP '.$response->status().').');
        }
    }

    public function text(string $url): string
    {
        $request = Http::timeout(30)->withUserAgent('HelloSquare-Updater');
        if ($token = config('hellosquare.updates.token')) {
            $request = $request->withToken($token)->accept('application/octet-stream');
        }
        $response = $request->get($url);
        if (! $response->successful()) {
            throw new RuntimeException('Could not read '.$url.' (HTTP '.$response->status().').');
        }

        return $response->body();
    }

    /** @param array<string, mixed> $data */
    private function toRelease(array $data): ?Release
    {
        $version = Version::normalise((string) ($data['tag_name'] ?? ''));
        if (! $version || ($data['draft'] ?? false) || ($data['prerelease'] ?? false)) {
            return null;
        }
        $assets = collect((array) ($data['assets'] ?? []))->keyBy('name');
        $zip = $assets->get(Release::zipName($version));
        $sum = $assets->get(Release::zipName($version).'.sha256');
        if (! $zip || ! $sum) {
            return null; // a release without the ready-made package cannot be installed from the panel
        }
        // With a token (private repository) assets must be fetched through the API URL.
        $url = fn (array $asset) => config('hellosquare.updates.token') ? $asset['url'] : $asset['browser_download_url'];

        return new Release($version, Str::limit((string) ($data['body'] ?? ''), 20000), $url($zip), $url($sum), $data['published_at'] ?? null);
    }

    private function api(): PendingRequest
    {
        $request = Http::timeout(20)->connectTimeout(10)->withUserAgent('HelloSquare-Updater')->accept('application/vnd.github+json');

        return ($token = config('hellosquare.updates.token')) ? $request->withToken($token) : $request;
    }

    private function base(): string
    {
        return 'https://api.github.com/repos/'.trim((string) config('hellosquare.updates.repo'), '/');
    }
}
