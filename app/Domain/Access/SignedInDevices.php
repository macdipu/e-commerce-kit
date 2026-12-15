<?php

namespace App\Domain\Access;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A staff member's signed-in browsers ("devices"), read from the database session
 * store (SESSION_DRIVER=database). Session ids never leave the server: the page only
 * sees a keyed hash of each id. With another session driver the list is empty and
 * only "sign out everywhere else" (remember-me cookies) is possible.
 */
class SignedInDevices
{
    public function available(): bool
    {
        return config('session.driver') === 'database';
    }

    /**
     * @return list<array{key: string, name: string, ip: ?string, last_active: Carbon, current: bool}>
     */
    public function for(User $user, string $currentSessionId): array
    {
        if (! $this->available()) {
            return [];
        }

        return $this->table()
            ->where('user_id', $user->getKey())
            ->orderByDesc('last_activity')
            ->limit(20)
            ->get(['id', 'ip_address', 'user_agent', 'last_activity'])
            ->map(fn ($s) => [
                'key' => $this->key((string) $s->id),
                'name' => self::deviceName((string) $s->user_agent),
                'ip' => $s->ip_address,
                'last_active' => Carbon::createFromTimestamp((int) $s->last_activity),
                'current' => hash_equals((string) $s->id, $currentSessionId),
            ])
            ->values()
            ->all();
    }

    /** Sign out one other browser. Returns false when there is no such session (or it is this one). */
    public function signOut(User $user, string $key, string $currentSessionId): bool
    {
        if (! $this->available()) {
            return false;
        }

        $target = $this->table()->where('user_id', $user->getKey())->pluck('id')
            ->first(fn ($id) => hash_equals($this->key((string) $id), $key));

        if ($target === null || hash_equals((string) $target, $currentSessionId)) {
            return false;
        }

        $this->table()->where('id', $target)->where('user_id', $user->getKey())->delete();
        $this->forgetRememberedBrowsers($user);

        return true;
    }

    /** Sign out every browser except this one. Returns how many sessions were ended. */
    public function signOutOthers(User $user, string $currentSessionId): int
    {
        $count = $this->available()
            ? $this->table()->where('user_id', $user->getKey())->where('id', '!=', $currentSessionId)->delete()
            : 0;
        $this->forgetRememberedBrowsers($user);

        return $count;
    }

    /**
     * Sign the person out of every browser, including any they are using right now (after a
     * password or two-step reset done by someone else, or from the server). Returns how many
     * sessions were ended.
     */
    public function signOutAll(User $user): int
    {
        $count = $this->available() ? $this->table()->where('user_id', $user->getKey())->delete() : 0;
        $user->setRememberToken(Str::random(60));
        $user->saveQuietly();

        return $count;
    }

    /**
     * A "keep me signed in" cookie would sign a removed browser straight back in, so give the
     * account a new remember token. This browser gets a fresh cookie if it had one.
     */
    private function forgetRememberedBrowsers(User $user): void
    {
        $user->setRememberToken(Str::random(60));
        $user->saveQuietly();

        $guard = Auth::guard('web');
        if (request()->cookies->has($guard->getRecallerName())) {
            // Same value and lifetime (400 days) Laravel itself uses for the remember-me cookie.
            Cookie::queue(Cookie::make(
                $guard->getRecallerName(),
                $user->getAuthIdentifier().'|'.$user->getRememberToken().'|'.$user->getAuthPassword(),
                576000,
            ));
        }
    }

    /** "Chrome on Windows", "Safari on iPhone", … from a user agent string. */
    public static function deviceName(string $ua): string
    {
        $browser = match (true) {
            $ua === '' => null,
            str_contains($ua, 'Edg/') => 'Edge',
            str_contains($ua, 'OPR/') || str_contains($ua, 'Opera') => 'Opera',
            str_contains($ua, 'SamsungBrowser') => 'Samsung Internet',
            str_contains($ua, 'Firefox/') || str_contains($ua, 'FxiOS') => 'Firefox',
            str_contains($ua, 'Chrome/') || str_contains($ua, 'CriOS') => 'Chrome',
            str_contains($ua, 'Safari/') => 'Safari',
            default => null,
        };
        $os = match (true) {
            $ua === '' => null,
            str_contains($ua, 'iPhone') => 'iPhone',
            str_contains($ua, 'iPad') => 'iPad',
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Mac OS X') || str_contains($ua, 'Macintosh') => 'Mac',
            str_contains($ua, 'CrOS') => 'ChromeOS',
            str_contains($ua, 'Linux') => 'Linux',
            default => null,
        };

        return match (true) {
            $browser && $os => $browser.' on '.$os,
            (bool) $browser => $browser,
            (bool) $os => 'Browser on '.$os,
            default => 'Unknown browser',
        };
    }

    private function key(string $sessionId): string
    {
        return hash_hmac('sha256', $sessionId, (string) config('app.key'));
    }

    private function table(): Builder
    {
        return DB::connection(config('session.connection'))->table((string) config('session.table', 'sessions'));
    }
}
