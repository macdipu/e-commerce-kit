<?php

namespace App\Livewire\Admin\Orders;

use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderSource;
use App\Domain\Shipping\AreaCheck;
use App\Domain\Support\Money;
use App\Domain\Support\Phone;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Everything one order row shows, worked out once, so every list layout (table, compact, action rail,
 * call centre, labelled strip, risk edge) arranges the same facts and the same permitted buttons.
 * A layout file only places these values; it decides nothing.
 */
class OrderRows
{
    /**
     * @param  Collection<int, Order>  $orders
     * @param  array{managedIds: list<int>, canUpdate: bool, canSeePhone: bool, canSeeCourier: bool, sendTo: string|null,
     *               bookable: list<OrderStatus>, courier: array<string, array<string, mixed>>, riskyFrom: int, watchFrom: int}  $ctx
     * @return list<array<string, mixed>>
     */
    public static function build(Collection $orders, array $ctx): array
    {
        $areas = AreaCheck::forOrders($orders);
        $rows = [];

        foreach ($orders as $o) {
            $managed = in_array($o->id, $ctx['managedIds'], true);
            $parcel = $o->shipments->first();
            $courier = $ctx['canSeeCourier'] ? ($ctx['courier'][$o->shipping_phone] ?? null) : null;
            $area = $areas[$o->id] ?? ['zone' => null, 'expected' => null, 'ok' => true];
            $risk = self::risk($o, $ctx['riskyFrom'], $ctx['watchFrom']);
            $items = $o->items->map(fn ($i) => [
                'name' => $i->name,
                'variant' => $i->variant_title,
                'qty' => (int) $i->quantity,
                'img' => $i->photo()?->url('thumb'),
                'initial' => mb_strtoupper(mb_substr($i->name, 0, 1)),
            ])->values()->all();
            $pcs = array_sum(array_column($items, 'qty'));
            $due = $o->amountDue();

            $rows[] = [
                'order' => $o,
                'id' => $o->id,
                'number' => $o->order_number,
                'url' => route('admin.orders.show', $o),
                'time' => $o->placed_at->format('g:i a'),
                'day' => $o->placed_at->isToday() ? 'Today' : ($o->placed_at->isYesterday() ? 'Yesterday' : $o->placed_at->format('j M')),
                'ago' => $o->placed_at->diffForHumans(short: true),
                'placed' => $o->placed_at->format('j M Y, g:i a'),
                'name' => $o->shipping_name,
                'phone' => $ctx['canSeePhone'] ? $o->shipping_phone : Phone::mask($o->shipping_phone),
                'canContact' => $ctx['canSeePhone'] && $o->shipping_phone !== '',
                'source' => OrderSource::of($o, $o->creator?->name),
                'items' => $items,
                'itemsTitle' => $o->items->map(fn ($i) => $i->name.($i->variant_title ? ' ('.$i->variant_title.')' : '').' × '.$i->quantity)->implode(', '),
                'itemsText' => count($items) === 1
                    ? $items[0]['name'].($items[0]['variant'] ? ' · '.$items[0]['variant'] : '').' · Qty '.$items[0]['qty']
                    : (count($items) === 0 ? 'No items' : count($items).' products · '.$pcs.' pcs'),
                'pcs' => $pcs,
                'address' => $o->isDelivery() ? $o->shipping_address : $o->handoverText(),
                'area' => collect([$o->thana_name, $o->district_name])->filter()->implode(', '),
                'zone' => $area['zone'],
                'zoneOk' => $area['ok'],
                'zoneWarn' => $area['ok'] ? null : 'Address is in "'.$area['expected'].'" but the order was charged for "'.$area['zone'].'". Check the delivery charge.',
                'charge' => Money::format($o->delivery_charge),
                'total' => Money::format($o->total),
                'pay' => self::payChip($o),
                'payText' => self::payText($o),
                'collect' => $due > 0 ? 'Collect '.Money::format($due) : 'Nothing to collect',
                'status' => [
                    'class' => $o->status->chipClass(),
                    'label' => $o->stepLabel(),
                    'hint' => $o->isDelivery() ? $o->status->hint() : '',
                    'line' => self::statusLine($o, $parcel, $managed),
                ],
                'risk' => $risk,
                'trust' => [
                    'show' => $ctx['canSeeCourier'],
                    'c' => $courier,
                    'orders' => (int) $o->customer?->orders_count,
                    'cancelled' => (int) $o->customer?->cancelled_count,
                    'returned' => (int) $o->customer?->returned_count,
                ],
                'actions' => self::actions($o, $managed, $ctx),
                'notes' => self::notes($o, $managed),
                'assignee' => $o->assignee?->name,
                'edge' => self::edge($courier, $risk, $area['ok']),
            ];
        }

        return $rows;
    }

    /** @return array{0: string, 1: string}|null [class, text] */
    private static function risk(Order $o, int $riskyFrom, int $watchFrom): ?array
    {
        if ($o->risk_score === null) {
            return null;
        }

        return $o->risk_score >= $riskyFrom ? ['high', 'High risk: call first']
            : ($o->risk_score >= $watchFrom ? ['med', 'Medium risk'] : ['', 'Low fraud risk']);
    }

    /** @return array{0: string, 1: string} [chip class, text] */
    private static function payChip(Order $o): array
    {
        $method = strtolower((string) $o->payment_method);

        if ($o->onAccount() && $o->payment_status !== 'paid') {
            return ['c-pending', 'On account'];
        }

        return match ($o->payment_status) {
            'paid' => ['c-paid', 'Paid'],
            'partial' => ['c-confirmed', 'Advance paid'],
            'refunded' => ['c-hold', 'Refunded'],
            default => $method === 'cod' || $method === '' ? ['c-hold', $o->isDelivery() ? 'COD' : 'Cash'] : ['c-pending', Str::headline($method).' unpaid'],
        };
    }

    private static function payText(Order $o): string
    {
        $method = strtolower((string) $o->payment_method) === 'cod' ? ($o->isDelivery() ? 'Cash on delivery' : 'Cash') : $o->methodName();

        return match ($o->payment_status) {
            'paid' => 'Paid in full ('.$method.')',
            'partial' => $method.($o->onAccount() ? ', paid ' : ' advance ').Money::format($o->paid_amount),
            'refunded' => $method.' (refunded)',
            default => $method,
        };
    }

    /** A short line under the status: what happens next or what happened. */
    private static function statusLine(Order $o, mixed $parcel, bool $managed): string
    {
        if (! $o->isDelivery() && in_array($o->status, [OrderStatus::Confirmed, OrderStatus::Processing, OrderStatus::ReadyToShip, OrderStatus::Delivered], true)) {
            return match ($o->status) {
                OrderStatus::ReadyToShip => 'Waiting for the customer',
                OrderStatus::Delivered => 'Handed over '.$o->delivered_at?->format('d M'),
                default => 'Pack it, then mark it ready',
            };
        }

        return match ($o->status) {
            OrderStatus::Pending, OrderStatus::NoAnswer => $o->confirmation_attempts
                ? $o->confirmation_attempts.' '.($o->confirmation_attempts === 1 ? 'call' : 'calls').' so far, call again'
                : 'Call to confirm',
            OrderStatus::Scheduled => $o->follow_up_at ? 'Follow up '.$o->follow_up_at->format('d M, g:i a') : 'Follow up later',
            OrderStatus::PaymentPending => 'Waiting for the advance payment',
            OrderStatus::PreOrder => 'Waiting for stock',
            OrderStatus::OnHold => 'On hold: check before confirming',
            OrderStatus::Confirmed, OrderStatus::Processing, OrderStatus::ReadyToShip => $parcel
                ? Str::headline($parcel->courier).' '.$parcel->consignment_id.', waiting pickup'
                : ($managed ? 'In EcomDrive' : 'Book a courier'),
            OrderStatus::Shipped, OrderStatus::FailedDelivery => $parcel ? Str::headline($parcel->courier).' '.$parcel->consignment_id : $o->status->hint(),
            OrderStatus::Delivered, OrderStatus::PartialDelivered => 'Delivered '.($o->delivered_at?->format('d M') ?? '').($o->payment_status === 'paid' ? ', paid' : ''),
            OrderStatus::Returned => $o->return_condition === 'damaged' ? 'Came back damaged' : 'Back in stock',
            OrderStatus::Cancelled => 'Cancelled '.($o->cancelled_at?->format('d M') ?? ''),
            default => $o->status->hint(),
        };
    }

    /**
     * The buttons this row offers (best first, at most three), only for staff who may change status.
     *
     * @return list<array<string, mixed>>
     */
    private static function actions(Order $o, bool $managed, array $ctx): array
    {
        if (! $ctx['canUpdate'] || $managed) {
            return [
                ['label' => 'Invoice', 'kind' => 'invoice', 'style' => 'ghost', 'icon' => 'file'],
                self::OPEN,
            ];
        }

        $actions = [];
        foreach (Index::nextActions($o->status, $o->isDelivery()) as $a) {
            // Booking needs a ready courier and no parcel yet; otherwise the next button is used.
            if ($a['kind'] === 'book' && (! $o->isDelivery() || ! $ctx['sendTo'] || $o->has_parcel || ! in_array($o->status, $ctx['bookable'], true))) {
                continue;
            }
            if ($a['kind'] === 'label' && ! $o->has_parcel && $ctx['sendTo']) {
                continue;
            }
            $actions[] = $a;
        }
        // With a courier ready, "Book courier" replaces "Ready to ship" so "Cancel order" stays in view.
        if (collect($actions)->contains('kind', 'book')) {
            $actions = array_values(array_filter($actions, fn ($a) => ($a['to'] ?? null) !== OrderStatus::ReadyToShip->value));
        }

        // A plain "View order" is replaced by the Open button every row ends with.
        $actions = array_values(array_filter($actions, fn ($a) => ! ($a['kind'] === 'open' && $a['label'] === 'View order')));

        return [...array_slice($actions, 0, 3), self::OPEN];
    }

    /** The button every order row ends with, in every layout: opens the order. */
    public const OPEN = ['label' => 'Open', 'kind' => 'open', 'style' => 'ghost', 'icon' => 'eye', 'always' => true];

    /** @return list<array{0: string, 1: string}> [text, class] */
    private static function notes(Order $o, bool $managed): array
    {
        $packing = [OrderStatus::Confirmed, OrderStatus::Processing, OrderStatus::ReadyToShip];

        return array_values(array_filter([
            $o->wanted_from ? ['For '.$o->wantedText(), 'ol-tag'] : null,
            ...array_map(fn (string $label) => [$label, 'ol-tag'], $o->labels ?? []),
            $o->has_parcel && ! in_array($o->status, [OrderStatus::Shipped, OrderStatus::FailedDelivery, ...$packing], true) ? ['Parcel booked', 'good'] : null,
            $managed && ! in_array($o->status, $packing, true) ? ['In EcomDrive', 'link'] : null,
            $o->confirmation_attempts && ! in_array($o->status, [OrderStatus::Pending, OrderStatus::NoAnswer], true) ? [$o->confirmation_attempts.' '.($o->confirmation_attempts === 1 ? 'call' : 'calls'), ''] : null,
            // Staff discount and staff edits, so a hand-made change is seen at a glance.
            $o->staff_discount > 0 ? ['Staff discount '.Money::format($o->staff_discount).($o->discountGiver ? ' · '.$o->discountGiver->name : ''), 'ol-tag'] : null,
            $o->edited_at ? ['Edited'.($o->editor ? ' by '.$o->editor->name : ''), 'ol-tag ol-tag-edit'] : null,
            $o->return_condition === 'damaged' && $o->status !== OrderStatus::Returned ? ['Came back damaged', 'bad'] : null,
            // Print mark (invoice or sticker printed from the Print menu), shown while the parcel is being packed or sent.
            in_array($o->status, [...$packing, OrderStatus::Shipped], true)
                ? ($o->printed_at ? ['Printed'.($o->print_count > 1 ? ' ×'.$o->print_count : ''), 'good'] : ['Not printed', 'muted'])
                : null,
        ]));
    }

    /** The risk edge colour: bad (reports, under 50% success, high risk), warn (area mismatch, new or under 70%, medium risk), good. */
    private static function edge(?array $courier, ?array $risk, bool $zoneOk): string
    {
        $pct = $courier['percent'] ?? null;
        if (($courier['reports'] ?? 0) > 0 || ($pct !== null && $pct < 50) || ($risk[0] ?? null) === 'high') {
            return 'bad';
        }
        if (! $zoneOk || $pct === null || $pct < 70 || ($risk[0] ?? null) === 'med') {
            return 'warn';
        }

        return 'good';
    }
}
