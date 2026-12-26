<?php

namespace App\Domain\Customers;

use App\Domain\Customers\Models\Customer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * A shopper's sign-in details after signing in: mobile number, password, email, Google link,
 * signed-in devices and closing the account. Every change keeps at least one way back in and
 * never lets a number or email that belongs to someone else's account move here.
 *
 * Signed-in devices: each browser remembers a fingerprint of the account's sign-in token
 * (SESSION_KEY). Giving the account a new token signs every other browser out on its next visit
 * (KeepCustomerSignedIn checks it) and makes their "remember me" cookies useless.
 */
class CustomerSecurity
{
    public const SESSION_KEY = 'customer_auth_v';

    public function __construct(
        private CustomerAccounts $accounts,
        private CustomerMerger $merger,
        private AvatarService $avatars,
    ) {}

    // ---- Who owns what -------------------------------------------------------------------

    /** Why $phone cannot move onto $customer, or null when it can. */
    public function numberProblem(Customer $customer, string $phone): ?string
    {
        if ($customer->is_blocked) {
            return __('Your account cannot change its mobile number. Please contact the shop.');
        }
        if ($customer->phone === $phone) {
            return __('This is already your number.');
        }
        $owner = Customer::query()->where('phone', $phone)->first();
        if ($owner && ($owner->password || $owner->google_id)) {
            return __('This number already has its own account. Sign in with it instead, or ask the shop for help.');
        }

        return null;
    }

    /** True when another shopper's password account signs in with this email. */
    public function emailTaken(string $email, ?Customer $except = null): bool
    {
        return Customer::query()->where('email', mb_strtolower(trim($email)))->whereNotNull('password')
            ->when($except, fn ($q) => $q->whereKeyNot($except->id))->exists();
    }

    /** Can this shopper still get in without Google? */
    public function hasOtherWayIn(Customer $customer): bool
    {
        $byCode = $customer->phone && $customer->phone_verified_at && $this->accounts->codeEnabled();
        $byPassword = $customer->password && $this->accounts->passwordEnabled() && ($customer->phone || $customer->email);

        return (bool) ($byCode || $byPassword);
    }

    // ---- Changes -------------------------------------------------------------------------

    /**
     * Put a (confirmed) number on the account. A guest record that already uses the number
     * (earlier orders) is folded into this account. Signs out every other browser.
     *
     * @throws InvalidArgumentException when the number cannot move here
     */
    public function moveNumber(Customer $customer, string $phone, bool $confirmed): Customer
    {
        DB::transaction(function () use ($customer, $phone, $confirmed) {
            $me = Customer::query()->whereKey($customer->id)->lockForUpdate()->firstOrFail();
            if ($problem = $this->numberProblem($me, $phone)) {
                throw new InvalidArgumentException($problem);
            }
            $owner = Customer::query()->where('phone', $phone)->lockForUpdate()->first();
            if ($owner) {
                $this->merger->merge($owner, $me);
            }
            $me->phone = $phone;
            $me->phone_verified_at = $confirmed ? now() : null;
            $me->setRememberToken(Str::random(60));
            $me->save();
            $customer->setRawAttributes($me->getAttributes(), true);
        });

        return $customer;
    }

    public function setPassword(Customer $customer, string $password): void
    {
        $customer->password = $password;
        $customer->setRememberToken(Str::random(60));
        $customer->save();
    }

    public function updateProfile(Customer $customer, string $name, ?string $email): void
    {
        $customer->name = trim($name) !== '' ? trim($name) : null;
        $customer->email = $email !== null && trim($email) !== '' ? mb_strtolower(trim($email)) : null;
        $customer->save();
    }

    /** @throws InvalidArgumentException when Google is the only way in */
    public function disconnectGoogle(Customer $customer): void
    {
        if (! $customer->google_id) {
            return;
        }
        if (! $this->hasOtherWayIn($customer)) {
            throw new InvalidArgumentException(__('Add and confirm your mobile number first, or you could not sign in again.'));
        }
        $customer->google_id = null;
        $customer->save();
    }

    /**
     * Close the account. Orders stay with the shop (needed for deliveries, returns and accounts),
     * so a shopper with orders, or a blocked one, keeps an anonymous record with only the number;
     * a shopper without orders is removed completely. Signs out everywhere.
     */
    public function close(Customer $customer): void
    {
        // Sign out first: signing out saves a new sign-in token on the record, which must not
        // happen after the record is removed (it would be written back).
        $this->accounts->guard()->logout();

        DB::transaction(function () use ($customer) {
            $this->avatars->remove($customer);
            DB::table('customer_addresses')->where('customer_id', $customer->id)->delete();
            DB::table('wishlist_items')->where('customer_id', $customer->id)->delete();
            DB::table('product_alerts')->where('customer_id', $customer->id)->delete();
            $customer->tokens()->delete();
            DB::table('carts')->where('customer_id', $customer->id)->update(['customer_id' => null]);

            if ($customer->is_blocked || $customer->orders()->exists()) {
                $customer->forceFill([
                    'name' => null,
                    'email' => null,
                    'password' => null,
                    'google_id' => null,
                    'phone_verified_at' => null,
                ]);
                $customer->setRememberToken(Str::random(60));
                $customer->save();
            } else {
                $customer->delete();
            }
        });
        session()->forget(self::SESSION_KEY);
        session()->regenerate();
    }

    // ---- Signed-in devices ---------------------------------------------------------------

    /** Remember in this browser which sign-in token it belongs to. */
    public function stamp(Customer $customer): void
    {
        session()->put(self::SESSION_KEY, $this->fingerprint($customer));
    }

    /** Was this browser signed out from somewhere else (the account has a new token since)? */
    public function isStale(Customer $customer): bool
    {
        $seen = session()->get(self::SESSION_KEY);

        return is_string($seen) && ! hash_equals($this->fingerprint($customer), $seen);
    }

    /** Sign out every other browser; this one stays signed in. */
    public function signOutOthers(Customer $customer): void
    {
        $customer->setRememberToken(Str::random(60));
        $customer->save();
        $this->keepThisBrowser($customer);
    }

    /** After a change that gave the account a new token: keep the current browser signed in. */
    public function keepThisBrowser(Customer $customer): void
    {
        $this->accounts->guard()->login($customer, true);
        $this->stamp($customer);
    }

    /** Staff: sign the shopper out of every browser. */
    public function signOutEverywhere(Customer $customer): void
    {
        $customer->setRememberToken(Str::random(60));
        $customer->save();
    }

    /** Changes whenever the account is signed out everywhere. Also kept with the tokens of a mobile app (AppTokens). */
    public function fingerprint(Customer $customer): string
    {
        return hash_hmac('sha256', (string) $customer->getRememberToken().'|'.$customer->id, (string) config('app.key'));
    }
}
