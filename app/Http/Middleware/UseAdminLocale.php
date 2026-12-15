<?php

namespace App\Http\Middleware;

use App\Domain\Settings\SiteSettings;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The admin panel is in English (staff tooling) even when the storefront
 * language is Bangla. A staff member may pick their own language in My profile;
 * it applies to translated text (for example form error messages), while most
 * admin screens are written in English only. Registered as Livewire persistent
 * middleware so it also applies to Livewire update requests from admin pages.
 */
class UseAdminLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $preferred = $user instanceof User ? $user->locale : null;

        app()->setLocale(is_string($preferred) && isset(SiteSettings::LOCALES[$preferred])
            ? $preferred
            : config('hellosquare.admin_locale', 'en'));

        return $next($request);
    }
}
