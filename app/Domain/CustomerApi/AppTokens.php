<?php

namespace App\Domain\CustomerApi;

use App\Domain\Cart\CartService;
use App\Domain\Customers\CustomerSecurity;
use App\Domain\Customers\Models\Customer;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Sign-in tokens of a mobile app. A token belongs to one customer and one device. It stops working when it is
 * signed out, after TOKEN_DAYS, and whenever the account signs out everywhere (new password, new number,
 * "sign out other devices", staff): the same rule as signed-in browsers (CustomerSecurity).
 */
class AppTokens
{
    /** As long as a browser stays signed in (config auth.guards.customer.remember). */
    public const TOKEN_DAYS = 400;

    /** Phones signed in to one account; the one unused for longest is signed out. */
    public const MAX_DEVICES = 20;

    public function __construct(private CustomerSecurity $security, private CartService $cart) {}

    /** The plain token: shown once, only its hash is saved. */
    public function issue(Customer $customer, ?string $device): string
    {
        if (! $customer->getRememberToken()) {
            // Without one, signing in on the website later would make one and sign this phone out.
            $customer->setRememberToken(Str::random(60));
            $customer->save();
        }
        $new = $customer->createToken(Str::limit(trim((string) $device), 100, '') ?: 'Mobile app', ['*'], now()->addDays(self::TOKEN_DAYS));
        $this->renew($new->accessToken, $customer);

        $keep = $customer->tokens()->orderByRaw('COALESCE(last_used_at, created_at) DESC')->orderByDesc('id')->limit(self::MAX_DEVICES)->pluck('id');
        $customer->tokens()->whereNotIn('id', $keep)->delete();

        // The cart filled before signing in now belongs to this customer.
        $this->cart->current()?->forceFill(['customer_id' => $customer->id])->save();

        return $new->plainTextToken;
    }

    /** After a change that signed out every device: this phone stays signed in. */
    public function renew(PersonalAccessToken $token, Customer $customer): void
    {
        $token->forceFill(['auth_version' => $this->security->fingerprint($customer)])->save();
    }

    /** Asked by Sanctum for every request with a token. */
    public static function accepts(PersonalAccessToken $token, bool $isValid): bool
    {
        $customer = $isValid ? $token->tokenable : null;

        return $customer instanceof Customer
            && hash_equals(app(CustomerSecurity::class)->fingerprint($customer), (string) $token->getAttribute('auth_version'));
    }
}
