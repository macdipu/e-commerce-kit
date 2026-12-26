<?php

namespace App\Domain\Messaging;

use App\Domain\Orders\Models\Order;
use App\Domain\Support\Money;

/**
 * Customer SMS notifications: which events exist, their default texts
 * (Bangla + English), and placeholder rendering. Owners edit texts and
 * switch events on/off in Admin → Settings → SMS.
 *
 * Placeholders: {name} {order} {total} {due} {shop} {phone} {courier} {tracking} {track_url}
 * Product texts (back in stock, pre-order open, question answered): {product} {link} {shop}
 */
final class SmsTemplates
{
    /** @return array<string, array{label: string, default_on: bool, bn: string, en: string}> */
    public static function events(): array
    {
        return [
            'order_placed' => [
                'label' => 'Order received',
                'default_on' => true,
                'bn' => '{name}, আপনার অর্ডার {order} পেয়েছি। মোট {total}। শীঘ্রই কল করে নিশ্চিত করব। - {shop}',
                'en' => 'Hi {name}, we received your order {order}. Total {total}. We will call you to confirm. - {shop}',
            ],
            'order_confirmed' => [
                'label' => 'Order confirmed',
                'default_on' => true,
                'bn' => 'আপনার অর্ডার {order} নিশ্চিত হয়েছে। প্যাক করা হচ্ছে। - {shop}',
                'en' => 'Your order {order} is confirmed and being packed. - {shop}',
            ],
            'order_ready' => [
                'label' => 'Ready to collect (orders collected from the shop)',
                'default_on' => true,
                'bn' => 'আপনার অর্ডার {order} প্রস্তুত। দোকান থেকে নিয়ে যান। দিতে হবে {due}। - {shop}',
                'en' => 'Your order {order} is ready. Please collect it from our shop. To pay: {due}. - {shop}',
            ],
            'order_shipped' => [
                'label' => 'Order shipped',
                'default_on' => true,
                'bn' => 'আপনার অর্ডার {order} {courier} কুরিয়ারে পাঠানো হয়েছে। ট্র্যাকিং: {tracking}। ডেলিভারিতে {due} দিন। - {shop}',
                'en' => 'Your order {order} is on the way with {courier}. Tracking: {tracking}. Pay {due} on delivery. - {shop}',
            ],
            'order_delivered' => [
                'label' => 'Order delivered',
                'default_on' => false,
                'bn' => 'আপনার অর্ডার {order} ডেলিভারি হয়েছে। আমাদের সাথে কেনাকাটার জন্য ধন্যবাদ! - {shop}',
                'en' => 'Your order {order} was delivered. Thank you for shopping with us! - {shop}',
            ],
            'order_cancelled' => [
                'label' => 'Order cancelled',
                'default_on' => true,
                'bn' => 'আপনার অর্ডার {order} বাতিল করা হয়েছে। প্রশ্ন থাকলে কল করুন {phone}। - {shop}',
                'en' => 'Your order {order} was cancelled. Questions? Call {phone}. - {shop}',
            ],
            'payment_received' => [
                'label' => 'Payment received',
                'default_on' => true,
                'bn' => '{order} অর্ডারের পেমেন্ট {total} পেয়েছি। ধন্যবাদ! - {shop}',
                'en' => 'We received your payment for order {order}. Thank you! - {shop}',
            ],
            'back_in_stock' => [
                'label' => 'Back in stock (to people who asked)',
                'default_on' => true,
                'bn' => '{product} আবার স্টকে এসেছে! অর্ডার করুন: {link} - {shop}',
                'en' => '{product} is back in stock! Order here: {link} - {shop}',
            ],
            'question_answered' => [
                'label' => 'Question answered (to the shopper who asked)',
                'default_on' => true,
                'bn' => '{product} নিয়ে আপনার প্রশ্নের উত্তর দেওয়া হয়েছে। দেখুন: {link} - {shop}',
                'en' => 'We answered your question about {product}. See it here: {link} - {shop}',
            ],
            'preorder_open' => [
                'label' => 'Pre-order open (to the waitlist)',
                'default_on' => true,
                'bn' => '{product} এর প্রি-অর্ডার শুরু হয়েছে! এখনই অর্ডার করুন: {link} - {shop}',
                'en' => 'Pre-order for {product} is open! Order now: {link} - {shop}',
            ],
        ];
    }

    public static function isEnabled(string $event): bool
    {
        $def = self::events()[$event] ?? null;

        return $def !== null && (bool) settings('sms.notify_'.$event, $def['default_on']);
    }

    public static function text(string $event, ?string $locale = null): string
    {
        $locale = in_array($locale ??= (string) settings('sms.language', 'bn'), ['bn', 'en'], true) ? $locale : 'bn';
        $saved = settings('sms_templates.'.$event.'_'.$locale);

        return is_string($saved) && trim($saved) !== '' ? $saved : self::events()[$event][$locale];
    }

    /** Text about a product (back_in_stock / preorder_open / question_answered). */
    public static function renderProduct(string $event, string $product, string $link): string
    {
        $values = ['{product}' => $product, '{link}' => $link, '{shop}' => (string) settings('business.name', config('app.name'))];

        return strtr(self::text($event), $values);
    }

    /** @param array<string, string> $extra e.g. ['total' => '৳500'] overrides */
    public static function render(string $event, Order $order, array $extra = []): string
    {
        $shipment = $order->relationLoaded('shipments') ? $order->getRelation('shipments')->first() : null;
        $values = array_merge([
            'name' => explode(' ', trim($order->shipping_name))[0] ?: $order->shipping_name,
            'order' => $order->order_number,
            'total' => Money::format($order->total),
            'due' => Money::format($order->amountDue()),
            'shop' => (string) settings('business.name', config('app.name')),
            'phone' => (string) settings('business.phone', ''),
            'courier' => $shipment ? ucfirst($shipment->courier) : '',
            'tracking' => $shipment?->tracking_code ?: ($shipment->consignment_id ?? ''),
            'track_url' => route('orders.track'),
        ], $extra);

        $text = strtr(self::text($event), array_combine(array_map(fn ($k) => '{'.$k.'}', array_keys($values)), array_values($values)));

        return self::plainMoney($text, (string) settings('sms.language', 'bn'));
    }

    /** "৳" in an English SMS makes the whole message cost like a Bangla one (70 letters instead of 160), so it is written "Tk". */
    private static function plainMoney(string $text, string $locale): string
    {
        return $locale !== 'en' || SmsParts::isPlain(Money::symbol()) ? $text
            : str_replace(Money::symbol(), Money::currency() === 'BDT' ? 'Tk ' : Money::currency().' ', $text);
    }

    /** About how many SMS this text is charged as, filled in with usual details. */
    public static function usualParts(string $text, string $locale): int
    {
        $values = ['{name}' => $locale === 'en' ? 'Rahim' : 'রহিম', '{order}' => 'EK-MYP8ZS98', '{total}' => Money::format(125000), '{due}' => Money::format(125000),
            '{shop}' => (string) settings('business.name', config('app.name')), '{phone}' => '01XXXXXXXXX', '{courier}' => 'Steadfast', '{tracking}' => 'SF123456789',
            '{track_url}' => route('orders.track'), '{product}' => 'Wooden Train Set', '{link}' => url('/product/wooden-train-set')];

        return SmsParts::count(self::plainMoney(strtr($text, $values), $locale));
    }
}
