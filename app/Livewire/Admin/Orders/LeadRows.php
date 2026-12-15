<?php

namespace App\Livewire\Admin\Orders;

use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Models\CheckoutSession;
use App\Domain\Customers\Models\Customer;
use App\Domain\Fraud\CourierSummary;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderSource;
use App\Domain\Shipping\DeliveryCalculator;
use App\Domain\Shipping\Models\District;
use App\Domain\Shipping\Models\Thana;
use App\Domain\Support\Money;
use App\Domain\Support\Phone;
use Illuminate\Support\Collection;

/**
 * One row of the orders page's "Incomplete" tab, in the same shape as an order row (OrderRows), so the
 * tab uses the orders table's columns and row pieces. What a checkout does not have yet (an order number,
 * a payment, an address or area) stays empty: the cell is left blank, never filled with a guess.
 */
class LeadRows
{
    /**
     * @param  Collection<int, CheckoutSession>  $leads
     * @return list<array<string, mixed>>
     */
    public static function build(Collection $leads, bool $canSeePhone, bool $canSeeCourier): array
    {
        if ($leads->isEmpty()) {
            return [];
        }

        $productIds = $leads->flatMap(fn (CheckoutSession $s) => array_column((array) $s->items, 'product_id'))->filter()->unique();
        $images = Product::query()->with('primaryImage')->whereIn('id', $productIds)->get()
            ->mapWithKeys(fn (Product $p) => [$p->id => $p->primaryImage?->url('thumb')]);
        $districts = District::query()->whereIn('id', $leads->pluck('district_id')->filter()->unique())->pluck('name', 'id');
        $thanas = Thana::query()->whereIn('id', $leads->pluck('thana_id')->filter()->unique())->pluck('name', 'id');
        $phones = $leads->pluck('phone')->map(fn ($p) => (string) $p)->unique()->values()->all();
        $customers = Customer::query()->whereIn('phone', $phones)
            ->get(['id', 'phone', 'orders_count', 'cancelled_count', 'returned_count'])->keyBy('phone');
        $courier = $canSeeCourier ? CourierSummary::forPhones($phones) : [];
        $calculator = app(DeliveryCalculator::class);

        $rows = [];
        foreach ($leads as $s) {
            $items = collect((array) $s->items)->map(fn (array $i) => [
                'name' => (string) ($i['name'] ?? ''),
                'variant' => $i['variant'] ?? null,
                'qty' => (int) ($i['quantity'] ?? 1),
                'img' => $images[$i['product_id'] ?? 0] ?? null,
                'initial' => mb_strtoupper(mb_substr((string) ($i['name'] ?? '?'), 0, 1)),
            ])->values()->all();

            // Delivery only once the customer picked a district: before that the charge is not known.
            $zone = $s->district_id ? $calculator->zoneFor($s->district_id, $s->thana_id) : null;
            $charge = $zone ? $calculator->charge($zone, (int) $s->subtotal) : null;

            $customer = $customers->get($s->phone);
            $stopped = $s->stoppedAt();
            $missing = $s->missing();

            $rows[] = [
                'lead' => $s,
                'id' => $s->id,
                'time' => $s->updated_at->format('g:i a'),
                'day' => $s->updated_at->isToday() ? 'Today' : ($s->updated_at->isYesterday() ? 'Yesterday' : $s->updated_at->format('j M')),
                'placed' => 'Last seen '.$s->updated_at->format('j M Y, g:i a'),
                'name' => (string) $s->name,
                'phone' => $canSeePhone ? $s->phone : Phone::mask($s->phone),
                'rawPhone' => $s->phone,
                'canContact' => $canSeePhone,
                'source' => OrderSource::of((new Order)->forceFill(['source' => 'web', 'tracking_context' => ['utm' => (array) $s->utm]])),
                'items' => $items,
                'itemsTitle' => collect($items)->map(fn ($i) => $i['name'].($i['variant'] ? ' ('.$i['variant'].')' : '').' × '.$i['qty'])->implode(', '),
                'address' => trim((string) $s->address),
                'area' => collect([$thanas[$s->thana_id] ?? null, $districts[$s->district_id] ?? null])->filter()->implode(', '),
                'zone' => $zone?->name,
                'charge' => $charge !== null ? Money::format($charge) : null,
                'total' => Money::format((int) $s->subtotal + (int) $charge),
                'status' => self::status($s, $stopped),
                'missing' => $missing,
                'trust' => [
                    'show' => $canSeeCourier,
                    'c' => $courier[$s->phone] ?? null,
                    'orders' => (int) ($customer->orders_count ?? 0),
                    'cancelled' => (int) ($customer->cancelled_count ?? 0),
                    'returned' => (int) ($customer->returned_count ?? 0),
                ],
                'risk' => null,
                'checkAction' => 'leadCheckCourier',
            ];
        }

        return $rows;
    }

    /** @return array{class: string, label: string, line: string} */
    private static function status(CheckoutSession $s, string $stopped): array
    {
        if ($s->status === 'converted') {
            return ['class' => 'chip c-delivered', 'label' => 'Ordered', 'line' => $s->order ? 'Order #'.$s->order->order_number : 'Became an order'];
        }
        if ($s->status === CheckoutSession::DECLINED) {
            return ['class' => 'chip c-cancelled', 'label' => 'Not interested', 'line' => self::who($s, 'Marked')];
        }
        if ($s->status === 'contacted') {
            return ['class' => 'chip c-hold', 'label' => 'Called', 'line' => self::who($s, 'Called')];
        }

        return ['class' => 'chip c-pending', 'label' => 'Incomplete', 'line' => 'Stopped at '.mb_strtolower(CheckoutSession::STEPS[$stopped] ?? $s->stoppedAtLabel())];
    }

    private static function who(CheckoutSession $s, string $verb): string
    {
        return trim($verb.($s->contactedBy ? ' by '.$s->contactedBy->name : '').' '.($s->contacted_at?->diffForHumans(short: true) ?? ''));
    }
}
