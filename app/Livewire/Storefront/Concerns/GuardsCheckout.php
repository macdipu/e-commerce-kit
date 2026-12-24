<?php

namespace App\Livewire\Storefront\Concerns;

use App\Domain\Fraud\OtpException;
use App\Domain\Fraud\OtpService;
use App\Domain\Fraud\RiskDecision;
use App\Domain\Fraud\RiskEngine;
use App\Domain\Fraud\RiskResult;
use App\Domain\Payments\PaymentManager;
use App\Domain\Support\Phone;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;

/**
 * Shared fraud step for the checkout and landing-page order forms.
 *
 * Usage in placeOrder():
 *   $risk = $this->guardCheckout($phone, $subtotal);
 *   if (! $risk) return;   // waiting for the customer's SMS code
 *
 * The component implements retryPlaceOrder(), called after verifyOtp() succeeds.
 */
trait GuardsCheckout
{
    public bool $otpRequired = false;

    public string $otpCode = '';

    public ?string $otpMessage = null;

    /** Shown on screen in DEMO mode only, so the flow can be tried without SMS. */
    public ?string $otpDemoCode = null;

    /** The number the code step was opened for. */
    #[Locked]
    public ?string $otpPhone = null;

    /**
     * Set when the fraud check does not allow cash on delivery for this number
     * (a RiskDecision that needs payment: advance_delivery, partial_payment, full_payment).
     * Locked: only the server sets it; placing the order checks again anyway.
     */
    #[Locked]
    public ?string $codBlockedAction = null;

    /** The number the cash-on-delivery check above was made for. */
    #[Locked]
    public ?string $codCheckedPhone = null;

    /**
     * Check early (as soon as a full number is typed) whether this number may pay cash on
     * delivery, so the shopper sees it before pressing the button. Saves nothing.
     */
    protected function previewCod(int $subtotal): void
    {
        $phone = Phone::normalize($this->phone);
        if (! $phone) {
            $this->codBlockedAction = $this->codCheckedPhone = null;

            return;
        }
        if ($phone === $this->codCheckedPhone) {
            return;
        }
        $key = 'cod-preview:'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 20)) {
            return; // placing the order still checks
        }
        RateLimiter::hit($key, 60);

        $this->codCheckedPhone = $phone;
        $this->applyCodDecision(app(RiskEngine::class)->preview($phone, $subtotal, request()->ip()));
    }

    /** Remember the decision and move the shopper off cash on delivery when it is not allowed. */
    protected function applyCodDecision(RiskResult $risk): void
    {
        $this->codBlockedAction = $risk->decision->needsPayment() ? $risk->decision->value : null;
        if ($this->codBlockedAction !== null && property_exists($this, 'paymentMethod') && $this->paymentMethod === 'cod') {
            $this->paymentMethod = self::preferredGateway() ?? 'cod';
        }
    }

    /** bKash first when it is on, otherwise the first online method switched on. */
    protected static function preferredGateway(): ?string
    {
        $enabled = app(PaymentManager::class)->enabled();
        if (isset($enabled['bkash'])) {
            return 'bkash';
        }

        return array_key_first($enabled);
    }

    /** What the shopper pays first when cash on delivery is blocked (poisha), for the notice. */
    public static function payFirstAmount(?string $action, int $total, ?int $deliveryCharge): int
    {
        return match ($action) {
            'advance_delivery' => min($total, ($deliveryCharge ?? 0) ?: 10000),
            'partial_payment' => min($total, (int) (ceil($total * max(1, min(100, (int) RiskEngine::setting('partial_payment_percent'))) / 100 / 100) * 100)),
            default => $total,
        };
    }

    protected function guardCheckout(string $phone, int $subtotal): ?RiskResult
    {
        $phone = (string) Phone::normalize($phone);
        $risk = app(RiskEngine::class)->assess($phone, $subtotal, request()->ip());

        if ($risk->decision->needsOtp() && ! $this->phoneVerifiedThisSession($phone)) {
            $this->otpRequired = true;
            $this->otpPhone = $phone;
            if (! $this->otpDemoCode && $this->otpMessage === null) {
                $this->sendOtp();
            }

            return null;
        }

        return $risk;
    }

    public function sendOtp(): void
    {
        $this->otpMessage = null;
        try {
            $this->otpDemoCode = app(OtpService::class)->send($this->phone, 'checkout');
            $this->otpMessage = __('We sent a 6-digit code to :phone.', ['phone' => Phone::normalize($this->phone)]);
        } catch (OtpException $e) {
            $this->otpMessage = $e->getMessage();
        }
    }

    public function verifyOtp(): void
    {
        $this->validate(['otpCode' => ['required', 'digits:6']], [], ['otpCode' => __('code')]);

        try {
            app(OtpService::class)->verify($this->phone, $this->otpCode, 'checkout');
        } catch (OtpException $e) {
            $this->addError('otpCode', $e->getMessage());

            return;
        }

        session()->put('otp_verified.'.Phone::normalize($this->phone), now()->timestamp);
        $this->otpRequired = false;
        $this->otpCode = '';
        $this->otpDemoCode = null;
        $this->retryPlaceOrder();
    }

    /** Place the order again after the phone was verified. */
    abstract protected function retryPlaceOrder(): void;

    protected function phoneVerifiedThisSession(string $phone): bool
    {
        $at = session('otp_verified.'.$phone);

        return is_int($at) && $at >= now()->subHours(2)->timestamp;
    }

    protected function phoneWasVerified(string $phone): bool
    {
        return $this->phoneVerifiedThisSession((string) Phone::normalize($phone));
    }

    public function updatedPhoneForOtp(): void
    {
        // Changing the phone number restarts verification (and the cash-on-delivery check).
        if (Phone::normalize($this->phone) !== $this->codCheckedPhone) {
            $this->codBlockedAction = $this->codCheckedPhone = null;
        }
        // The phone box may send the same number again just after "Place order": keep the code step open then.
        if ($this->otpRequired && Phone::normalize($this->phone) === $this->otpPhone) {
            return;
        }
        $this->otpRequired = false;
        $this->otpPhone = null;
        $this->otpDemoCode = null;
        $this->otpMessage = null;
    }

    public static function decisionNeedsHold(?string $decision): bool
    {
        return $decision !== null && (RiskDecision::tryFrom($decision)?->holdsOrder() ?? false);
    }
}
