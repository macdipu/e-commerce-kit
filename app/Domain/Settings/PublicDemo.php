<?php

namespace App\Domain\Settings;

use App\Livewire\Admin;
use Livewire\Component;
use Livewire\Features\SupportEvents\SupportEvents;

/**
 * Public demo: a demo shop whose admin login is shown to everyone
 * (APP_MODE=demo and HELLOSQUARE_PUBLIC_DEMO=true).
 *
 * The admin is view-only. Visitors may open every admin page, switch tabs, filter,
 * search, page through lists, open forms and download exports, but every action that
 * would change something (save, delete, status changes, uploads, bookings, tests,
 * outside services, the visitor's own password and two-step settings) is refused on
 * the server with MESSAGE. The shop itself keeps working so visitors can try ordering.
 *
 * The check is an allow-list: a new admin button is refused in the public demo until its
 * method is added to VIEW_ONLY_ACTIONS here, after checking that it only changes what is
 * on screen.
 */
class PublicDemo
{
    /** The shared admin login shown on the sign-in page (created by the demo seeder). */
    public const LOGIN = 'admin';

    public const PASSWORD = 'admin';

    public const MESSAGE = 'Sorry, this is the demo admin: you can look around, but you cannot make changes. Install HelloSquare on your own server to use it.';

    /** Livewire built-ins that only change what is on screen; allowed on every admin page. */
    private const VIEW_ONLY_CALLS = ['$refresh', '$set', '$toggle', '$commit'];

    /**
     * Admin component methods that only change what is on screen (open or close a form,
     * switch a tab, page through a list, download an export). '*' applies to every admin
     * component; a class key applies to that component only, for method names that save
     * something on other pages.
     *
     * @var array<string, list<string>>
     */
    public const VIEW_ONLY_ACTIONS = [
        '*' => [
            // Lists: pages, tabs, filters, layout.
            'gotoPage', 'nextPage', 'previousPage', 'setPage', 'resetPage',
            'setTab', 'setLayout', 'clearFilters',
            // Open and close forms and panels (nothing is saved until Save, which is refused).
            'edit', 'cancel', 'close', 'openAdd', 'cancelAdd', 'startCreate', 'cancelCreate',
            'startEdit', 'stopEdit', 'startReply', 'cancelAsk', 'askSignOut',
            'openSms', 'closeSms', 'smsRecipient', 'openStock', 'closeStock',
            'startVariations', 'pickCategory', 'pickSubCategory', 'completion', 'selectSection',
            // Storefront look preview (this visitor's browser only) and CSV downloads.
            'preview', 'endPreview', 'export', 'exportIncomplete',
        ],
        Admin\AuditLogs\Index::class => ['toggle'],
        Admin\Categories\Index::class => ['create'],
        Admin\Content\Banners::class => ['create'],
        Admin\Landing\Design::class => ['go'],
        Admin\Marketing\Coupons::class => ['create'],
        Admin\Marketing\Offers::class => ['create'],
        Admin\Orders\ProductPicker::class => ['pick'],
        Admin\Orders\Create::class => ['addItem', 'removeItem'],
        Admin\Orders\Edit::class => ['addItem', 'removeItem'],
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

    /**
     * Admin form posts that stay allowed: the top bar bell's read markers, so its
     * links still open the pages they point to.
     *
     * @var list<string>
     */
    private const ALLOWED_ADMIN_POSTS = ['admin.attention.read-all', 'admin.attention.read', 'admin.attention.open'];

    public static function enabled(): bool
    {
        return AppMode::isDemo() && (bool) config('hellosquare.public_demo', false);
    }

    /**
     * Whether a Livewire action is refused: every admin action that is not on the
     * view-only list. Event listeners ("__dispatch") are checked by the method they run.
     *
     * @param  array<int, mixed>  $params
     */
    public static function blocksCall(Component $component, string $method, array $params = []): bool
    {
        if (! self::enabled() || ! str_starts_with($component::class, 'App\\Livewire\\Admin\\')) {
            return false;
        }

        if ($method === '__dispatch') {
            $event = $params[0] ?? null;
            if (! is_string($event)) {
                return true;
            }
            $method = (string) SupportEvents::getListenerMethodName($component, $event);
        }

        return ! self::isViewOnly($component, $method);
    }

    public static function isViewOnly(Component $component, string $method): bool
    {
        if (in_array($method, self::VIEW_ONLY_CALLS, true) || in_array($method, self::VIEW_ONLY_ACTIONS['*'], true)) {
            return true;
        }

        foreach (self::VIEW_ONLY_ACTIONS as $class => $methods) {
            if ($class !== '*' && $component instanceof $class && in_array($method, $methods, true)) {
                return true;
            }
        }

        return false;
    }

    /** Whether a plain request is refused: the account routes and every admin form post. */
    public static function blocksRequest(?string $routeName, string $httpMethod): bool
    {
        if (! self::enabled() || $routeName === null) {
            return false;
        }

        if (in_array($routeName, self::LOCKED_ROUTES, true)) {
            return true;
        }

        return str_starts_with($routeName, 'admin.')
            && ! in_array(strtoupper($httpMethod), ['GET', 'HEAD', 'OPTIONS'], true)
            && ! in_array($routeName, self::ALLOWED_ADMIN_POSTS, true);
    }
}
