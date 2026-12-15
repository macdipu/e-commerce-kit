<?php

namespace App\Http\Controllers\Storefront;

use App\Domain\Customers\CustomerAccounts;
use App\Domain\Customers\Models\Customer;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;
use Throwable;

/** "Continue with Google" for shoppers, using the shop's own Google keys (Settings → Customer sign-in). */
class GoogleSignInController extends Controller
{
    public function redirect(CustomerAccounts $accounts): SymfonyRedirect
    {
        abort_unless($accounts->googleEnabled(), 404);
        $accounts->configureGoogle();

        return Socialite::driver('google')->redirect(); // default scopes: openid, profile, email
    }

    public function callback(CustomerAccounts $accounts): RedirectResponse
    {
        abort_unless($accounts->googleEnabled(), 404);
        $accounts->configureGoogle();

        try {
            $google = Socialite::driver('google')->user();
        } catch (Throwable $e) {
            Log::info('Google sign-in failed', ['error' => $e->getMessage()]);

            return redirect()->route('account')->with('account_error', __('Google sign-in did not finish. Please try again.'));
        }

        $id = (string) $google->getId();
        abort_if($id === '', 400);
        $customer = Customer::query()->where('google_id', $id)->first();
        if (! $customer) {
            // A new shopper. Not matched to earlier orders by email (emails typed at checkout are not
            // confirmed); the mobile number is added and confirmed by SMS code on "My account".
            $customer = new Customer;
            $customer->google_id = $id;
            $customer->name = mb_substr((string) $google->getName(), 0, 120) ?: null;
            $customer->email = mb_strtolower((string) $google->getEmail()) ?: null;
            $customer->save();
        }
        $accounts->signIn($customer);

        return redirect()->intended(route('account'));
    }
}
