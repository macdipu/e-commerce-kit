<?php

namespace App\Domain\Orders\Models;

use App\Domain\Branches\Branches;
use App\Domain\Branches\Models\Branch;
use App\Domain\Customers\Models\Customer;
use App\Domain\Handover\Handover;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Payments\Models\Payment;
use App\Domain\Shipping\Models\DeliveryZone;
use App\Domain\Shipping\Models\Shipment;
use App\Domain\Support\Clock;
use App\Domain\Support\Phone;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * An order. Created only by PlaceOrder; status changes only via OrderStatusService.
 * Nothing here is mass assignable from user input: PlaceOrder sets every field.
 *
 * @property int $id
 * @property string $order_number
 * @property string $tracking_key
 * @property string $checkout_token
 * @property int|null $customer_id null only for a counter sale to a buyer who gave no phone number
 * @property OrderStatus $status
 * @property string $payment_status
 * @property string $payment_method
 * @property int $subtotal
 * @property int $discount_amount
 * @property int $delivery_charge
 * @property bool $is_gift wrap it and put the gift slip inside
 * @property int $gift_charge price of the wrapping, part of total (poisha)
 * @property string|null $gift_message printed on the gift slip
 * @property int $total
 * @property int $paid_amount
 * @property int|null $charges_vat_rate VAT inside the delivery charge and gift wrap (Finance\Vat)
 * @property int|null $min_age the customer confirmed being at least this old
 * @property int $owed_off taken off the bill of an order on account, for goods that came back
 * @property string|null $coupon_code
 * @property string $shipping_name
 * @property string $shipping_phone '' for a counter sale without a phone number
 * @property string $shipping_address '' for a counter sale or an order that is collected
 * @property int|null $district_id
 * @property int|null $thana_id
 * @property string|null $district_name
 * @property string|null $thana_name
 * @property int|null $delivery_zone_id
 * @property array<string, string>|null $billing_address
 * @property string|null $customer_email
 * @property string|null $customer_note
 * @property list<array{id: int, question: string, answer: string}>|null $answers the owner's own questions, copied
 * @property string $source
 * @property string $handover delivery | pickup | table | online | visit (App\Domain\Handover\Handover)
 * @property int|null $dining_table_id
 * @property string|null $table_name
 * @property int|null $time_slot_id
 * @property Carbon|null $wanted_from the time the customer chose; null = as soon as possible
 * @property Carbon|null $wanted_until
 * @property int|null $assigned_to
 * @property int|null $branch_id the branch that sold it; empty = main branch
 * @property int|null $rider_id who of the shop's own people brings it (App\Domain\Riders)
 * @property int $confirmation_attempts
 * @property array<string, mixed>|null $tracking_context
 * @property bool $stock_restored
 * @property string|null $return_condition restock | damaged (set when marked Returned)
 * @property bool $is_preorder
 * @property int|null $advance_percent pre-order advance asked for (50 or 100)
 * @property Carbon $placed_at
 * @property Carbon|null $last_contacted_at
 * @property Carbon|null $follow_up_at when a Scheduled order comes back to Pending
 * @property Carbon|null $confirmed_at
 * @property Carbon|null $shipped_at
 * @property Carbon|null $delivered_at
 * @property Carbon|null $cancelled_at
 * @property int|null $counter_drawer_id the cash drawer a counter sale was made in
 * @property int|null $created_by staff member who entered it in admin
 * @property int $staff_discount part of discount_amount a staff member gave by hand (poisha)
 * @property int|null $staff_discount_by staff member who gave that discount
 * @property int|null $edited_by last staff member who changed the order after it was placed
 * @property Carbon|null $edited_at
 * @property Carbon|null $printed_at last time its invoice or sticker was printed
 * @property int $print_count
 * @property-read bool $has_parcel only when the query adds it (withExists on active shipments, e.g. the orders list)
 */
class Order extends Model
{
    /** `source` of a sale at the shop's counter (App\Domain\Counter): paid and handed over at once, never sent. */
    public const COUNTER = 'counter';

    /** Why the order page does not change a counter sale or give its money back. */
    public const COUNTER_ONLY = 'This was sold at the counter. Take the goods back and return the money on the Counter page, so the cash drawer stays right.';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'subtotal' => 'integer',
            'discount_amount' => 'integer',
            'staff_discount' => 'integer',
            'delivery_charge' => 'integer',
            'is_gift' => 'boolean',
            'gift_charge' => 'integer',
            'charges_vat_rate' => 'integer',
            'total' => 'integer',
            'paid_amount' => 'integer',
            'owed_off' => 'integer',
            'billing_address' => 'array',
            'answers' => 'array',
            'labels' => 'json:unicode', // readable text, so filtering by a Bangla label works
            'applied_discounts' => 'array',
            'tracking_context' => 'array',
            'stock_restored' => 'boolean',
            'is_preorder' => 'boolean',
            'advance_percent' => 'integer',
            'confirmation_attempts' => 'integer',
            'placed_at' => 'datetime',
            'wanted_from' => 'datetime',
            'wanted_until' => 'datetime',
            'confirmed_at' => 'datetime',
            'shipped_at' => 'datetime',
            'delivered_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'printed_at' => 'datetime',
            'edited_at' => 'datetime',
            'print_count' => 'integer',
            'last_contacted_at' => 'datetime',
            'follow_up_at' => 'datetime',
        ];
    }

    /**
     * Orders matching what staff typed: order number (whole or its ending), phone, or customer name.
     * Used by the Orders list and the top bar live search, so both always agree.
     *
     * @param  Builder<Order>  $query
     */
    public function scopeMatching(Builder $query, string $term): void
    {
        $term = trim($term);
        if ($term === '') {
            return;
        }
        $phone = Phone::normalize($term);
        $like = addcslashes($term, '%_\\');

        $query->where(fn (Builder $q) => $q
            ->where('order_number', strtoupper($term))
            ->orWhere('order_number', 'like', '%'.strtoupper($like))
            ->when($phone, fn (Builder $q) => $q->orWhere('shipping_phone', $phone))
            ->orWhere('shipping_name', 'like', '%'.$like.'%'));
    }

    /** Sold at the counter: no SMS, courier, order sync or ad events; it has no address and maybe no phone. */
    public function isCounterSale(): bool
    {
        return $this->source === self::COUNTER;
    }

    /** Orders built in memory know it too, not only those read from the database. */
    protected $attributes = ['handover' => Handover::DELIVERY, 'owed_off' => 0];

    /** False when the customer collects it or sits at a table: no address, delivery charge or courier. Counter sales count as delivery here. */
    public function isDelivery(): bool
    {
        return $this->handover === Handover::DELIVERY;
    }

    /**
     * The usual next steps of this order. One that is collected is never "on the way": it is ready, then handed over.
     *
     * @return list<OrderStatus>
     */
    public function nextSteps(): array
    {
        if ($this->isCounterSale()) {
            return []; // only Counter\CounterReturns changes it
        }
        $steps = $this->status->transitions();
        if ($this->isDelivery()) {
            return $steps;
        }

        return match ($this->status) {
            OrderStatus::Confirmed, OrderStatus::Processing => [OrderStatus::ReadyToShip, OrderStatus::Delivered, ...array_slice($steps, 1)],
            OrderStatus::ReadyToShip => [OrderStatus::Delivered, ...array_slice($steps, 1)],
            OrderStatus::Delivered, OrderStatus::PartialDelivered => [OrderStatus::Returned],
            default => $steps,
        };
    }

    public function canMoveTo(OrderStatus $to): bool
    {
        return in_array($to, $this->nextSteps(), true);
    }

    /** How the customer gets it, for staff: "Delivery", "Collect from the shop", "Table 4". */
    public function handoverText(): string
    {
        return $this->handover === Handover::TABLE && $this->table_name !== null ? 'Table '.$this->table_name : Handover::label($this->handover);
    }

    /** The chosen time: "Tomorrow, 4:00 pm – 6:00 pm", or null for as soon as possible. */
    public function wantedText(): ?string
    {
        return $this->wanted_from && $this->wanted_until ? Clock::day($this->wanted_from).', '.Clock::range($this->wanted_from, $this->wanted_until) : null;
    }

    /** A status in words that fit this order (staff). */
    public function stepLabel(?OrderStatus $status = null): string
    {
        $status ??= $this->status;

        return $this->isDelivery() ? $status->label() : match ($status) {
            OrderStatus::ReadyToShip => match ($this->handover) {
                Handover::TABLE => 'Ready to serve', Handover::VISIT, Handover::ONLINE => 'Ready', default => 'Ready to collect',
            },
            OrderStatus::Delivered => match ($this->handover) {
                Handover::ONLINE => 'Sent online', Handover::VISIT => 'Done', default => 'Handed over',
            },
            default => $status->label(),
        };
    }

    /** The same for the customer (translated). */
    public function customerStepLabel(?OrderStatus $status = null): string
    {
        $status ??= $this->status;

        return $this->isDelivery() ? $status->customerLabel() : match ($status) {
            OrderStatus::ReadyToShip => $this->handover === Handover::PICKUP ? __('Ready to collect') : __('Ready'),
            OrderStatus::Delivered => match ($this->handover) {
                Handover::TABLE => __('Served'), Handover::ONLINE => __('Sent online'), Handover::VISIT => __('Done'), default => __('Collected'),
            },
            default => $status->customerLabel(),
        };
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Someone who works in one branch sees only its orders. Use it wherever staff open or list orders.
     *
     * @param  Builder<Order>  $query
     */
    public function scopeSeenBy(Builder $query, ?User $user): void
    {
        if ($branch = Branches::of($user)) {
            $query->where($this->qualifyColumn('branch_id'), $branch->key());
        }
    }

    /** @return BelongsTo<User, $this> */
    public function rider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rider_id');
    }

    /** @return HasMany<OrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /** @return HasMany<OrderStatusHistory, $this> */
    public function history(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->orderBy('id');
    }

    /** @return HasMany<OrderNote, $this> */
    public function notes(): HasMany
    {
        return $this->hasMany(OrderNote::class)->latest('id');
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->latest('id');
    }

    /** @return HasMany<Shipment, $this> */
    public function shipments(): HasMany
    {
        return $this->hasMany(Shipment::class)->latest('id');
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /**
     * The staff member who entered the order in admin (null for shop checkouts).
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function discountGiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'staff_discount_by');
    }

    /** @return BelongsTo<User, $this> */
    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'edited_by');
    }

    /** @return BelongsTo<DeliveryZone, $this> */
    public function zone(): BelongsTo
    {
        return $this->belongsTo(DeliveryZone::class, 'delivery_zone_id');
    }

    /** What is taken at the door, at pickup or online now. Nothing for an order on account. */
    public function amountDue(): int
    {
        return $this->onAccount() ? 0 : max(0, $this->total - $this->paid_amount);
    }

    /** Payment method of an approved customer who pays later (App\Domain\Credit\CustomerCredit). */
    public const ACCOUNT = 'account';

    public function onAccount(): bool
    {
        return $this->payment_method === self::ACCOUNT;
    }

    /** What the customer has to pay for this order, now or later, after goods that came back. */
    public function bill(): int
    {
        return max(0, $this->total - $this->owed_off);
    }

    /** Still to pay later on an order on account. */
    public function owed(): int
    {
        return $this->onAccount() && ! $this->status->isVoid() ? max(0, $this->bill() - $this->paid_amount) : 0;
    }

    /** Only for orders on account: other payments go through PaymentService. */
    public function setPaid(int $paid): void
    {
        $this->forceFill(['paid_amount' => $paid, 'payment_status' => match (true) {
            $paid >= $this->bill() => 'paid', $paid > 0 => 'partial', default => 'unpaid',
        }])->save();
    }

    /** The payment method in plain words, except cash on delivery, which depends on the page. */
    public function methodName(): string
    {
        return $this->onAccount() ? 'On account' : Str::headline((string) $this->payment_method);
    }

    /** Order statuses that will never be sent: money paid for them belongs to the customer. */
    public const NEVER_SENT = ['cancelled', 'duplicate', 'fraud'];

    /** Statuses where the customer can no longer pay online: closed, or the courier already has the amount to collect. */
    public const NO_ONLINE_PAYMENT = ['cancelled', 'duplicate', 'fraud', 'ready_to_ship', 'shipped', 'delivered', 'partial_delivered', 'failed_delivery', 'returning', 'returned'];

    /**
     * Money the shop holds and should give back (poisha): everything paid for an order that
     * will never be sent, or whatever was paid above the order total (e.g. paid twice).
     * Refunding it brings this back to zero.
     */
    public function refundDue(): int
    {
        return in_array($this->status->value, self::NEVER_SENT, true)
            ? (int) $this->paid_amount
            : max(0, (int) $this->paid_amount - $this->bill());
    }

    /**
     * Orders with money to give back (same rule as refundDue()).
     *
     * @param  Builder<Order>  $query
     */
    public function scopeOwedRefund(Builder $query): void
    {
        $query->where('paid_amount', '>', 0)->where(fn (Builder $q) => $q
            ->whereIn('status', self::NEVER_SENT)
            ->orWhereRaw('paid_amount + owed_off > total'));
    }

    public function acceptsOnlinePayment(): bool
    {
        return $this->amountDue() > 0 && ! in_array($this->status->value, self::NO_ONLINE_PAYMENT, true);
    }

    public function getRouteKeyName(): string
    {
        return 'order_number';
    }
}
