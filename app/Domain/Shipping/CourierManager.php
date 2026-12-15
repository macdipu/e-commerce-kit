<?php

namespace App\Domain\Shipping;

use App\Domain\Settings\AppMode;
use App\Domain\Shipping\Couriers\CarrybeeCourier;
use App\Domain\Shipping\Couriers\CourierException;
use App\Domain\Shipping\Couriers\CourierProvider;
use App\Domain\Shipping\Couriers\MockCourier;
use App\Domain\Shipping\Couriers\PathaoCourier;
use App\Domain\Shipping\Couriers\SteadfastCourier;

/** Builds courier drivers from settings (credentials from Settings → Couriers or .env). */
class CourierManager
{
    /** @return array<string, CourierProvider> every known courier, configured or not */
    public function drivers(): array
    {
        $drivers = [
            'steadfast' => new SteadfastCourier(
                settings('couriers.steadfast_api_key'),
                settings('couriers.steadfast_secret_key'),
                settings('couriers.steadfast_webhook_token'),
            ),
            'pathao' => new PathaoCourier([
                'client_id' => settings('couriers.pathao_client_id'),
                'client_secret' => settings('couriers.pathao_client_secret'),
                'username' => settings('couriers.pathao_username'),
                'password' => settings('couriers.pathao_password'),
                'store_id' => settings('couriers.pathao_store_id'),
                'sandbox' => (bool) settings('couriers.pathao_sandbox', false),
                'webhook_secret' => settings('couriers.pathao_webhook_secret'),
            ]),
            'carrybee' => new CarrybeeCourier([
                'client_id' => settings('couriers.carrybee_client_id'),
                'client_secret' => settings('couriers.carrybee_client_secret'),
                'client_context' => settings('couriers.carrybee_client_context'),
                'store_id' => settings('couriers.carrybee_store_id'),
                'sandbox' => (bool) settings('couriers.carrybee_sandbox', false),
                'webhook_secret' => settings('couriers.carrybee_webhook_secret'),
            ]),
        ];

        if (AppMode::isDemo()) {
            $drivers = ['mock' => new MockCourier] + $drivers;
        }

        return $drivers;
    }

    /** @return array<string, CourierProvider> only couriers ready to book (set up and not switched off in Settings → Couriers) */
    public function available(): array
    {
        return array_filter(
            $this->drivers(),
            fn (CourierProvider $d, string $key) => $d->isConfigured() && (bool) settings('couriers.'.$key.'_enabled', true),
            ARRAY_FILTER_USE_BOTH,
        );
    }

    public function driver(string $key): CourierProvider
    {
        return $this->drivers()[$key] ?? throw new CourierException('Unknown courier "'.$key.'".');
    }

    public function defaultKey(): ?string
    {
        $default = (string) settings('couriers.default', '');
        $available = $this->available();

        return isset($available[$default]) ? $default : (array_key_first($available) ?: null);
    }

    /** Secret part of the webhook URL for a courier (generated once, stored encrypted). */
    public function webhookToken(string $courier): string
    {
        $key = 'couriers.'.$courier.'_url_token';
        $token = settings($key);
        if (! is_string($token) || strlen($token) < 32) {
            $token = bin2hex(random_bytes(20));
            settings()->set($key, $token, secret: true);
        }

        return $token;
    }
}
