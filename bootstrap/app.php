<?php

use App\Http\Controllers\AddonAssetController;
use App\Http\Middleware\CaptureUtm;
use App\Http\Middleware\CountStoreVisit;
use App\Http\Middleware\CustomerApiDoor;
use App\Http\Middleware\EnsureStaffIsActive;
use App\Http\Middleware\KeepCustomerSignedIn;
use App\Http\Middleware\LimitPageCalls;
use App\Http\Middleware\LimitWebhookSize;
use App\Http\Middleware\MeasureUsage;
use App\Http\Middleware\PublicDemoLock;
use App\Http\Middleware\RequireModule;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetupMode;
use App\Http\Middleware\ShopClosed;
use App\Http\Middleware\TrackingCookies;
use App\Http\Middleware\UseAdminLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            Route::middleware(['api', LimitWebhookSize::class])
                ->prefix('webhooks')
                ->group(base_path('routes/webhooks.php'));

            // Built JS/CSS of add-ons (no session: plain files, long cache).
            Route::get('/addon-assets/{slug}/{path}', AddonAssetController::class)
                ->where(['slug' => '[a-z0-9-]+', 'path' => '[A-Za-z0-9_./-]+'])
                ->name('addon-asset');
            // Ordering API and MCP endpoint for AI agents (no session, no CSRF token).
            Route::middleware('api')->group(base_path('routes/agents.php'));
            // For a customer mobile app: bearer tokens, no session, no cookies.
            Route::middleware(['api', CustomerApiDoor::class])->prefix('api/v1')->name('api.v1.')->group(base_path('routes/api.php'));

            Route::middleware(['web', UseAdminLocale::class, 'auth', 'staff.active'])
                ->prefix(config('ecom.admin_path'))
                ->name('admin.')
                ->group(base_path('routes/admin.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(prepend: [SetupMode::class], append: [SecurityHeaders::class, LimitPageCalls::class, PublicDemoLock::class, ShopClosed::class, CaptureUtm::class, TrackingCookies::class, KeepCustomerSignedIn::class, CountStoreVisit::class]);

        // Admin → Resource usage: what every request cost, noted after the answer was sent.
        $middleware->append(MeasureUsage::class);

        // The update screen keeps reading progress while the shop shows "back soon".
        $middleware->preventRequestsDuringMaintenance(except: ['.well-known/ecom/update']);

        // Set by browser JavaScript (consent banner, ad platforms): must not be encrypted.
        $middleware->encryptCookies(except: ['hs_consent', '_fbp', '_fbc', '_ga', '_ttp', 'hs_uid']);

        // Visit counter beacon (sendBeacon on page close; landing pages carry no CSRF token). It only adds
        // capped numbers to the sender's own row, and its SameSite=Lax cookie is never sent cross-site.
        $middleware->validateCsrfTokens(except: ['visit-beat']);

        $middleware->alias([
            'module' => RequireModule::class,
            'staff.active' => EnsureStaffIsActive::class,
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
        ]);

        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('admin.dashboard'));

        // Trusted proxies (Cloudflare ranges by default): config/trustedproxy.php
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
