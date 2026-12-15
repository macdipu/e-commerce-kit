<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs out staff whose account was deactivated while they were logged in, and
 * keeps staff who must use two-step verification (but have not set it up) on
 * My profile until they turn it on. Also runs for Livewire updates (persistent
 * middleware), so a page left open cannot be used to get around either rule.
 */
class EnsureStaffIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && ! $user->maySignIn()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['email' => 'Your account has been deactivated.']);
        }

        if ($user instanceof User && $user->mustSetUpTwoFactor() && ! $this->isProfilePage($request)) {
            if ($request->expectsJson()) {
                abort(403, 'Turn on two-step verification in My profile first.');
            }

            return redirect()->route('admin.profile')
                ->with('status', 'Your shop asks you to turn on two-step verification before using the admin. Set it up below.');
        }

        return $next($request);
    }

    private function isProfilePage(Request $request): bool
    {
        $profile = '/'.ltrim((string) parse_url(route('admin.profile'), PHP_URL_PATH), '/');

        return '/'.ltrim($request->path(), '/') === $profile;
    }
}
