<?php

namespace App\Domain\Settings;

use App\Livewire\Admin;
use Livewire\Component;

/**
 * Public demo: a demo shop whose admin login is shown to everyone
 * (APP_MODE=demo and HELLOSQUARE_PUBLIC_DEMO=true).
 *
 * Visitors may open every admin page and try products, orders, marketing and content,
 * but actions that could hurt the server or lock other visitors out are refused on the
 * server: installing updates, staff and role changes, the visitor's own password, email
 * and two-step settings, and integrations that send data to outside services.
 */
class PublicDemo
{
    /** The shared admin login shown on the sign-in page (created by the demo seeder). */
    public const LOGIN = 'admin';

    public const PASSWORD = 'admin';

    public const MESSAGE = 'This is turned off in the public demo. Install HelloSquare on your own server to use it.';

    /**
     * Admin components whose actions are refused. Their pages still open, so visitors
     * can see every setting.
     *
     * @var list<class-string<Component>>
     */
    public const LOCKED_COMPONENTS = [
        Admin\System\Updates::class,
        Admin\Employees\Index::class,
        Admin\Employees\Form::class,
        Admin\Roles\Index::class,
        Admin\Roles\Edit::class,
        Admin\Profile::class,
        Admin\Settings\Ai::class,
        Admin\Settings\CourierRecords::class,
        Admin\Settings\Couriers::class,
        Admin\Settings\Email::class,
        Admin\Settings\OrderManagement::class,
        Admin\Settings\Payments::class,
        Admin\Settings\Sms::class,
        Admin\Settings\Telegram::class,
        Admin\Settings\TrackingSettings::class,
        Admin\Settings\Website::class,
    ];

    /**
     * Account routes refused in the public demo (password, email, two-step).
     *
     * @var list<string>
     */
    public const LOCKED_ROUTES = [
        'user-password.update',
        'user-profile-information.update',
        'two-factor.enable',
        'two-factor.disable',
        'two-factor.confirm',
        'two-factor.regenerate-recovery-codes',
    ];

    /** Livewire built-ins that only change what is on screen; they stay allowed. */
    private const VIEW_ONLY_CALLS = ['$refresh', '$set', '$toggle', '$commit'];

    public static function enabled(): bool
    {
        return AppMode::isDemo() && (bool) config('hellosquare.public_demo', false);
    }

    public static function blocksCall(Component $component, string $method): bool
    {
        if (! self::enabled() || in_array($method, self::VIEW_ONLY_CALLS, true)) {
            return false;
        }

        foreach (self::LOCKED_COMPONENTS as $class) {
            if ($component instanceof $class) {
                return true;
            }
        }

        return false;
    }

    public static function blocksRoute(?string $routeName): bool
    {
        return self::enabled() && $routeName !== null && in_array($routeName, self::LOCKED_ROUTES, true);
    }
}
