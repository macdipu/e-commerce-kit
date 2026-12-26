<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\CustomerApi\ApiRefusal;
use App\Domain\CustomerApi\AppTokens;
use App\Domain\CustomerApi\Present;
use App\Domain\Customers\CustomerAccounts;
use App\Domain\Customers\CustomerSecurity;
use App\Domain\Customers\Models\Customer;
use App\Domain\Fraud\OtpException;
use App\Domain\Fraud\OtpService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

/** The signed-in customer's own account. The rules live in CustomerSecurity, shared with the website. */
class AccountController extends Controller
{
    public function __construct(
        private CustomerAccounts $accounts,
        private CustomerSecurity $security,
        private AppTokens $tokens,
        private OtpService $otp,
    ) {}

    public function show(): JsonResponse
    {
        return response()->json(['customer' => Present::customer($this->me())]);
    }

    /** Name and email; what is not sent stays as it is. */
    public function update(Request $request): JsonResponse
    {
        $me = $this->me();
        $in = $request->validate(['name' => ['sometimes', 'nullable', 'string', 'max:120'], 'email' => ['sometimes', 'nullable', 'string', 'email', 'max:190']],
            attributes: ['name' => __('name'), 'email' => __('email')]);
        $email = mb_strtolower(trim((string) (array_key_exists('email', $in) ? $in['email'] : $me->email)));
        if ($email === '' && $me->password && ! $me->phone) {
            throw ValidationException::withMessages(['email' => __('You sign in with this email. Add a mobile number before removing it.')]);
        }
        if ($email !== '' && $this->security->emailTaken($email, $me)) {
            throw ValidationException::withMessages(['email' => __('Another account already uses this email.')]);
        }
        $this->security->updateProfile($me, (string) (array_key_exists('name', $in) ? $in['name'] : $me->name), $email);

        return $this->show();
    }

    /** An SMS code to prove it is them, for an account without a password (password() and close()). */
    public function sendCode(): JsonResponse
    {
        $phone = $this->me()->phone;
        if (! $phone) {
            throw new ApiRefusal(422, 'no_phone', __('We cannot confirm it is you right now. Please contact the shop.'));
        }
        try {
            $demoCode = $this->otp->send($phone, 'confirm');
        } catch (OtpException $e) {
            throw new ApiRefusal(429, 'code_not_sent', $e->getMessage());
        }

        return response()->json(array_filter(['message' => __('We sent a 6-digit code to :phone.', ['phone' => $phone]), 'demo_code' => $demoCode]));
    }

    /** Set or change the password. Every other phone and browser is signed out. */
    public function password(Request $request): JsonResponse
    {
        $me = $this->me();
        if (! $this->accounts->passwordEnabled()) {
            throw new ApiRefusal(403, 'sign_in_way_off', __('This way of signing in is switched off.'));
        }
        $in = $request->validate(['password' => ['required', 'string', 'min:8', 'max:100']], attributes: ['password' => __('new password')]);
        $this->prove($request, $me);
        $this->security->setPassword($me, $in['password']);
        $this->tokens->renew($this->token($me), $me);

        return response()->json(['message' => __('Your password is saved. Other devices were signed out.')]);
    }

    public function signOut(): JsonResponse
    {
        $this->token($this->me())->delete();

        return response()->json(['message' => __('You are signed out.')]);
    }

    public function signOutOthers(): JsonResponse
    {
        $me = $this->me();
        $this->security->signOutEverywhere($me);
        $this->tokens->renew($this->token($me), $me);

        return response()->json(['message' => __('You are signed out on every other device.')]);
    }

    /** Close the account. App stores ask for this inside the app. */
    public function close(Request $request): JsonResponse
    {
        $me = $this->me();
        $this->prove($request, $me);
        $this->security->close($me);

        return response()->json(['message' => __('Your account is closed. Thank you for shopping with us.')]);
    }

    // ---- helpers ---------------------------------------------------------------

    private function me(): Customer
    {
        return $this->accounts->current() ?? throw new ApiRefusal(401, 'signed_out', __('Please sign in.'));
    }

    private function token(Customer $me): PersonalAccessToken
    {
        return $me->currentAccessToken();
    }

    /** A phone left on a table is not enough: the current password, or a code sent to the account's number. */
    private function prove(Request $request, Customer $me): void
    {
        if ($me->password) {
            $in = $request->validate(['current_password' => ['required', 'string', 'max:100']], attributes: ['current_password' => __('password')]);
            $key = 'customer-proof:'.$me->id;
            if (RateLimiter::tooManyAttempts($key, 5)) {
                throw new ApiRefusal(429, 'too_many_attempts', __('Too many tries. Please wait :seconds seconds.', ['seconds' => RateLimiter::availableIn($key)]));
            }
            if (! Hash::check($in['current_password'], (string) $me->password)) {
                RateLimiter::hit($key, 900);
                throw ValidationException::withMessages(['current_password' => __('Your current password is not correct.')]);
            }
            RateLimiter::clear($key);

            return;
        }
        $in = $request->validate(['code' => ['required', 'digits:6']], attributes: ['code' => __('code')]);
        try {
            $this->otp->verify((string) $me->phone, (string) $in['code'], 'confirm');
        } catch (OtpException $e) {
            throw ValidationException::withMessages(['code' => $e->getMessage()]);
        }
    }
}
