<?php

namespace App\Domain\Payments;

use App\Domain\Settings\SettingsRepository;

/**
 * The "Pay With" marks in the shop footer. The owner ticks the ones they really
 * accept (Settings → Payments). Until they do, the marks follow the payment
 * methods that are switched on, so a cash-only shop never shows card logos.
 */
class PaymentBadges
{
    public const SETTING = 'payments.footer_badges';

    /** key => label, in display order. */
    public const ALL = [
        'cod' => 'Cash on Delivery',
        'bkash' => 'bKash',
        'nagad' => 'Nagad',
        'rocket' => 'Rocket',
        'upay' => 'Upay',
        'bangla_qr' => 'Bangla QR',
        'visa' => 'Visa',
        'mastercard' => 'Mastercard',
        'amex' => 'American Express',
    ];

    /** Logo files in public/images/payments (each brand's own mark; Cash on Delivery has none). */
    public const LOGOS = [
        'bkash' => 'bkash.svg',
        'nagad' => 'nagad.png',
        'rocket' => 'rocket.png',
        'upay' => 'upay.png',
        'bangla_qr' => 'bangla-qr.svg',
        'visa' => 'visa.svg',
        'mastercard' => 'mastercard.svg',
        'amex' => 'amex.svg',
    ];

    public function __construct(private SettingsRepository $settings) {}

    /** @return list<string> keys to show, in display order */
    public function shown(): array
    {
        $picked = $this->settings->get(self::SETTING);

        return is_array($picked) ? self::clean($picked) : $this->fromEnabledMethods();
    }

    /**
     * Valid keys only, once each, in display order.
     *
     * @param  array<int, mixed>  $keys
     * @return list<string>
     */
    public static function clean(array $keys): array
    {
        return array_values(array_intersect(array_keys(self::ALL), array_map('strval', $keys)));
    }

    /** @return list<string> */
    public function fromEnabledMethods(): array
    {
        $on = fn (string $key, bool $default = false) => (bool) $this->settings->get('payments.'.$key.'_enabled', $default);
        $keys = [];
        if ($on('cod', true)) {
            $keys[] = 'cod';
        }
        if ($on('bkash')) {
            $keys[] = 'bkash';
        }
        if ($on('manual')) {
            array_push($keys, 'bkash', 'nagad');
        }
        if ($on('sslcommerz') || $on('aamarpay')) {
            array_push($keys, 'bkash', 'nagad', 'rocket', 'visa', 'mastercard');
        }

        return self::clean($keys);
    }
}
