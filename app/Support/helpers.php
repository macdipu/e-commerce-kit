<?php

use App\Addons\AddonManager;
use App\Domain\Settings\SettingsRepository;

if (! function_exists('settings')) {
    /**
     * Read a business setting: settings('business.name').
     * With no arguments, returns the SettingsRepository.
     */
    function settings(?string $key = null, mixed $default = null): mixed
    {
        $repository = app(SettingsRepository::class);

        return $key === null ? $repository : $repository->get($key, $default);
    }
}

if (! function_exists('admin_path')) {
    /** URL path of the admin panel, e.g. admin_path('employees') => "/admin/employees". */
    function admin_path(string $path = ''): string
    {
        return '/'.trim(config('hellosquare.admin_path').'/'.ltrim($path, '/'), '/');
    }
}

if (! function_exists('bn_today')) {
    /** Today for the admin, e.g. "14 Dec 2026 - সোমবার" (day of the week in Bengali). */
    function bn_today(): string
    {
        $days = ['রবিবার', 'সোমবার', 'মঙ্গলবার', 'বুধবার', 'বৃহস্পতিবার', 'শুক্রবার', 'শনিবার'];

        return now()->format('j M Y').' - '.$days[now()->dayOfWeek];
    }
}

if (! function_exists('addon_asset')) {
    /** URL of a built file in an add-on's public/ folder, e.g. addon_asset('phone', 'phone.js'). */
    function addon_asset(string $slug, string $path): string
    {
        $file = app(AddonManager::class)->get($slug)?->path('public/'.$path);

        return route('addon-asset', ['slug' => $slug, 'path' => $path, 'v' => $file && is_file($file) ? filemtime($file) : null]);
    }
}
