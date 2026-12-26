<?php

namespace App\Domain\Fraud;

use App\Domain\Fraud\Models\OtpCode;
use App\Domain\Messaging\SmsService;
use App\Domain\Settings\AppMode;
use App\Domain\Support\Phone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/**
 * One-time codes sent by SMS. Codes are stored hashed, expire after 5
 * minutes, allow 5 wrong guesses, and sending is rate-limited per phone and IP.
 */
class OtpService
{
    public const TTL_MINUTES = 5;

    public const MAX_ATTEMPTS = 5;

    public function __construct(private SmsService $sms) {}

    /**
     * Send a code. Returns the plain code ONLY in demo mode (so the demo can
     * show it on screen); null otherwise.
     *
     * @throws OtpException
     */
    public function send(string $phone, string $purpose): ?string
    {
        $phone = Phone::normalize($phone) ?? throw new OtpException(__('Please enter a valid mobile number.'));

        foreach (['otp-phone:'.$phone => OtpLimits::PER_PHONE_10_MIN, 'otp-ip:'.request()->ip() => OtpLimits::get('per_ip_hour')] as $key => $max) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                throw new OtpException(__('Too many codes requested. Please try again in :minutes minutes.', ['minutes' => max(1, (int) ceil(RateLimiter::availableIn($key) / 60))]));
            }
        }
        if (OtpLimits::sentTodayTo($phone) >= OtpLimits::get('per_phone_day')) {
            throw new OtpException(__('Too many codes were sent to this number today. Please try again tomorrow.'));
        }
        if (OtpLimits::shopLimitReached($purpose)) {
            Log::warning('Daily SMS code limit reached', ['purpose' => $purpose]);
            throw new OtpException(in_array($purpose, OtpLimits::SIGN_IN_PURPOSES, true)
                ? __('Codes cannot be sent right now. Please try again later or sign in with your password.')
                : __('We cannot send verification codes right now. Please call us to order.'));
        }
        if (! $this->sms->canSendCodes()) {
            throw new OtpException(__('We cannot send verification codes right now. Please call us to order.'));
        }

        // Counted and compared in one step, so requests sent at the same moment cannot all slip through.
        if (RateLimiter::hit('otp-phone:'.$phone, 600) > OtpLimits::PER_PHONE_10_MIN
            || RateLimiter::hit('otp-ip:'.request()->ip(), 3600) > OtpLimits::get('per_ip_hour')) {
            throw new OtpException(__('Too many codes requested. Please try again in :minutes minutes.', ['minutes' => 10]));
        }

        $code = (string) random_int(100000, 999999);
        OtpCode::query()->where('phone', $phone)->where('purpose', $purpose)->whereNull('consumed_at')->update(['consumed_at' => now()]);
        (new OtpCode)->forceFill([
            'phone' => $phone,
            'purpose' => $purpose,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(self::TTL_MINUTES),
            'ip' => request()->ip(),
        ])->save();

        $shop = (string) settings('business.name', config('app.name'));
        // The format SMS companies in Bangladesh ask for OTP messages ("Your {Brand} OTP is XXXX"); other wording can be delayed or blocked.
        $text = fn (string $c) => 'Your '.$shop.' OTP is '.$c;
        if ($this->sms->send($phone, $text($code), 'otp', logBody: $text('••••••'))?->status === 'limited') {
            throw new OtpException(__('We cannot send verification codes right now. Please call us to order.')); // another code took the last place
        }

        // The code is shown on screen only on a demo shop that sends no real SMS.
        return AppMode::isDemo() && (string) settings('sms.driver', 'log') === 'log' ? $code : null;
    }

    /** @throws OtpException */
    public function verify(string $phone, string $code, string $purpose): void
    {
        $phone = Phone::normalize($phone) ?? throw new OtpException(__('Please enter a valid mobile number.'));

        // The row stays locked for the whole check, so parallel guesses queue up and
        // each one is counted. The error is thrown after the commit so the count is kept.
        $error = DB::transaction(function () use ($phone, $code, $purpose): ?string {
            $otp = OtpCode::query()->where('phone', $phone)->where('purpose', $purpose)
                ->whereNull('consumed_at')->latest('id')->lockForUpdate()->first();

            if (! $otp || $otp->expires_at->isPast()) {
                return __('This code has expired. Please request a new one.');
            }
            if ($otp->attempts >= self::MAX_ATTEMPTS) {
                return __('Too many wrong attempts. Please request a new code.');
            }
            if (! Hash::check(trim($code), $otp->code_hash)) {
                $otp->increment('attempts');

                return __('The code is not correct.');
            }

            $otp->forceFill(['consumed_at' => now()])->save();

            return null;
        });

        if ($error !== null) {
            throw new OtpException($error);
        }
    }
}
