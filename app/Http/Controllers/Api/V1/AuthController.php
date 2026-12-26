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
use App\Domain\Support\Phone;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Signing in from an app: by SMS code or password, as the owner allows in Settings → Customer sign-in. The same rules
 * and the same counters as the website, so trying there and here together gives nobody extra guesses.
 * Every way ends in a token for the Authorization header.
 */
class AuthController extends Controller
{
    private const DEVICE = ['nullable', 'string', 'max:100'];

    public function __construct(private CustomerAccounts $accounts, private OtpService $otp, private AppTokens $tokens) {}

    public function sendCode(Request $request): JsonResponse
    {
        $this->allow($this->accounts->codeEnabled());

        return $this->send($this->phone($request), 'account');
    }

    public function verifyCode(Request $request): JsonResponse
    {
        $this->allow($this->accounts->codeEnabled());
        $phone = $this->phone($request);
        $this->check($request, $phone, 'account');
        $customer = Customer::query()->firstOrCreate(['phone' => $phone]);
        $customer->forceFill(['phone_verified_at' => now()])->save();

        return $this->signedIn($customer, $request);
    }

    public function password(Request $request): JsonResponse
    {
        $this->allow($this->accounts->passwordEnabled());
        $in = $request->validate(['login' => ['required', 'string', 'max:190'], 'password' => ['required', 'string', 'max:100'], 'device' => self::DEVICE],
            attributes: ['login' => __('mobile number or email'), 'password' => __('password')]);

        // The website's own counters (App\Livewire\Storefront\Account).
        $key = 'customer-login:'.sha1(Phone::normalize($in['login']) ?? mb_strtolower(trim($in['login'])));
        $ipKey = 'customer-login-ip:'.$request->ip();
        foreach ([[$key, 8], [$ipKey, 30]] as [$limiter, $max]) {
            if (RateLimiter::tooManyAttempts($limiter, $max)) {
                throw new ApiRefusal(429, 'too_many_attempts', __('Too many tries. Please wait :seconds seconds.', ['seconds' => RateLimiter::availableIn($limiter)]));
            }
        }
        $customer = $this->accounts->attempt($in['login'], $in['password']);
        if (! $customer) {
            RateLimiter::hit($key, 900);
            RateLimiter::hit($ipKey, 600);
            throw ValidationException::withMessages(['login' => __('The mobile number/email or password is not correct.')]);
        }
        RateLimiter::clear($key);

        return $this->signedIn($customer, $request);
    }

    /** New password account, step 1: the number is confirmed by SMS code first, so nobody claims someone else's. */
    public function register(Request $request): JsonResponse
    {
        return $this->send($this->registration($request)['phone'], 'register');
    }

    /** Step 2: the same details again, with the code. Earlier orders with this number belong to the account. */
    public function verifyRegister(Request $request): JsonResponse
    {
        $in = $this->registration($request);
        $this->check($request, $in['phone'], 'register');

        $customer = Customer::query()->firstOrNew(['phone' => $in['phone']]);
        $customer->name = $customer->name ?: trim($in['name']);
        if ($in['email'] !== '' && ! $customer->email) {
            $customer->email = $in['email'];
        }
        $customer->forceFill(['password' => $in['password'], 'phone_verified_at' => now()])->save();

        return $this->signedIn($customer, $request, 201);
    }

    public function forgot(Request $request): JsonResponse
    {
        $this->allow($this->accounts->canCreatePasswordAccounts());

        return $this->send($this->phone($request), 'reset');
    }

    /** A new password signs out every other phone and browser. */
    public function reset(Request $request): JsonResponse
    {
        $this->allow($this->accounts->canCreatePasswordAccounts());
        $phone = $this->phone($request);
        $in = $request->validate(['password' => ['required', 'string', 'min:8', 'max:100']], attributes: ['password' => __('new password')]);
        $this->check($request, $phone, 'reset');

        $customer = Customer::query()->firstOrNew(['phone' => $phone]);
        $customer->forceFill(['phone_verified_at' => now()]);
        app(CustomerSecurity::class)->setPassword($customer, $in['password']);

        return $this->signedIn($customer, $request);
    }

    // ---- helpers ---------------------------------------------------------------

    private function allow(bool $on): void
    {
        if (! $on) {
            throw new ApiRefusal(403, 'sign_in_way_off', __('This way of signing in is switched off.'));
        }
    }

    private function phone(Request $request): string
    {
        $request->validate(['phone' => ['required', 'string', 'max:20'], 'device' => self::DEVICE], attributes: ['phone' => __('mobile number')]);

        return Phone::normalize($request->input('phone')) ?? throw ValidationException::withMessages(['phone' => __('Please enter a valid mobile number.')]);
    }

    private function send(string $phone, string $purpose): JsonResponse
    {
        try {
            $demoCode = $this->otp->send($phone, $purpose);
        } catch (OtpException $e) {
            throw new ApiRefusal(429, 'code_not_sent', $e->getMessage());
        }

        return response()->json(array_filter(['message' => __('We sent a 6-digit code to :phone.', ['phone' => $phone]), 'demo_code' => $demoCode]));
    }

    private function check(Request $request, string $phone, string $purpose): void
    {
        $in = $request->validate(['code' => ['required', 'digits:6']], attributes: ['code' => __('code')]);
        try {
            $this->otp->verify($phone, (string) $in['code'], $purpose);
        } catch (OtpException $e) {
            throw ValidationException::withMessages(['code' => $e->getMessage()]);
        }
    }

    /** @return array{name: string, phone: string, email: string, password: string} */
    private function registration(Request $request): array
    {
        $this->allow($this->accounts->canCreatePasswordAccounts());
        $phone = $this->phone($request);
        $in = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['nullable', 'string', 'email', 'max:190'],
            'password' => ['required', 'string', 'min:8', 'max:100'],
        ], attributes: ['name' => __('name'), 'email' => __('email'), 'password' => __('password')]);
        $email = mb_strtolower(trim((string) ($in['email'] ?? '')));

        $owner = Customer::query()->where('phone', $phone)->first();
        if ($owner && ($owner->password || $owner->google_id)) {
            throw ValidationException::withMessages(['phone' => __('This number already has an account. Please sign in.')]);
        }
        if ($email !== '' && app(CustomerSecurity::class)->emailTaken($email, $owner)) {
            throw ValidationException::withMessages(['email' => __('This email already has an account. Please sign in.')]);
        }

        return ['name' => $in['name'], 'phone' => $phone, 'email' => $email, 'password' => $in['password']];
    }

    private function signedIn(Customer $customer, Request $request, int $status = 200): JsonResponse
    {
        $customer->refresh();
        $token = $this->tokens->issue($customer, $request->input('device'));

        return response()->json(['token' => $token, 'customer' => Present::customer($customer)], $status);
    }
}
