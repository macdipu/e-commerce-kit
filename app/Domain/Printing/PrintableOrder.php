<?php

namespace App\Domain\Printing;

use App\Domain\Checkout\OrderQuestions;
use App\Domain\Finance\Vat;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Shipping\Models\Shipment;
use App\Domain\Support\Money;
use App\Domain\Support\Phone;
use App\Domain\Warranty\Warranty;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Everything an invoice or sticker prints about one order, worked out once on
 * the server: money is integer poisha straight from the saved order (never
 * recalculated from the page), the phone is masked for staff who may not see
 * it, and the courier and consignment come from the active shipment.
 */
final class PrintableOrder
{
    /**
     * @param  list<array{name: string, variant: string|null, sku: string|null, qty: int, unit: int, compare: int|null, total: int, img: string|null, weight: int|null, parts: string|null}>  $items
     */
    public function __construct(
        public readonly int $id,
        public readonly string $number,
        public readonly Carbon $date,
        public readonly string $name,
        public readonly string $phone,
        public readonly string $address,
        public readonly string $area,
        public readonly array $items,
        public readonly int $subtotal,
        public readonly int $discount,
        public readonly ?string $coupon,
        public readonly int $delivery,
        public readonly int $total,
        public readonly int $paid,
        public readonly int $due,
        public readonly string $method,
        public readonly ?string $courier,
        public readonly ?string $courierKey,
        public readonly ?string $consignment,
        public readonly ?string $trackingCode,
        public readonly ?string $note,
        public readonly string $trackUrl,
        public readonly int $gift = 0,
        public readonly bool $isGift = false,
        public readonly ?string $giftMessage = null,
        public readonly int $vat = 0, // already inside the total
        public readonly int $owed = 0, // bought on account: nothing to collect, but not paid
    ) {}

    public static function fromOrder(Order $order, bool $showPhone, ?string $skuPrefix = null, bool $warranty = false): self
    {
        /** @var Shipment|null $parcel */
        $parcel = $order->relationLoaded('shipments') ? $order->shipments->first() : null;

        $items = $order->items->map(function (OrderItem $i) use ($skuPrefix, $warranty) {
            $variant = $i->relationLoaded('variant') ? $i->variant : null;
            $product = $i->relationLoaded('product') ? $i->product : null;
            $compare = $variant->compare_at_price ?? $product?->compare_at_price;
            $sku = trim((string) $i->sku);

            return [
                'name' => (string) $i->name,
                // Answers ("Name to print: Rahim") print beside the variation on every design and packing list.
                'variant' => implode(' · ', array_filter([(string) $i->variant_title, OrderQuestions::text($i->answers), ...($warranty ? self::warranty($i) : [])])) ?: null,
                'sku' => $sku === '' ? null : ($skuPrefix ? $skuPrefix.$sku : $sku),
                'qty' => (int) $i->quantity,
                'unit' => (int) $i->unit_price,
                'compare' => $compare !== null && (int) $compare > (int) $i->unit_price ? (int) $compare : null,
                'total' => (int) $i->line_total,
                'img' => $i->photo()?->url('thumb'),
                'weight' => $variant->weight_grams ?? $product?->weight_grams,
                'parts' => $i->bundle_components
                    ? collect($i->bundle_components)->map(fn ($c) => $c['quantity'].'× '.$c['name'])->implode(', ')
                    : null,
            ];
        })->values()->all();

        return new self(
            id: $order->id,
            number: $order->order_number,
            date: $order->placed_at,
            name: $order->shipping_name,
            phone: $showPhone ? $order->shipping_phone : Phone::mask($order->shipping_phone),
            address: $order->isDelivery() ? trim($order->shipping_address) : $order->handoverText(),
            area: collect([$order->thana_name, $order->district_name])->filter()->implode(', '),
            items: $items,
            subtotal: $order->subtotal,
            discount: $order->discount_amount,
            coupon: $order->coupon_code,
            delivery: $order->delivery_charge,
            total: $order->total,
            paid: $order->paid_amount,
            due: $order->amountDue(),
            method: strtolower((string) $order->payment_method) === 'cod' ? 'Cash on delivery' : $order->methodName(),
            courier: $parcel ? self::courierName($parcel->courier) : null,
            courierKey: $parcel?->courier,
            consignment: $parcel?->consignment_id,
            trackingCode: $parcel?->tracking_code,
            note: implode(' · ', array_filter([$order->min_age ? 'CHECK AGE: '.$order->min_age.'+' : '', $order->wantedText() ? 'FOR '.$order->wantedText() : '', $order->is_gift ? 'GIFT WRAP' : '', trim((string) $order->customer_note), OrderQuestions::text($order->answers)])) ?: null,
            trackUrl: route('orders.track', ['order' => $order->order_number]),
            gift: $order->gift_charge,
            isGift: $order->is_gift,
            vat: Vat::of($order),
            owed: $order->owed(),
            giftMessage: $order->gift_message,
        );
    }

    /** @return list<string> for papers the customer keeps (invoice, gift slip), never the picking list, which adds products up */
    private static function warranty(OrderItem $item): array
    {
        $serials = $item->serials->whereNull('returned_at')->pluck('serial')->implode(', ');

        return array_values(array_filter([$serials !== '' ? 'S/N '.$serials : '', ($length = Warranty::length($item->warranty_months, 'en')) ? $length.' warranty' : '']));
    }

    /** A made-up order for design previews in Settings → Printing (nothing is saved). */
    public static function sample(): self
    {
        $items = [
            ['name' => 'Cotton Panjabi', 'variant' => 'Size L / White', 'sku' => 'PNJ-L-WHT', 'qty' => 1, 'unit' => 185000, 'compare' => 220000, 'total' => 185000, 'img' => null, 'weight' => 350, 'parts' => null],
            ['name' => 'Leather Sandal', 'variant' => 'Size 42', 'sku' => 'SND-42', 'qty' => 2, 'unit' => 95000, 'compare' => null, 'total' => 190000, 'img' => null, 'weight' => 600, 'parts' => null],
            ['name' => 'Attar 12 ml', 'variant' => null, 'sku' => 'ATR-12', 'qty' => 1, 'unit' => 45000, 'compare' => 55000, 'total' => 45000, 'img' => null, 'weight' => 80, 'parts' => null],
        ];

        return new self(
            id: 0,
            number: 'HS-7K3M9Q2X',
            date: Carbon::create(2026, 12, 14, 11, 30),
            name: 'Rahima Akter',
            phone: '01XXXXXXXXX',
            address: 'House 12, Road 5, Block C, Mirpur 10',
            area: 'Mirpur, Dhaka',
            items: $items,
            subtotal: 420000,
            discount: 20000,
            coupon: 'EID200',
            delivery: 7000,
            total: 407000,
            paid: 0,
            due: 407000,
            method: 'Cash on delivery',
            courier: 'Steadfast',
            courierKey: 'steadfast',
            consignment: '128459731',
            trackingCode: 'SFR2612148KD',
            note: 'Please call before coming.',
            trackUrl: route('orders.track', ['order' => 'HS-7K3M9Q2X']),
        );
    }

    public static function courierName(?string $key): ?string
    {
        return match ($key) {
            null, '' => null,
            'mock' => 'Demo courier',
            'redx' => 'RedX',
            default => Str::headline($key),
        };
    }

    /** Units in the parcel (2 sandals + 1 panjabi = 3). */
    public function pcs(): int
    {
        return (int) array_sum(array_column($this->items, 'qty'));
    }

    /** Total weight in grams when every product has a weight, else null. */
    public function weight(): ?int
    {
        $sum = 0;
        foreach ($this->items as $i) {
            if ($i['weight'] === null) {
                return null;
            }
            $sum += $i['weight'] * $i['qty'];
        }

        return $sum;
    }

    /** The word where a paid order says "Paid", with what is still to pay later. */
    public function paidWord(string $word): string
    {
        return $this->owed > 0 ? 'On account: '.Money::format($this->owed) : $word;
    }

    public function isCod(): bool
    {
        return $this->due > 0;
    }

    /** The parcel number staff and couriers scan: the consignment ID once booked, else the order number. */
    public function parcelId(): string
    {
        return $this->consignment ?: $this->number;
    }

    /** One line for small labels: "Cotton Panjabi (L) ×1, Leather Sandal ×2". */
    public function itemsLine(bool $prices = false): string
    {
        return collect($this->items)->map(function ($i) use ($prices) {
            $text = $i['name'].($i['variant'] ? ' ('.$i['variant'].')' : '');

            return $prices
                ? $text.' (Qty: '.$i['qty'].', Price: '.number_format($i['total'] / 100, 2).')'
                : $text.' ×'.$i['qty'];
        })->implode(', ');
    }

    public function fullAddress(): string
    {
        return trim($this->address.($this->area !== '' ? ', '.$this->area : ''), ', ');
    }
}
