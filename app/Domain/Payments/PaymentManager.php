<?php

namespace App\Domain\Payments;

use App\Domain\Payments\Gateways\AamarPayGateway;
use App\Domain\Payments\Gateways\BkashGateway;
use App\Domain\Payments\Gateways\ManualGateway;
use App\Domain\Payments\Gateways\MockGateway;
use App\Domain\Payments\Gateways\PaymentException;
use App\Domain\Payments\Gateways\PaymentGateway;
use App\Domain\Payments\Gateways\SslCommerzGateway;
use App\Domain\Settings\AppMode;
use App\Domain\Support\Money;

/** Builds payment gateways from settings (Admin → Payments, or .env). */
class PaymentManager
{
    /** @return array<string, PaymentGateway> */
    public function drivers(): array
    {
        $drivers = [
            'bkash' => new BkashGateway([
                'base_url' => settings('payments.bkash_base_url', BkashGateway::SANDBOX),
                'username' => settings('payments.bkash_username'),
                'password' => settings('payments.bkash_password'),
                'app_key' => settings('payments.bkash_app_key'),
                'app_secret' => settings('payments.bkash_app_secret'),
            ]),
            'sslcommerz' => new SslCommerzGateway([
                'store_id' => settings('payments.sslcommerz_store_id'),
                'store_password' => settings('payments.sslcommerz_store_password'),
                'sandbox' => (bool) settings('payments.sslcommerz_sandbox', true),
            ]),
            'aamarpay' => new AamarPayGateway([
                'store_id' => settings('payments.aamarpay_store_id'),
                'signature_key' => settings('payments.aamarpay_signature_key'),
                'sandbox' => (bool) settings('payments.aamarpay_sandbox', true),
            ]),
            'manual' => new ManualGateway,
        ];

        if (AppMode::isDemo()) {
            $drivers = ['mock' => new MockGateway] + $drivers;
        }

        return $drivers;
    }

    public function driver(string $key): PaymentGateway
    {
        return $this->drivers()[$key] ?? throw new PaymentException('Unknown payment method.');
    }

    /** Gateways the shop has switched on AND configured, in display order. @return array<string, PaymentGateway> */
    public function enabled(): array
    {
        return array_filter($this->drivers(), fn (PaymentGateway $g, string $key) => $g->isConfigured() && self::takesShopCurrency($g)
            && (bool) settings('payments.'.$key.'_enabled', $key === 'mock'), ARRAY_FILTER_USE_BOTH);
    }

    /** bKash and the other Bangladeshi gateways only take taka: charging $20 as ৳20 must never happen. */
    public static function takesShopCurrency(PaymentGateway $gateway): bool
    {
        return $gateway->currencies() === [] || in_array(Money::currency(), $gateway->currencies(), true);
    }

    public function codEnabled(): bool
    {
        return (bool) settings('payments.cod_enabled', true);
    }

    /** Is there any way to take money in advance (used by the fraud engine)? */
    public function hasAdvanceMethod(): bool
    {
        return $this->enabled() !== [];
    }
}
