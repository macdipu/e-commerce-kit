<?php

namespace App\Addons;

use App\Http\Middleware\UseAdminLocale;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Base class for an add-on's service provider. Gives the add-on the same route groups as the core
 * (admin, webhooks, shop), its views under "<slug>::", its migrations and its Hooks.
 *
 *   final class PhoneServiceProvider extends AddonServiceProvider
 *   {
 *       protected string $slug = 'phone';
 *       public function boot(): void { $this->bootAddon(); $this->hooks()->menuItem(...); }
 *   }
 */
abstract class AddonServiceProvider extends ServiceProvider
{
    protected string $slug;

    protected function addon(): Addon
    {
        return $this->app->make(AddonManager::class)->get($this->slug)
            ?? throw new \LogicException("Add-on {$this->slug} is not installed.");
    }

    protected function hooks(): Hooks
    {
        return $this->app->make(Hooks::class);
    }

    /** Views, migrations and routes found in the add-on's standard folders. */
    protected function bootAddon(): void
    {
        $addon = $this->addon();

        if (is_dir($views = $addon->path('resources/views'))) {
            $this->loadViewsFrom($views, $this->slug);
        }
        if (is_dir($migrations = $addon->path('database/migrations'))) {
            $this->loadMigrationsFrom($migrations);
        }
        if (! $this->app->routesAreCached()) {
            $this->loadAddonRoutes($addon);
        }
    }

    private function loadAddonRoutes(Addon $addon): void
    {
        if (is_file($file = $addon->path('routes/admin.php'))) {
            Route::middleware(['web', UseAdminLocale::class, 'auth', 'staff.active'])
                ->prefix(config('hellosquare.admin_path'))
                ->name('admin.')
                ->group($file);
        }
        if (is_file($file = $addon->path('routes/webhooks.php'))) {
            Route::middleware('api')->prefix('webhooks')->group($file);
        }
        if (is_file($file = $addon->path('routes/web.php'))) {
            Route::middleware('web')->group($file);
        }
    }
}
