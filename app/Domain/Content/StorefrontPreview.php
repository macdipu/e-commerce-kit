<?php

namespace App\Domain\Content;

use App\Domain\Access\Permission;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

/**
 * "Preview before saving" for Settings → Storefront.
 *
 * The unsaved choices are kept in the staff member's own session (never in the database)
 * and used instead of the saved settings only on shop pages, only in that browser, only
 * for staff who may edit the storefront, and only for 60 minutes. Customers always see
 * the saved shop. Saving, Discard or "Exit preview" ends it.
 */
final class StorefrontPreview
{
    public const SESSION_KEY = 'hs.storefront_preview';

    public const MINUTES = 60;

    private const ENDED = 'hs.storefront_preview_ended.';

    /** Only these settings can be previewed. */
    private const ALLOWED_PREFIXES = ['storefront.', 'business.facebook_url', 'business.instagram_url'];

    /** @param array<string, mixed> $values setting key => unsaved value */
    public static function put(array $values): void
    {
        $values = array_filter($values, self::allowed(...), ARRAY_FILTER_USE_KEY);
        session()->put(self::SESSION_KEY, ['id' => Str::random(20), 'at' => now()->timestamp, 'values' => $values]);
    }

    public static function clear(): void
    {
        if (app()->bound('session')) {
            // A preview page still loading saves the old session after this one, and would bring the preview back.
            $id = session(self::SESSION_KEY.'.id');
            if (is_string($id)) {
                Cache::put(self::ENDED.$id, true, now()->addMinutes(self::MINUTES + 1));
            }
            session()->forget(self::SESSION_KEY);
        }
    }

    public static function active(): bool
    {
        return self::overrides() !== [];
    }

    /**
     * Unsaved values to use for this request, or [] (no preview, not staff, an admin page,
     * expired). Worked out once per request.
     *
     * @return array<string, mixed>
     */
    public static function overrides(): array
    {
        if (! app()->bound('request') || (app()->runningInConsole() && ! app()->runningUnitTests())) {
            return [];
        }
        $request = request();
        // Settings read before the session has started (early middleware) never see a preview,
        // and must not stop later reads in the same request from seeing it.
        if (! $request->hasSession() || ! $request->session()->isStarted()) {
            return [];
        }
        if ($request->attributes->has(self::SESSION_KEY)) {
            return $request->attributes->get(self::SESSION_KEY);
        }
        // Set first: the checks below may read settings themselves.
        $request->attributes->set(self::SESSION_KEY, []);

        try {
            $values = self::compute($request);
        } catch (Throwable $e) {
            report($e);
            $values = [];
        }
        $request->attributes->set(self::SESSION_KEY, $values);

        return $values;
    }

    /** @return array<string, mixed> */
    private static function compute(Request $request): array
    {
        if (! $request->hasSession()) {
            return [];
        }
        $draft = $request->session()->get(self::SESSION_KEY);
        if (! is_array($draft) || ! is_array($draft['values'] ?? null) || ! is_int($draft['at'] ?? null)) {
            return [];
        }
        if ($draft['at'] < now()->subMinutes(self::MINUTES)->timestamp || Cache::has(self::ENDED.($draft['id'] ?? ''))) {
            $request->session()->forget(self::SESSION_KEY);

            return [];
        }
        if (! self::isShopRequest($request) || ! $request->user('web')?->can(Permission::ManageContent->value)) {
            return [];
        }

        return array_filter($draft['values'], self::allowed(...), ARRAY_FILTER_USE_KEY);
    }

    /** Shop pages, and Livewire updates sent from shop pages; never the admin. */
    private static function isShopRequest(Request $request): bool
    {
        $admin = trim((string) config('hellosquare.admin_path', 'admin'), '/');
        $underAdmin = fn (string $path): bool => $path === $admin || str_starts_with($path, $admin.'/');
        if ($underAdmin(trim($request->path(), '/'))) {
            return false;
        }
        if ($request->hasHeader('X-Livewire') || str_contains($request->path(), 'livewire')) {
            $referer = (string) $request->headers->get('referer');

            return $referer !== '' && ! $underAdmin(trim((string) parse_url($referer, PHP_URL_PATH), '/'));
        }

        return true;
    }

    private static function allowed(string $key): bool
    {
        foreach (self::ALLOWED_PREFIXES as $prefix) {
            if (str_starts_with($key, $prefix)) {
                return true;
            }
        }

        return false;
    }
}
