<?php

namespace App\Addons;

use Composer\Autoload\ClassLoader;
use Illuminate\Contracts\Foundation\Application;

/**
 * Finds add-ons and starts them. The core never asks whether an add-on (free or Pro) is installed:
 * an add-on that is present registers itself through Hooks; one that is absent simply isn't there.
 *
 * Folders searched (config hellosquare.addons.paths): addons/ in the project (shipped add-ons) and
 * storage/app/addons/ (add-ons installed later, kept across updates). Each sub-folder with an
 * addon.json is one add-on. HELLOSQUARE_ADDONS_DISABLED=slug,slug switches add-ons off.
 */
final class AddonManager
{
    /** @var array<string, Addon> */
    private array $addons = [];

    private bool $discovered = false;

    public function __construct(private Application $app) {}

    /** @return array<string, Addon> */
    public function all(): array
    {
        if (! $this->discovered) {
            $this->discover();
        }

        return $this->addons;
    }

    public function has(string $slug): bool
    {
        return isset($this->all()[$slug]);
    }

    public function get(string $slug): ?Addon
    {
        return $this->all()[$slug] ?? null;
    }

    /** Autoload each add-on's classes and register its service provider. */
    public function boot(): void
    {
        $loader = $this->classLoader();
        foreach ($this->all() as $addon) {
            $loader?->addPsr4($addon->namespace, $addon->path('src'));
            if (class_exists($addon->provider)) {
                $this->app->register($addon->provider);
            }
        }
    }

    private function discover(): void
    {
        $this->discovered = true;
        $disabled = (array) config('hellosquare.addons.disabled', []);
        foreach ((array) config('hellosquare.addons.paths', []) as $root) {
            foreach (glob(rtrim((string) $root, '/\\').'/*', GLOB_ONLYDIR) ?: [] as $folder) {
                $addon = Addon::fromFolder($folder);
                if ($addon && ! isset($this->addons[$addon->slug]) && ! in_array($addon->slug, $disabled, true)) {
                    $this->addons[$addon->slug] = $addon;
                }
            }
        }
        ksort($this->addons);
    }

    private function classLoader(): ?ClassLoader
    {
        foreach (spl_autoload_functions() as $fn) {
            if (is_array($fn) && $fn[0] instanceof ClassLoader) {
                return $fn[0];
            }
        }

        return null;
    }
}
