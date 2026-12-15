<?php

namespace App\Addons;

/**
 * One add-on: a folder with an addon.json, found by AddonManager.
 *
 *   addons/<slug>/addon.json   {"slug", "name", "tier": "free"|"pro", "version", "namespace", "provider", "description"}
 *   addons/<slug>/src/          PHP classes (PSR-4 under "namespace")
 *   addons/<slug>/routes/       admin.php, webhooks.php, web.php (loaded by AddonServiceProvider helpers)
 *   addons/<slug>/resources/views, database/migrations, public/ (built JS/CSS), tests/
 *
 * Free and Pro add-ons work the same way; "tier" is only a label. Moving a feature between the free
 * core and Pro is moving its folder between the public and the private repository.
 */
final class Addon
{
    /** @param  array<string, mixed>  $meta */
    public function __construct(
        public readonly string $slug,
        public readonly string $name,
        public readonly string $tier,
        public readonly string $version,
        public readonly string $path,
        public readonly string $namespace,
        public readonly string $provider,
        public readonly string $description = '',
        public readonly array $meta = [],
    ) {}

    public static function fromFolder(string $path): ?self
    {
        $file = $path.DIRECTORY_SEPARATOR.'addon.json';
        if (! is_file($file)) {
            return null;
        }
        $meta = json_decode((string) file_get_contents($file), true);
        if (! is_array($meta) || ! preg_match('/^[a-z0-9][a-z0-9-]{0,40}$/', (string) ($meta['slug'] ?? ''))
            || empty($meta['namespace']) || empty($meta['provider'])) {
            return null;
        }

        return new self(
            slug: $meta['slug'],
            name: (string) ($meta['name'] ?? $meta['slug']),
            tier: ($meta['tier'] ?? 'free') === 'pro' ? 'pro' : 'free',
            version: (string) ($meta['version'] ?? '0.0.0'),
            path: $path,
            namespace: rtrim((string) $meta['namespace'], '\\').'\\',
            provider: (string) $meta['provider'],
            description: (string) ($meta['description'] ?? ''),
            meta: $meta,
        );
    }

    public function path(string $relative = ''): string
    {
        return $relative === '' ? $this->path : $this->path.DIRECTORY_SEPARATOR.ltrim($relative, '/\\');
    }
}
