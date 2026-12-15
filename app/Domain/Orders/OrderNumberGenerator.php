<?php

namespace App\Domain\Orders;

use App\Domain\Orders\Models\Order;
use Illuminate\Support\Str;

/**
 * Random, non-sequential order numbers like "HS-7K3M9Q2X".
 * Random numbers stop people guessing other customers' orders and hide
 * how many orders the shop receives. Ambiguous characters (0/O, 1/I/L) are left out.
 */
class OrderNumberGenerator
{
    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public function generate(): string
    {
        $prefix = strtoupper(preg_replace('/[^A-Za-z]/', '', (string) settings('orders.number_prefix', 'HS')) ?: 'HS');

        do {
            $code = '';
            for ($i = 0; $i < 8; $i++) {
                $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
            $number = Str::limit($prefix, 4, '').'-'.$code;
        } while (Order::query()->where('order_number', $number)->exists());

        return $number;
    }

    /** Secret used in the customer's own order links. */
    public function trackingKey(): string
    {
        return Str::random(32);
    }
}
