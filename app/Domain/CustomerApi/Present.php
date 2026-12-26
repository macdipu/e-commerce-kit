<?php

namespace App\Domain\CustomerApi;

use App\Domain\Bookings\Bookings;
use App\Domain\Cart\CartLine;
use App\Domain\Cart\CartService;
use App\Domain\Catalog\ColourNames;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductImage;
use App\Domain\Catalog\Models\ProductOption;
use App\Domain\Catalog\Models\ProductOptionValue;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Checkout\Models\OrderQuestion;
use App\Domain\Checkout\OrderQuestions;
use App\Domain\Customers\Models\Customer;
use App\Domain\Digital\DigitalGoods;
use App\Domain\Digital\Models\ProductFile;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Orders\Models\OrderStatusHistory;
use App\Domain\Payments\PaymentManager;
use App\Domain\Payments\PaymentService;
use App\Domain\Promotions\PricingEngine;
use App\Domain\Promotions\Quote;
use App\Domain\Returns\CustomerRequests;
use App\Domain\Support\Money;
use App\Domain\Wholesale\Wholesale;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * How the customer API writes things down. Only what the same customer may see on the website:
 * never cost prices, exact stock, staff notes or internal order statuses.
 */
final class Present
{
    /** @return array{amount: int, text: string}|null amount in poisha (৳1 = 100), text ready to show */
    public static function money(?int $poisha): ?array
    {
        return $poisha === null ? null : ['amount' => $poisha, 'text' => Money::format($poisha)];
    }

    /**
     * @param  LengthAwarePaginator<int, mixed>  $page
     * @return array{page: int, pages: int, per_page: int, total: int}
     */
    public static function paging(LengthAwarePaginator $page): array
    {
        return ['page' => $page->currentPage(), 'pages' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()];
    }

    /** @return array<string, string>|null */
    public static function image(?ProductImage $image): ?array
    {
        return $image ? collect(ProductImage::SIZES)->map(fn (int $width, string $size) => url($image->url($size)))->all() : null;
    }

    /** @return array<string, mixed> a customer as they see themselves */
    public static function customer(Customer $c): array
    {
        return [
            'id' => $c->id, 'name' => $c->name, 'phone' => $c->phone, 'email' => $c->email,
            'avatar' => ($avatar = $c->avatarUrl()) ? url($avatar) : null,
            'has_password' => $c->password !== null,
        ];
    }

    /** @return array<string, mixed> a product in a list; load Product::cardRelations() first */
    public static function card(Product $p): array
    {
        [$min, $max, $old] = Wholesale::onCard($p);

        return [
            'id' => $p->id,
            'slug' => $p->slug,
            'name' => $p->name,
            'brand' => $p->brand ?: null,
            'price' => self::money($min),
            'price_to' => $max > $min ? self::money($max) : null,
            'compare_at_price' => $p->isVariable() ? null : self::money($old),
            'image' => self::image($p->primaryImage),
            'in_stock' => $p->inStock(),
            'has_options' => $p->isVariable(),
            'preorder_advance_percent' => $p->isPreorder() ? $p->advancePercent() : null,
            'coming_soon' => $p->isWaitlist(),
            'rating' => $p->review_count > 0 ? round($p->rating_avg / 100, 1) : null,
            'review_count' => (int) $p->review_count,
        ];
    }

    /** @return array<string, mixed> */
    public static function product(Product $p): array
    {
        $p->loadMissing([
            ...Product::cardRelations(), 'images', 'categories' => fn ($q) => $q->where('is_active', true),
            'options.values', 'variants.optionValues', 'variants.image', 'bundleItems.component.primaryImage', 'detailValues.detail', 'detailValues.choice',
        ]);

        return self::card($p) + [
            'url' => $p->url(),
            'short_description_html' => $p->short_description,
            'description_html' => $p->description,
            'images' => $p->images->map(self::image(...))->values()->all(),
            'youtube_id' => $p->youtubeId(),
            'categories' => $p->categories->map(fn ($c) => ['name' => $c->name, 'slug' => $c->slug])->values()->all(),
            'options' => $p->options->map(fn (ProductOption $o) => [
                'id' => $o->id, 'name' => $o->name,
                'values' => $o->values->map(fn (ProductOptionValue $v) => ['id' => $v->id, 'value' => $v->value, 'colour' => ColourNames::swatch($o->name, $v->value, $v->colour)])->values()->all(),
            ])->values()->all(),
            'variants' => $p->isVariable() ? $p->variants->map(fn (ProductVariant $v) => self::variant($p, $v))->values()->all() : [],
            'bundle' => $p->bundleItems->map(fn ($b) => [
                'name' => $b->component?->name, 'variant' => $b->componentVariant?->title, 'quantity' => $b->quantity, 'image' => self::image($b->component?->primaryImage),
            ])->values()->all(),
            'details' => collect($p->detailRows())->map(fn (string $value, string|int $name) => ['name' => (string) $name, 'value' => $value])->values()->all(),
            'tables' => $p->specTables(),
            'questions' => self::questions(app(OrderQuestions::class)->forProduct($p)),
            // Send the key of the chosen time as answers.booking.
            'booking_times' => collect(Bookings::choices($p))->map(fn (array $times, string $day) => [
                'day' => $day, 'times' => collect($times)->map(fn (array $t, string $key) => ['key' => $key, 'label' => $t['label'], 'places_left' => $t['left']])->values()->all(),
            ])->values()->all(),
            'is_booking' => $p->isBooking(),
            'sent_online' => $p->isOnline(),
            'min_age' => $p->minAge(),
            'max_quantity' => Wholesale::most(),
        ];
    }

    /** @return array<string, mixed> */
    private static function variant(Product $p, ProductVariant $v): array
    {
        $price = Wholesale::shown($p, $v);
        $old = $price < $v->price ? $v->price : $v->compare_at_price;

        return [
            'id' => $v->id, 'title' => $v->title, 'option_value_ids' => $v->optionValues->pluck('id')->all(),
            'price' => self::money($price), 'compare_at_price' => $old > $price ? self::money((int) $old) : null,
            'in_stock' => $p->hasVariantInStock($v), 'image' => self::image($v->image),
        ];
    }

    /**
     * The owner's own questions. Send answers by question id.
     *
     * @param  Collection<int, OrderQuestion>  $questions
     * @return list<array<string, mixed>>
     */
    public static function questions(Collection $questions): array
    {
        return $questions->map(fn (OrderQuestion $q) => [
            'id' => $q->id, 'label' => $q->label, 'help' => $q->help, 'required' => $q->is_required,
            'kind' => $q->kind, // choice | multi | yesno | date | text | long
            'choices' => in_array($q->kind, OrderQuestion::LISTS, true)
                ? array_map(fn (string $c) => ['value' => $c, 'extra' => self::money($q->priceOf($c))], $q->choices ?? []) : [],
            'max_choices' => $q->max_choices,
        ])->values()->all();
    }

    /** @return array<string, mixed> */
    public static function line(CartLine $l): array
    {
        return [
            'id' => $l->itemId,
            'product' => ['id' => $l->product->id, 'slug' => $l->product->slug, 'name' => $l->name()],
            'variant' => $l->variant ? ['id' => $l->variant->id, 'title' => $l->variant->title] : null,
            'image' => self::image($l->photo()),
            'answers' => array_map(fn (array $a) => ['question' => $a['question'], 'answer' => $a['answer']], $l->answers ?? []),
            'quantity' => $l->quantity,
            'max_quantity' => $l->available === null ? Wholesale::most() : min($l->available, Wholesale::most()),
            'unit_price' => self::money($l->unitPrice),
            'compare_at_price' => $l->compareAtPrice > $l->unitPrice ? self::money($l->compareAtPrice) : null,
            'total' => self::money($l->total()),
            // null = fine; otherwise it has to be changed or removed before ordering.
            'problem' => ! $l->purchasable ? 'unavailable' : ($l->hasEnoughStock() ? null : ($l->available > 0 ? 'not_enough_stock' : 'out_of_stock')),
        ];
    }

    /** @return array<string, mixed> */
    public static function cart(CartService $cart): array
    {
        $lines = $cart->lines();

        return ['cart_token' => $cart->current()?->token, 'count' => (int) $lines->sum('quantity')] + self::totals(app(PricingEngine::class)->quote($lines), $lines);
    }

    /**
     * @param  Collection<int, CartLine>  $lines  all of them: the quote leaves out what cannot be bought any more
     * @return array<string, mixed>
     */
    public static function totals(Quote $q, Collection $lines): array
    {
        return [
            'items' => $lines->map(self::line(...))->values()->all(),
            'subtotal' => self::money($q->subtotal),
            'discounts' => array_map(fn (array $d) => ['label' => $d['label'], 'amount' => self::money($d['amount'])], $q->discounts),
            'discount' => self::money($q->discountTotal),
            'delivery_charge' => self::money($q->deliveryCharge),
            'gift_charge' => self::money($q->giftCharge),
            'total' => self::money($q->total()),
        ];
    }

    /** What a customer may know about a status: staff steps such as "call not received" or "fraud" stay inside. */
    public static function status(OrderStatus $s): string
    {
        return match ($s) {
            OrderStatus::Pending, OrderStatus::OnHold, OrderStatus::NoAnswer, OrderStatus::Scheduled => 'received',
            OrderStatus::PaymentPending => 'waiting_for_payment',
            OrderStatus::PreOrder => 'pre_order',
            OrderStatus::Confirmed => 'confirmed',
            OrderStatus::Processing, OrderStatus::ReadyToShip => 'packing',
            OrderStatus::Shipped => 'on_the_way',
            OrderStatus::Delivered, OrderStatus::PartialDelivered => 'delivered',
            OrderStatus::Cancelled, OrderStatus::Duplicate, OrderStatus::Fraud => 'cancelled',
            OrderStatus::FailedDelivery => 'delivery_failed',
            OrderStatus::Returning, OrderStatus::Returned => 'returned',
        };
    }

    /** @return array<string, mixed> an order in the customer's list */
    public static function orderRow(Order $o): array
    {
        return [
            'order_number' => $o->order_number,
            'placed_at' => $o->placed_at->toIso8601String(),
            'status' => self::status($o->status),
            'status_text' => $o->customerStepLabel(),
            'total' => self::money((int) $o->total),
        ];
    }

    /** @return array<string, mixed> */
    public static function order(Order $o): array
    {
        $o->load(['items.product.primaryImage', 'items.product.files', 'history' => fn ($q) => $q->oldest('id'), 'shipments' => fn ($q) => $q->latest('id')]);
        $shipment = $o->shipments->first();
        $requests = app(CustomerRequests::class);
        $mode = $requests->cancelMode($o);
        // Several staff steps can look the same to the customer: shown once.
        $history = $o->history->map(fn (OrderStatusHistory $h) => ['status' => self::status($h->to_status), 'text' => $o->customerStepLabel($h->to_status), 'at' => $h->created_at->toIso8601String()])
            ->values();
        $history = $history->filter(fn (array $h, int $i) => $i === 0 || $history[$i - 1]['status'] !== $h['status'])->values();

        return self::orderRow($o) + [
            // Opens this order without signing in (X-Order-Key). Keep it private.
            'key' => $o->tracking_key,
            'items' => $o->items->map(fn (OrderItem $i) => [
                'product_slug' => $i->product && $i->product->isVisible() && ! $i->product->trashed() ? $i->product->slug : null,
                'name' => $i->name, 'variant' => $i->variant_title, 'image' => self::image($i->product?->primaryImage),
                'answers' => array_map(fn (array $a) => ['question' => $a['question'], 'answer' => $a['answer']], $i->answers ?? []),
                'quantity' => $i->quantity, 'unit_price' => self::money((int) $i->unit_price), 'total' => self::money((int) $i->line_total),
            ])->values()->all(),
            'subtotal' => self::money((int) $o->subtotal),
            'discount' => self::money((int) $o->discount_amount),
            'delivery_charge' => self::money((int) $o->delivery_charge),
            'gift_charge' => self::money((int) $o->gift_charge),
            'handover' => $o->handover,
            'wanted' => $o->wantedText(),
            'address' => ['name' => $o->shipping_name, 'phone' => $o->shipping_phone, 'address' => $o->shipping_address, 'district' => $o->district_name, 'thana' => $o->thana_name],
            'payment' => self::payment($o),
            'courier' => $shipment ? ['name' => ucfirst($shipment->courier), 'tracking_code' => $shipment->tracking_code ?: $shipment->consignment_id] : null,
            'history' => $history->all(),
            'cancel' => $mode === null ? null : [
                'at_once' => $mode === 'now', // false: the shop decides
                'reasons' => collect(CustomerRequests::reasons('cancel'))->map(fn (string $text, string $key) => ['key' => $key, 'text' => $text])->values()->all(),
            ],
            'downloads' => DigitalGoods::open($o) ? DigitalGoods::items($o)->map(fn (OrderItem $i) => [
                'name' => $i->name, 'text' => $i->product?->online_text,
                'files' => $i->product?->files->map(fn (ProductFile $f) => ['name' => $f->name, 'url' => route('orders.file', ['order' => $o->order_number, 'file' => $f->id, 'key' => $o->tracking_key])])->values()->all() ?? [],
            ])->values()->all() : [],
            // The same order on the website: returns, exchanges and everything the app does not show itself.
            'web_url' => route('orders.track', ['order' => $o->order_number, 'key' => $o->tracking_key]),
        ];
    }

    /** @return array<string, mixed> */
    private static function payment(Order $o): array
    {
        $possible = $o->acceptsOnlinePayment();
        $purpose = $o->paid_amount > 0 ? 'full' : PaymentService::purposeFor($o);

        return [
            'method' => $o->payment_method,
            'status' => $o->payment_status, // unpaid | partial | paid | refunded
            'paid' => self::money((int) $o->paid_amount),
            'due' => self::money($o->amountDue() + $o->owed()),
            // true: the shop does not start on this order before it is paid.
            'required' => $possible && $o->status === OrderStatus::PaymentPending,
            'pay_now' => $possible ? self::money(app(PaymentService::class)->amountFor($o, $purpose)) : null,
            'methods' => $possible ? self::gateways() : [],
        ];
    }

    /** @return list<array{key: string, label: string, kind: string, instructions: string|null}> */
    public static function gateways(): array
    {
        return collect(app(PaymentManager::class)->enabled())->map(fn ($g, string $key) => [
            'key' => $key, 'label' => $g->label(),
            'kind' => $g->isRedirect() ? 'page' : 'manual', // page: open the address we give; manual: send money, then send the transaction id
            'instructions' => $g->isRedirect() ? null : (string) settings('payments.manual_accounts', ''),
        ])->values()->all();
    }
}
