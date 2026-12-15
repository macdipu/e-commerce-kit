<?php

namespace App\Domain\Customers;

use App\Domain\Cart\CartService;
use App\Domain\Customers\Models\Customer;
use App\Domain\Messaging\SmsService;
use App\Domain\Settings\SettingsRepository;
use App\Domain\Support\Phone;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

/**
 * Which ways shoppers may sign in (Admin → Settings → Customer sign-in) and who is signed in.
 *
 *  - SMS code: type the mobile number, get a code. No password; the account is made on first sign-in.
 *  - Password: create an account (the mobile number is confirmed once by SMS code, so nobody can
 *    claim someone else's number and see their orders), then sign in with mobile/email + password.
 *  - Google: the shop's own Google sign-in keys.
 */
class CustomerAccounts
{
    public function __construct(private SettingsRepository $settings, private SmsService $sms) {}

    public function guard(): StatefulGuard
    {
        return Auth::guard('customer');
    }

    public function current(): ?Customer
    {
        $customer = $this->guard()->user();

        return $customer instanceof Customer ? $customer : null;
    }

    /** Shoppers are always remembered: they stay signed in until they sign out. */
    public function signIn(Customer $customer): void
    {
        $this->guard()->login($customer, true);
        session()->regenerate();
        app(CustomerSecurity::class)->stamp($customer);
        // The cart filled before signing in now belongs to this shopper (admins can see it).
        app(CartService::class)->current()?->forceFill(['customer_id' => $customer->id])->save();
    }

    public function smsReady(): bool
    {
        return $this->sms->isAvailable();
    }

    public function codeEnabled(): bool
    {
        return (bool) $this->settings->get('accounts.sms_code', true) && $this->smsReady();
    }

    public function passwordEnabled(): bool
    {
        return (bool) $this->settings->get('accounts.password', true);
    }

    /** New password accounts and password resets confirm the mobile number by SMS code. */
    public function canCreatePasswordAccounts(): bool
    {
        return $this->passwordEnabled() && $this->smsReady();
    }

    public function googleEnabled(): bool
    {
        return (bool) $this->settings->get('accounts.google', false)
            && filled($this->settings->get('accounts.google_client_id'))
            && filled($this->settings->get('accounts.google_client_secret'));
    }

    public function anyEnabled(): bool
    {
        return $this->codeEnabled() || $this->passwordEnabled() || $this->googleEnabled();
    }

    /** Socialite reads its keys from config; they live in encrypted settings. */
    public function configureGoogle(): void
    {
        config(['services.google' => [
            'client_id' => (string) $this->settings->get('accounts.google_client_id'),
            'client_secret' => (string) $this->settings->get('accounts.google_client_secret'),
            'redirect' => route('account.google.callback'),
        ]]);
    }

    /**
     * The password account these details open, or null. By mobile number, or by email; if two
     * old records share an email, the password decides which one it is.
     */
    public function attempt(string $login, string $password): ?Customer
    {
        $login = trim($login);
        $phone = Phone::normalize($login);

        return Customer::query()->whereNotNull('password')
            ->when($phone, fn ($q) => $q->where('phone', $phone), fn ($q) => $q->where('email', mb_strtolower($login)))
            ->orderBy('id')->limit(5)->get()
            ->first(fn (Customer $c) => Hash::check($password, (string) $c->password));
    }
}
