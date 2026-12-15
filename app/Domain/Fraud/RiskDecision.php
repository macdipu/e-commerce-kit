<?php

namespace App\Domain\Fraud;

/** What checkout should do for an order, from least to most strict. */
enum RiskDecision: string
{
    case Allow = 'allow';                       // normal cash on delivery
    case ConfirmCall = 'confirm_call';          // place order, but on hold until staff call
    case Otp = 'otp';                           // verify the phone by SMS code first
    case Account = 'account';                   // verified customer account (phone OTP) required
    case AdvanceDelivery = 'advance_delivery';  // pay the delivery charge online first
    case PartialPayment = 'partial_payment';    // pay a % of the total online first
    case FullPayment = 'full_payment';          // pay everything online first
    case ManualReview = 'manual_review';        // place order on hold for staff review

    public function label(): string
    {
        return match ($this) {
            self::Allow => 'Normal cash on delivery',
            self::ConfirmCall => 'Confirmation call',
            self::Otp => 'SMS code verification',
            self::Account => 'Verified customer account',
            self::AdvanceDelivery => 'Advance delivery charge',
            self::PartialPayment => 'Partial advance payment',
            self::FullPayment => 'Full advance payment',
            self::ManualReview => 'Manual review',
        };
    }

    public function needsOtp(): bool
    {
        return in_array($this, [self::Otp, self::Account], true);
    }

    public function needsPayment(): bool
    {
        return in_array($this, [self::AdvanceDelivery, self::PartialPayment, self::FullPayment], true);
    }

    /** Position from least (0) to most strict, following the order of the cases. */
    public function strictness(): int
    {
        return (int) array_search($this, self::cases(), true);
    }

    /** Orders that are placed but must wait for staff. */
    public function holdsOrder(): bool
    {
        return in_array($this, [self::ConfirmCall, self::ManualReview], true);
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Allow => 'bg-brand-50 text-brand-700',
            self::ConfirmCall, self::Otp, self::Account => 'bg-amber-50 text-amber-700',
            default => 'bg-red-50 text-red-700',
        };
    }
}
