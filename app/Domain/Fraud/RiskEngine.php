<?php

namespace App\Domain\Fraud;

use App\Domain\Customers\Models\Customer;
use App\Domain\Fraud\Models\BlocklistEntry;
use App\Domain\Fraud\Models\RiskAssessment;
use App\Domain\Fraud\Models\TrustedPhone;
use App\Domain\Messaging\SmsService;
use App\Domain\Orders\Models\Order;
use App\Domain\Payments\PaymentManager;
use App\Domain\Support\Money;

/**
 * Checkout risk assessment for cash-on-delivery orders.
 *
 * Each signal adds or removes points (0–100). The score is mapped to an
 * action through configurable bands (Admin → Fraud rules). Rules:
 *  - missing or unavailable courier data never rejects a customer; it adds a
 *    small configurable "fallback" score only for customers we know nothing about,
 *  - actions that need online payment fall back to OTP (or a confirmation
 *    call) while no online payment gateway is enabled,
 *  - blocklisted numbers/IPs go to manual review (the order is kept on hold),
 *  - numbers staff marked as trusted (Fraud check page) are allowed straight away.
 */
class RiskEngine
{
    /** A preview (checkout, while the shopper types) saves no assessment row. */
    private bool $preview = false;

    public function __construct(private CourierHistoryService $courier, private SmsService $sms) {}

    /**
     * The same check as assess(), without saving it: used by checkout to tell a shopper
     * early that cash on delivery is not available for their number.
     */
    public function preview(string $phone, int $subtotal, ?string $ip = null): RiskResult
    {
        $this->preview = true;
        try {
            return $this->assess($phone, $subtotal, $ip);
        } finally {
            $this->preview = false;
        }
    }

    /** The payment-first action the "no cash on delivery below X%" rule asks for. */
    public static function noCodAction(): RiskDecision
    {
        $action = RiskDecision::tryFrom((string) self::setting('no_cod_action'));

        return $action?->needsPayment() ? $action : RiskDecision::AdvanceDelivery;
    }

    /** All tunable values with their defaults (overridden by settings "fraud.*"). */
    public static function defaults(): array
    {
        return [
            'enabled' => true,
            'new_customer_score' => 10,
            'own_poor_score' => 40,          // own success rate < 50%
            'own_weak_score' => 25,          // own success rate < 70%
            'own_good_bonus' => 20,          // ≥ 90% and ≥ 2 delivered
            'courier_poor_score' => 35,
            'courier_weak_score' => 20,
            'courier_good_bonus' => 15,
            'courier_reports_score' => 15,
            'fallback_score' => 15,          // courier API down + unknown customer
            'velocity_phone_orders' => 3,    // orders from same phone in 24h
            'velocity_ip_orders' => 15,      // orders from same IP in 1h (high: carrier NAT shares IPs)
            'velocity_score' => 25,
            'high_value_amount' => 500000,   // poisha (৳5,000)
            'high_value_score' => 10,
            'verified_bonus' => 10,
            'bands' => [
                ['min' => 0, 'action' => 'allow'],
                ['min' => 30, 'action' => 'confirm_call'],
                ['min' => 45, 'action' => 'otp'],
                ['min' => 60, 'action' => 'advance_delivery'],
                ['min' => 80, 'action' => 'manual_review'],
            ],
            'partial_payment_percent' => 20,
            // No cash on delivery when the phone's delivery success (our records or a courier's)
            // is below this percentage: the shopper must pay first (0 = off).
            'no_cod_below' => 0,
            'no_cod_action' => 'advance_delivery', // advance_delivery | partial_payment | full_payment
        ];
    }

    public static function setting(string $key): mixed
    {
        return settings('fraud.'.$key, self::defaults()[$key] ?? null);
    }

    public function assess(string $phone, int $subtotal, ?string $ip = null, ?int $checkoutSessionId = null): RiskResult
    {
        if (! self::setting('enabled')) {
            return new RiskResult(0, RiskDecision::Allow, ['Fraud checks are turned off.'], []);
        }

        $score = 0;
        $reasons = [];
        $signals = [];
        $add = function (int $points, string $reason) use (&$score, &$reasons) {
            $score += $points;
            $reasons[] = ($points >= 0 ? '+' : '').$points.': '.$reason;
        };

        // 1. Blocklist
        $blocked = BlocklistEntry::query()->current()
            ->where(fn ($q) => $q->where(fn ($q) => $q->where('type', 'phone')->where('value', $phone))
                ->when($ip, fn ($q) => $q->orWhere(fn ($q) => $q->where('type', 'ip')->where('value', $ip))))
            ->first();
        if ($blocked) {
            $signals['blocklist'] = ['type' => $blocked->type, 'reason' => $blocked->reason];

            return $this->record($phone, 100, RiskDecision::ManualReview, ['Blocklisted '.$blocked->type.': '.$blocked->reason], $signals, $ip, $checkoutSessionId);
        }

        // 1b. A number staff marked as trusted (Fraud check → Mark as trusted) skips the
        // delivery-history scoring, but the repeat-order limits below still apply, so a
        // trusted number that suddenly places many orders is still caught.
        $trusted = TrustedPhone::query()->where('phone', $phone)->first();
        if ($trusted) {
            $signals['trusted'] = ['user_id' => $trusted->user_id, 'since' => $trusted->created_at?->toDateString()];
            $reasons[] = 'Marked as trusted by staff'.($trusted->note ? ': '.$trusted->note : '');

            return $this->finish($phone, $subtotal, $ip, $checkoutSessionId, $score, $reasons, $signals, $add, withValue: false);
        }

        // 2. Our own history with this phone
        $customer = Customer::query()->where('phone', $phone)->first();
        $finished = $customer ? $customer->delivered_count + $customer->returned_count : 0;
        $signals['own'] = $customer ? $customer->only(['orders_count', 'delivered_count', 'returned_count', 'cancelled_count']) : null;
        if ($finished > 0) {
            $rate = (int) round($customer->delivered_count * 100 / $finished);
            $signals['lowest_success'] = $rate;
            match (true) {
                $rate < 50 => $add((int) self::setting('own_poor_score'), "Our records: only {$rate}% of past orders delivered"),
                $rate < 70 => $add((int) self::setting('own_weak_score'), "Our records: {$rate}% of past orders delivered"),
                $rate >= 90 && $customer->delivered_count >= 2 => $add(-(int) self::setting('own_good_bonus'), "Our records: reliable customer ({$customer->delivered_count} delivered)"),
                default => null,
            };
        }
        if ($customer?->phone_verified_at) {
            $add(-(int) self::setting('verified_bonus'), 'Phone number verified before');
        }

        // 3. Courier history (sources the owner switched on, cached)
        $courier = $this->courier->lookup($phone);
        $signals['courier'] = array_map(fn (CourierRecord $r) => ['total' => $r->total, 'delivered' => $r->delivered, 'ratio_bp' => $r->successRatioBp, 'reports' => $r->fraudReports, 'level' => $r->level], $courier['records']);
        $signals['courier_unavailable'] = $courier['unavailable'];
        $courierKnown = false;
        foreach ($courier['records'] as $provider => $record) {
            if (! $record->hasHistory()) {
                continue;
            }
            $courierKnown = true;
            $name = CourierHistoryService::NAMES[$provider] ?? ucfirst($provider);
            $pct = $record->successRatioBp !== null ? intdiv($record->successRatioBp, 100) : null;
            if ($pct !== null) {
                $signals['lowest_success'] = min($signals['lowest_success'] ?? 100, $pct);
                match (true) {
                    $pct < 50 => $add((int) self::setting('courier_poor_score'), $name.": {$pct}% delivered"),
                    $pct < 70 => $add((int) self::setting('courier_weak_score'), $name.": {$pct}% delivered"),
                    $pct >= 90 && ($record->total ?? 3) >= 3 => $add(-(int) self::setting('courier_good_bonus'), $name.": {$pct}% delivered"),
                    default => null,
                };
            }
            if ($pct === null && $record->level === 'bad') {
                $add((int) self::setting('courier_poor_score'), $name.': '.($record->label ?? 'marked as a risky customer'));
            }
            if (($record->fraudReports ?? 0) > 0) {
                $add((int) self::setting('courier_reports_score'), $name.": {$record->fraudReports} fraud report(s) from other merchants");
            }
        }

        // 4. Unknown customer
        if ($finished === 0 && ! $courierKnown) {
            $add((int) self::setting('new_customer_score'), 'New customer with no delivery history');
            if ($courier['unavailable'] !== []) {
                $add((int) self::setting('fallback_score'), 'Courier check unavailable ('.implode(', ', array_map(fn ($k) => CourierHistoryService::NAMES[$k] ?? $k, $courier['unavailable'])).') — fallback rule');
            }
        }

        return $this->finish($phone, $subtotal, $ip, $checkoutSessionId, $score, $reasons, $signals, $add);
    }

    /**
     * Repeat-order (velocity) and order-value rules, then the final decision.
     *
     * @param  list<string>  $reasons
     * @param  array<string, mixed>  $signals
     */
    private function finish(string $phone, int $subtotal, ?string $ip, ?int $checkoutSessionId, int &$score, array &$reasons, array $signals, callable $add, bool $withValue = true): RiskResult
    {
        // 5. Velocity
        $phoneOrders = Order::query()->where('shipping_phone', $phone)->where('placed_at', '>=', now()->subDay())->count();
        $ipOrders = $ip ? Order::query()->where('tracking_context->ip', $ip)->where('placed_at', '>=', now()->subHour())->count() : 0;
        $signals['velocity'] = ['phone_24h' => $phoneOrders, 'ip_1h' => $ipOrders];
        if ($phoneOrders >= (int) self::setting('velocity_phone_orders')) {
            $add((int) self::setting('velocity_score'), "{$phoneOrders} orders from this phone in 24 hours");
        }
        if ($ipOrders >= (int) self::setting('velocity_ip_orders')) {
            $add((int) self::setting('velocity_score'), "{$ipOrders} orders from this internet connection in 1 hour");
        }

        // 6. Order value
        if ($withValue && $subtotal >= (int) self::setting('high_value_amount')) {
            $add((int) self::setting('high_value_score'), 'High-value order ('.Money::format($subtotal).')');
        }

        $score = max(0, min(100, $score));
        $decision = $this->decisionFor($score);

        // 7. No cash on delivery below the owner's success rate: the shopper pays first.
        $below = (int) self::setting('no_cod_below');
        $lowest = $signals['lowest_success'] ?? null;
        if ($below > 0 && is_int($lowest) && $lowest < $below && $decision !== RiskDecision::ManualReview
            && $decision->strictness() < self::noCodAction()->strictness()) {
            $decision = self::noCodAction();
            $reasons[] = "Delivery success {$lowest}% is below {$below}%: no cash on delivery, pay first";
        }
        [$decision, $reasons] = $this->applyFallbacks($decision, $reasons);

        return $this->record($phone, $score, $decision, $reasons, $signals, $ip, $checkoutSessionId);
    }

    public function decisionFor(int $score): RiskDecision
    {
        $bands = collect((array) self::setting('bands'))->sortBy('min')->values();
        $action = 'allow';
        foreach ($bands as $band) {
            if ($score >= (int) $band['min']) {
                $action = (string) $band['action'];
            }
        }

        return RiskDecision::tryFrom($action) ?? RiskDecision::Allow;
    }

    /**
     * @param  list<string>  $reasons
     * @return array{0: RiskDecision, 1: list<string>}
     */
    private function applyFallbacks(RiskDecision $decision, array $reasons): array
    {
        if ($decision->needsPayment() && ! self::onlinePaymentAvailable()) {
            $decision = RiskDecision::Otp;
            $reasons[] = 'Online payment is not set up, so SMS verification is used instead of advance payment';
        }
        if ($decision->needsOtp() && ! $this->sms->isAvailable()) {
            $decision = RiskDecision::ConfirmCall;
            $reasons[] = 'SMS is not set up, so a confirmation call is used instead of a code';
        } elseif ($decision->needsOtp() && OtpLimits::shopLimitReached('checkout')) {
            $decision = RiskDecision::ConfirmCall;
            $reasons[] = "Today's SMS code limit is used up, so a confirmation call is used instead of a code";
        } elseif ($decision->needsOtp() && ! $this->sms->canSendCodes()) {
            $decision = RiskDecision::ConfirmCall;
            $reasons[] = 'The SMS sending limit is used up, so a confirmation call is used instead of a code';
        }

        return [$decision, $reasons];
    }

    /** True when at least one advance-payment method (gateway or manual Send Money) is enabled. */
    public static function onlinePaymentAvailable(): bool
    {
        return app(PaymentManager::class)->hasAdvanceMethod();
    }

    private function record(string $phone, int $score, RiskDecision $decision, array $reasons, array $signals, ?string $ip, ?int $checkoutSessionId): RiskResult
    {
        if ($this->preview) {
            return new RiskResult($score, $decision, $reasons, $signals);
        }
        $assessment = (new RiskAssessment)->forceFill([
            'phone' => $phone, 'checkout_session_id' => $checkoutSessionId, 'score' => $score,
            'decision' => $decision->value, 'reasons' => $reasons, 'signals' => $signals, 'ip' => $ip,
        ]);
        $assessment->save();

        return new RiskResult($score, $decision, $reasons, $signals, $assessment->id);
    }
}
