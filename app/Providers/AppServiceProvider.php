<?php

namespace App\Providers;

use App\Addons\AddonManager;
use App\Addons\Hooks;
use App\Domain\Access\AccessManager;
use App\Domain\Access\AuditLogger;
use App\Domain\Access\Role;
use App\Domain\Cart\CartService;
use App\Domain\Checkout\OrderQuestions;
use App\Domain\Content\ShopWords;
use App\Domain\CustomerApi\AppTokens;
use App\Domain\Digital\DigitalGoods;
use App\Domain\Fraud\Listeners\AutoBlockReturners;
use App\Domain\Landing\LandingOffers;
use App\Domain\Messaging\LimitedTransport;
use App\Domain\Messaging\Listeners\QueueOrderEmails;
use App\Domain\Messaging\Listeners\QueueOrderSms;
use App\Domain\Messaging\Listeners\QueueTelegramAlerts;
use App\Domain\Messaging\MailAccounts;
use App\Domain\Orders\Events\OrderPlaced;
use App\Domain\Orders\Events\OrderStatusChanged;
use App\Domain\OrderSync\Listeners\QueueOrderSync;
use App\Domain\Payments\Events\PaymentReceived;
use App\Domain\Payments\Events\RefundIssued;
use App\Domain\Resources\Area;
use App\Domain\Resources\UsageMeter;
use App\Domain\Returns\Events\CustomerRequestAnswered;
use App\Domain\Returns\Listeners\CloseCustomerRequests;
use App\Domain\Settings\PublicDemo;
use App\Domain\Settings\SettingsRepository;
use App\Domain\Settings\SiteSettings;
use App\Domain\Support\CanonicalUrl;
use App\Domain\Tracking\Listeners\TrackConversions;
use App\Http\Middleware\EnsureStaffIsActive;
use App\Http\Middleware\UseAdminLocale;
use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Contracts\Translation\Loader;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Mail\MailManager;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;

use function Livewire\on;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Add-ons (docs/ADDONS.md): found in addons/ and storage/app/addons/, each registers its own provider.
        $this->app->singleton(Hooks::class);
        $this->app->singleton(AddonManager::class);
        $this->app->make(AddonManager::class)->boot();

        $this->app->singleton(SettingsRepository::class);
        $this->app->singleton(AuditLogger::class);
        // The owner's own words for the shop (Settings → Shop words).
        $this->app->extend('translation.loader', fn (Loader $files) => new ShopWords($files));
        $this->app->singleton(AccessManager::class);
        $this->app->singleton(UsageMeter::class);
        // One cart instance per request (memoises the cart lookup).
        $this->app->scoped(CartService::class);
        $this->app->scoped(LandingOffers::class);
        $this->app->scoped(OrderQuestions::class);

        // Shop address, admin address, language and email from the admin panel.
        // "booting" runs before every provider's boot(), so Fortify's routes see the admin address too.
        $this->app->booting(fn () => SiteSettings::apply($this->app));
    }

    public function boot(): void
    {
        // @addons('slot.name', [...]): views that add-ons place in core pages (App\Addons\Hooks::slot).
        Blade::directive('addons', fn (string $args) => "<?php echo app(\\App\\Addons\\Hooks::class)->render({$args}); ?>");

        // Public demo: the admin is view-only. Every admin action that is not on the
        // view-only list (PublicDemo::VIEW_ONLY_ACTIONS) is refused on the server.
        on('call', function ($component, string $method, $params, $context, $returnEarly) {
            if (PublicDemo::blocksCall($component, $method, is_array($params) ? $params : [])) {
                $component->dispatch('hs-toast', message: PublicDemo::MESSAGE, error: true);
                $returnEarly();
            }
        });

        // Super Admin passes every permission check (but policies may still
        // add business rules, e.g. "cannot delete yourself").
        // Deactivated staff (and demo accounts on a live shop) pass no check at all.
        Gate::before(function ($user, string $ability) {
            if ($user instanceof User && ! $user->maySignIn()) {
                return false;
            }

            return $user instanceof User && $user->hasRole(Role::SuperAdmin->value) ? true : null;
        });

        // Customers signed in on a phone: signed out everywhere counts there too.
        Sanctum::authenticateAccessTokensUsing(AppTokens::accepts(...));

        // Catch lazy-loading (N+1) and mass-assignment mistakes during development.
        Model::shouldBeStrict(! $this->app->isProduction());

        Password::defaults(fn () => $this->app->isProduction()
            ? Password::min(10)->letters()->numbers()->uncompromised()
            : Password::min(8));

        // Re-apply the admin language and the "still an active employee" check on
        // Livewire update requests made from admin pages (not only on full page loads).
        Livewire::addPersistentMiddleware([UseAdminLocale::class, EnsureStaffIsActive::class]);

        // The shop's own email accounts, with their sending limits (Settings → Email).
        $this->app->afterResolving('mail.manager', fn (MailManager $mail) => $mail->extend(MailAccounts::TRANSPORT,
            fn (array $config) => new LimitedTransport($mail->createSymfonyTransport(['transport' => 'smtp'] + $config), (string) $config['account'])));

        // Customer SMS notifications (queued).
        Event::listen(OrderPlaced::class, [QueueOrderSms::class, 'handle']);
        Event::listen(OrderStatusChanged::class, [QueueOrderSms::class, 'handle']);
        Event::listen(PaymentReceived::class, [QueueOrderSms::class, 'handle']);

        // Customer e-mails about their order (queued; off until the owner switches them on).
        foreach ([OrderPlaced::class, OrderStatusChanged::class, CustomerRequestAnswered::class] as $event) {
            Event::listen($event, [QueueOrderEmails::class, 'handle']);
        }

        // Admin → Resource usage: database time of every request, and what background jobs cost.
        DB::listen(fn (QueryExecuted $query) => app(UsageMeter::class)->query($query->time));
        if ($this->app->runningInConsole() && ! $this->app->runningUnitTests()) {
            Event::listen(JobProcessing::class, fn () => app(UsageMeter::class)->start());
            Event::listen(JobProcessed::class, fn () => app(UsageMeter::class)->record(Area::Background));
            Event::listen(JobExceptionOccurred::class, fn () => app(UsageMeter::class)->record(Area::Background, error: true));
        }

        // Staff alerts in the shop's Telegram group (queued).
        foreach ([OrderPlaced::class, OrderStatusChanged::class, PaymentReceived::class] as $event) {
            Event::listen($event, [QueueTelegramAlerts::class, 'handle']);
        }

        // Send orders to the order management system (EcomDrive), if connected.
        foreach ([OrderPlaced::class, OrderStatusChanged::class, PaymentReceived::class] as $event) {
            Event::listen($event, [QueueOrderSync::class, 'handle']);
        }

        // Fraud rules: block a number once it has too many returned orders (off by default).
        // Products sent online: paid means delivered.
        Event::listen(OrderPlaced::class, [DigitalGoods::class, 'handle']);
        Event::listen(PaymentReceived::class, [DigitalGoods::class, 'handle']);

        Event::listen(OrderStatusChanged::class, [AutoBlockReturners::class, 'handle']);
        Event::listen(OrderStatusChanged::class, [CloseCustomerRequests::class, 'handle']);

        // Server-side conversion tracking (Purchase / Refund).
        foreach ([OrderPlaced::class, OrderStatusChanged::class, PaymentReceived::class, RefundIssued::class] as $event) {
            Event::listen($event, [TrackConversions::class, 'handle']);
        }

        // The staff password-reset email always links to the shop's saved address,
        // never to whatever Host name the request carried.
        ResetPassword::createUrlUsing(fn ($user, string $token) => CanonicalUrl::during(
            fn () => url(route('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()], false))
        ));

        Event::listen(Login::class, function (Login $event): void {
            if ($event->user instanceof User) {
                $event->user->forceFill([
                    'last_login_at' => now(),
                    'last_login_ip' => request()->ip(),
                ])->saveQuietly();
            }
        });
    }
}
