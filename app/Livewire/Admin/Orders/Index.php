<?php

namespace App\Livewire\Admin\Orders;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Catalog\Exceptions\InsufficientStock;
use App\Domain\Checkout\CheckoutRecovery;
use App\Domain\Checkout\Models\CheckoutSession;
use App\Domain\Fraud\CourierHistoryService;
use App\Domain\Fraud\CourierSummary;
use App\Domain\Fraud\RiskEngine;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderStatusService;
use App\Domain\Orders\OrderWords;
use App\Domain\OrderSync\Models\OrderSyncRecord;
use App\Domain\OrderSync\OrderSync;
use App\Domain\Reports\DashboardStats;
use App\Domain\Shipping\CourierManager;
use App\Domain\Shipping\Couriers\CourierException;
use App\Domain\Shipping\ShipmentService;
use App\Domain\Support\Money;
use App\Domain\Support\Phone;
use App\Livewire\Admin\Customers\Concerns\SendsCustomerSms;
use App\Models\User;
use App\Support\Export\CsvDownload;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\RateLimiter;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

#[Layout('layouts::admin')]
#[Title('Orders')]
class Index extends Component
{
    use SendsCustomerSms;
    use WithPagination;

    /** The "Incomplete" tab: unfinished checkouts (not orders). Staff call them and confirm the order, or mark them. */
    public const INCOMPLETE = 'incomplete';

    /** Incomplete tab: which follow-up state to show (CheckoutRecovery::STATUSES). */
    #[Url(except: 'open')]
    public string $lead = 'open';

    /** Incomplete tab: where the customer stopped (CheckoutSession::STEPS). */
    #[Url(except: '')]
    public string $step = '';

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $status = '';

    /** A dashboard "To do" group (several statuses together): confirm, hold, book, failed or risky. */
    #[Url(except: '')]
    public string $queue = '';

    #[Url(except: '')]
    public string $from = '';

    #[Url(except: '')]
    public string $to = '';

    #[Url(except: '')]
    public string $assigned = '';

    /** One of the shop's own order labels. */
    #[Url(except: '')]
    public string $label = '';

    /** "high": open orders at or above the risky score (the Attention "High fraud risk" link). */
    #[Url(except: '')]
    public string $risk = '';

    /** Date range: '' (any time), today, 7d, 30d, 90d or custom (uses from / to). */
    #[Url(except: '')]
    public string $range = '';

    /** newest, oldest, total_high, total_low or risk. */
    #[Url(except: 'newest')]
    public string $sort = 'newest';

    public const RANGES = ['' => 'Any time', 'today' => 'Today', '7d' => 'Last 7 days', '30d' => 'Last 30 days', '90d' => 'Last 90 days', 'custom' => 'Custom dates'];

    public const SORTS = ['newest' => 'Newest', 'oldest' => 'Oldest', 'total_high' => 'Highest total', 'total_low' => 'Lowest total', 'risk' => 'Highest risk'];

    /**
     * Order list layouts each staff member can pick (saved for them). "table" is the default.
     * All of them show the same facts and buttons (OrderRows); only the arrangement differs.
     */
    public const LAYOUTS = [
        'table' => 'Table',
        'compact' => 'Compact list',
        'rail' => 'Action rail',
        'call' => 'Call centre',
        'strip' => 'Labelled strip',
        'edge' => 'Risk colour edge',
    ];

    public string $layout = 'table';

    /** @var list<int> */
    public array $selected = [];

    public string $bulkStatus = '';

    /** order id => why its courier record could not be fetched (shown under its "Check record" button) */
    public array $courierErrors = [];

    /**
     * "Check record" on a row: ask the couriers about this order's phone right here; the saved answer
     * then shows as the success ring on every row with that number (no page change).
     */
    public function checkCourier(int $orderId, CourierHistoryService $service, AuditLogger $audit): void
    {
        $this->authorize(P::CheckCourierRecords->value);
        $this->askCouriers($orderId, fn () => Order::query()->seenBy(auth()->user())->whereKey($orderId)->value('shipping_phone'), 'orders list', $service, $audit);
    }

    /** "Check record" on the Incomplete tab: the same courier check, for the phone a checkout left. */
    public function leadCheckCourier(int $id, CourierHistoryService $service, AuditLogger $audit): void
    {
        $this->authorize(P::ManageIncompleteCheckouts->value);
        $this->authorize(P::CheckCourierRecords->value);
        $this->askCouriers($id, fn () => CheckoutSession::query()->whereKey($id)->value('phone'), 'incomplete checkouts', $service, $audit);
    }

    /** @param  \Closure(): mixed  $phoneOf */
    private function askCouriers(int $rowId, \Closure $phoneOf, string $from, CourierHistoryService $service, AuditLogger $audit): void
    {
        unset($this->courierErrors[$rowId]);

        $limiter = 'courier-check:'.auth()->id(); // same guard as the Courier check page
        if (RateLimiter::tooManyAttempts($limiter, 30)) {
            $this->courierErrors[$rowId] = 'Too many checks. Wait a minute.';

            return;
        }
        RateLimiter::hit($limiter, 60);

        $phone = (string) $phoneOf();
        if ($phone === '') {
            return;
        }
        $lookup = $service->lookup($phone);
        $audit->log('customer.courier_checked', null, [], ['phone' => Phone::mask($phone), 'from' => $from]);

        if ($lookup['records'] === []) {
            $this->courierErrors[$rowId] = $lookup['unavailable'] === []
                ? 'No courier is set up.'
                : 'Couriers did not answer. Try again later.';
        }
    }

    /** Statuses that need an answer per order (a date, or good/damaged), so not in bulk. */
    private const ONE_BY_ONE = [OrderStatus::Scheduled, OrderStatus::Returned];

    public function mount(): void
    {
        $this->authorize(P::ManageOrders->value);
        $saved = self::preferences(auth()->user())['orders_layout'] ?? null;
        $this->layout = is_string($saved) && isset(self::LAYOUTS[$saved]) ? $saved : 'table';
    }

    /** "Layout" menu: switch this staff member's order list layout and remember it for them. */
    public function setLayout(string $key): void
    {
        $this->authorize(P::ManageOrders->value);
        if (! isset(self::LAYOUTS[$key])) {
            $this->layout = 'table'; // a made-up value from the browser falls back to the default

            return;
        }
        $this->layout = $key;
        $user = auth()->user();
        $user->forceFill(['preferences' => [...self::preferences($user), 'orders_layout' => $key]])->save();
    }

    /** The staff member's saved screen choices (empty when none, or when the column was not loaded). */
    private static function preferences(User $user): array
    {
        return array_key_exists('preferences', $user->getAttributes()) ? (array) $user->preferences : [];
    }

    public function updated(string $property): void
    {
        if ($property === 'layout') {
            $this->setLayout($this->layout);

            return;
        }
        if ($property === 'status') {
            $this->queue = '';
        }
        if ($property === 'range' && $this->range !== 'custom') {
            $this->from = $this->to = '';
        }
        if (in_array($property, ['search', 'status', 'queue', 'from', 'to', 'assigned', 'label', 'risk', 'range', 'sort', 'lead', 'step'], true)) {
            $this->resetPage();
            $this->selected = [];
        }
    }

    public function applyBulkStatus(OrderStatusService $service): void
    {
        $this->authorize(P::UpdateOrderStatus->value);
        $target = OrderStatus::tryFrom($this->bulkStatus);
        if (! $target || ! $this->selected || in_array($target, self::ONE_BY_ONE, true)) {
            return;
        }

        $done = 0;
        $skipped = [];
        foreach (Order::query()->seenBy(auth()->user())->whereIn('id', array_map('intval', $this->selected))->get() as $order) {
            try {
                $service->transition($order, $target, auth()->user(), 'Bulk update');
                $done++;
            } catch (\Throwable $e) {
                $skipped[] = $order->order_number;
            }
        }

        $this->selected = [];
        $this->bulkStatus = '';
        $this->toast("{$done} order(s) updated.".($skipped ? ' Skipped (not allowed from their current status or out of stock): '.implode(', ', $skipped) : ''));
    }

    /** The selection bar's "Confirm" button: the same checked bulk move, to Confirmed. */
    public function bulkConfirm(OrderStatusService $service): void
    {
        $this->bulkStatus = OrderStatus::Confirmed->value;
        $this->applyBulkStatus($service);
    }

    /** Courier for "Send to courier" (row button and bulk); empty = the default courier. */
    public string $sendCourier = '';

    public function bulkBook(ShipmentService $shipments, CourierManager $couriers): void
    {
        $this->authorize(P::UpdateOrderStatus->value);
        $courier = $this->pickedCourier($couriers);
        if (! $courier || ! $this->selected) {
            $this->toast('No courier is connected.');

            return;
        }
        $result = $shipments->bookMany(Order::query()->seenBy(auth()->user())->whereIn('id', array_map('intval', $this->selected))->get(), $courier, auth()->user());
        $this->selected = [];
        $this->toast($result['booked'].' parcel(s) booked with '.$couriers->driver($courier)->label().'.'
            .($result['failed'] ? ' Not booked: '.collect($result['failed'])->map(fn ($m, $n) => $n.' ('.$m.')')->implode('; ') : ''));
    }

    /** "Send" on one confirmed order's row. */
    public function bookOne(int $orderId, ShipmentService $shipments, CourierManager $couriers): void
    {
        $this->authorize(P::UpdateOrderStatus->value);
        $courier = $this->pickedCourier($couriers);
        $order = Order::query()->seenBy(auth()->user())->findOrFail($orderId);
        if (! $courier) {
            $this->toast('No courier is connected.', true);

            return;
        }
        try {
            $shipment = $shipments->book($order, $courier, auth()->user());
            $this->toast($order->order_number.' booked with '.$couriers->driver($courier)->label().' ('.$shipment->consignment_id.').');
        } catch (CourierException $e) {
            $this->toast($order->order_number.' was not booked: '.$e->getMessage(), true);
        }
    }

    /** A short confirmation at the bottom of the screen (the list does not reload the page). */
    private function toast(string $message, bool $error = false): void
    {
        $this->dispatch('hs-toast', message: $message, error: $error);
    }

    /**
     * The one or two buttons each order row shows for its status, best first.
     * kind: status (moves to `to` through OrderStatusService), book (courier), label, invoice or open.
     *
     * @return list<array{label: string, kind: string, to?: string, style: string, confirm?: string, icon: string}>
     */
    public static function nextActions(OrderStatus $status, bool $delivers = true): array
    {
        if (! $delivers && $status === OrderStatus::ReadyToShip) {
            return [
                ['label' => 'Handed over', 'kind' => 'open', 'style' => 'primary', 'icon' => 'check'],
                ['label' => 'Cancel order', 'kind' => 'status', 'to' => OrderStatus::Cancelled->value, 'style' => 'danger', 'confirm' => 'Cancel this order? Its stock goes back to inventory.', 'icon' => 'x'],
            ];
        }
        $cancel = ['label' => 'Cancel order', 'kind' => 'status', 'to' => OrderStatus::Cancelled->value, 'style' => 'danger', 'confirm' => 'Cancel this order? Its stock goes back to inventory.'];
        $hold = ['label' => 'Hold', 'kind' => 'status', 'to' => OrderStatus::OnHold->value, 'style' => 'ghost'];
        $open = ['label' => 'View order', 'kind' => 'open', 'style' => 'ghost'];
        $invoice = ['label' => 'Invoice', 'kind' => 'invoice', 'style' => 'ghost'];

        $actions = match ($status) {
            OrderStatus::Pending, OrderStatus::NoAnswer, OrderStatus::PaymentPending, OrderStatus::PreOrder => [
                ['label' => 'Confirm order', 'kind' => 'status', 'to' => OrderStatus::Confirmed->value, 'style' => 'primary'], $hold, $cancel],
            OrderStatus::OnHold, OrderStatus::Scheduled => [
                ['label' => 'Resume order', 'kind' => 'status', 'to' => OrderStatus::Pending->value, 'style' => 'primary'], $cancel],
            OrderStatus::Confirmed => [
                ['label' => 'Book courier', 'kind' => 'book', 'style' => 'primary'],
                ['label' => $delivers ? 'Ready to ship' : 'Ready to collect', 'kind' => 'status', 'to' => OrderStatus::ReadyToShip->value, 'style' => 'ghost'], $cancel],
            OrderStatus::Processing => [
                ['label' => 'Mark packed', 'kind' => 'status', 'to' => OrderStatus::ReadyToShip->value, 'style' => 'primary'], $cancel],
            OrderStatus::ReadyToShip => [
                ['label' => 'Book courier', 'kind' => 'book', 'style' => 'primary'],
                ['label' => 'Print label', 'kind' => 'label', 'style' => 'primary'], $cancel],
            OrderStatus::Shipped => [['label' => 'Track parcel', 'kind' => 'open', 'style' => 'primary'], $invoice],
            OrderStatus::FailedDelivery => [
                ['label' => 'Retry delivery', 'kind' => 'status', 'to' => OrderStatus::Shipped->value, 'style' => 'primary'],
                ['label' => 'Return to shop', 'kind' => 'status', 'to' => OrderStatus::Returning->value, 'style' => 'ghost', 'confirm' => 'Mark this parcel as coming back to the shop?']],
            OrderStatus::Returning => [['label' => 'Mark returned', 'kind' => 'open', 'style' => 'primary'], $invoice],
            OrderStatus::Delivered, OrderStatus::PartialDelivered => [['label' => 'Invoice', 'kind' => 'invoice', 'style' => 'primary'], $open],
            OrderStatus::Returned => [['label' => 'View order', 'kind' => 'open', 'style' => 'primary'], $invoice],
            OrderStatus::Cancelled, OrderStatus::Duplicate, OrderStatus::Fraud => [
                ['label' => 'View order', 'kind' => 'open', 'style' => 'primary'],
                ['label' => 'Restore', 'kind' => 'status', 'to' => OrderStatus::Pending->value, 'style' => 'ghost', 'confirm' => 'Restore this order to Pending? Its stock is taken again.']],
        };

        // An icon for each button (the compact layouts show icons with the label as a tooltip).
        return array_map(function (array $a): array {
            $a['icon'] = $a['kind'] === 'status' ? self::moveIcon($a['to']) : match ($a['kind']) {
                'book' => 'truck',
                'label' => 'printer',
                'invoice' => 'file',
                default => 'external',
            };

            return $a;
        }, $actions);
    }

    /** Icon for a status button, by where it moves the order. */
    private static function moveIcon(string $to): string
    {
        return match ($to) {
            OrderStatus::Confirmed->value => 'check',
            OrderStatus::OnHold->value => 'pause',
            OrderStatus::Cancelled->value => 'x',
            OrderStatus::ReadyToShip->value => 'package',
            OrderStatus::Pending->value, OrderStatus::Returning->value => 'undo',
            default => 'truck',
        };
    }

    /** A row's status button. Only the move that row offers is accepted; the server checks the rest. */
    public function quickAction(int $orderId, string $to, OrderStatusService $service): void
    {
        $this->authorize(P::UpdateOrderStatus->value);
        $order = Order::query()->seenBy(auth()->user())->findOrFail($orderId);
        $allowed = collect(self::nextActions($order->status, $order->isDelivery()))->where('kind', 'status')->pluck('to')->all();
        $target = OrderStatus::tryFrom($to);
        if (! $target || ! in_array($target->value, $allowed, true)) {
            $this->toast($order->order_number.' has changed. Open it to see what can be done now.', true);

            return;
        }

        try {
            $service->transition($order, $target, auth()->user(), 'From the orders list');
        } catch (InvalidArgumentException $e) {
            $this->toast($order->order_number.': '.$e->getMessage(), true);

            return;
        } catch (InsufficientStock $e) {
            $this->toast($order->order_number.': not enough stock. '.$e->getMessage(), true);

            return;
        }
        $this->toast($order->order_number.' is now '.mb_strtolower($order->stepLabel($target)).'.');
    }

    /** Incomplete tab is shown only to staff who may see unfinished checkouts. */
    private function showingIncomplete(): bool
    {
        return $this->status === self::INCOMPLETE && auth()->user()->can(P::ManageIncompleteCheckouts->value);
    }

    /** Incomplete tab "No answer": called, did not pick up. Stays in the to-follow-up list with the time of the call. */
    public function leadNoAnswer(int $id, AuditLogger $audit): void
    {
        $this->authorize(P::ManageIncompleteCheckouts->value);
        $lead = CheckoutSession::query()->whereKey($id)->whereIn('status', CheckoutSession::OPEN_STATUSES)->first();
        if (! $lead) {
            $this->toast('This checkout has changed. It may already be an order.', true);

            return;
        }
        $lead->forceFill(['status' => 'contacted', 'contacted_by' => auth()->id(), 'contacted_at' => now()])->save();
        $audit->log('checkout.no_answer', $lead);
        $this->toast('Marked as called, no answer.');
    }

    /** Incomplete tab "Not interested": the customer said no. Leaves the to-follow-up list (can be brought back). */
    public function leadDeclined(int $id, AuditLogger $audit): void
    {
        $this->authorize(P::ManageIncompleteCheckouts->value);
        $lead = CheckoutSession::query()->whereKey($id)->whereIn('status', CheckoutSession::OPEN_STATUSES)->first();
        if (! $lead) {
            $this->toast('This checkout has changed. It may already be an order.', true);

            return;
        }
        $lead->forceFill(['status' => CheckoutSession::DECLINED, 'contacted_by' => auth()->id(), 'contacted_at' => now()])->save();
        $audit->log('checkout.declined', $lead);
        $this->toast('Marked as not interested.');
    }

    /** Bring a "Not interested" checkout back to the to-follow-up list. */
    public function leadReopen(int $id, AuditLogger $audit): void
    {
        $this->authorize(P::ManageIncompleteCheckouts->value);
        $done = CheckoutSession::query()->whereKey($id)->where('status', CheckoutSession::DECLINED)->update(['status' => 'contacted', 'updated_at' => now()]);
        if ($done) {
            $audit->log('checkout.reopened', CheckoutSession::query()->find($id));
            $this->toast('Back in the follow-up list.');
        }
    }

    /** @return Builder<CheckoutSession> the Incomplete tab's rows for the current filters */
    private function leadQuery(CheckoutRecovery $recovery): Builder
    {
        $step = array_key_exists($this->step, CheckoutSession::STEPS) ? $this->step : '';
        $lead = array_key_exists($this->lead, CheckoutRecovery::STATUSES) ? $this->lead : 'open';
        $period = array_key_exists($this->range, CheckoutRecovery::PERIODS) ? $this->range : 'all';

        return $recovery->query($this->search, $step, $period, $lead)
            ->when($this->range === 'custom' && $this->validDate($this->from), fn ($q) => $q->where('updated_at', '>=', $this->from.' 00:00:00'))
            ->when($this->range === 'custom' && $this->validDate($this->to), fn ($q) => $q->where('updated_at', '<=', $this->to.' 23:59:59'));
    }

    /** Incomplete tab "Export": the unfinished checkouts that match the filters, as a CSV file. */
    public function exportIncomplete(CheckoutRecovery $recovery, AuditLogger $audit): StreamedResponse
    {
        $this->authorize(P::ManageIncompleteCheckouts->value);
        $this->authorize(P::ExportCustomers->value);
        $query = $this->leadQuery($recovery)->with('order:id,order_number');
        $fullPhone = auth()->user()->can(P::ViewCustomerPhone->value);

        $audit->log('checkouts.exported', null, [], [
            'rows' => (clone $query)->count(), 'step' => $this->step ?: null, 'range' => $this->range ?: 'all', 'status' => $this->lead,
            'full_phone_numbers' => $fullPhone,
        ]);

        return CsvDownload::make('incomplete-checkouts', [
            'Name', 'Phone', 'Address', 'Products', 'Items', 'Cart value ('.Money::currency().')', 'Stopped at', 'Missing', 'Status', 'Order', 'Started', 'Last seen', 'Contacted at',
        ], $query->lazy(500), fn (CheckoutSession $s) => [
            $s->name,
            $fullPhone ? $s->phone : Phone::mask($s->phone),
            $s->address,
            collect((array) $s->items)->map(fn ($i) => ($i['quantity'] ?? 1).'× '.($i['name'] ?? ''))->implode(', '),
            $s->itemCount(),
            CsvDownload::taka($s->subtotal),
            $s->stoppedAtLabel(),
            implode(', ', $s->missing()),
            $s->status,
            $s->order?->order_number,
            $s->created_at->format('Y-m-d H:i'),
            $s->updated_at->format('Y-m-d H:i'),
            $s->contacted_at?->format('Y-m-d H:i'),
        ]);
    }

    /** Download the orders that match the current filters (all pages) as a CSV file. */
    public function export(AuditLogger $audit): StreamedResponse
    {
        $this->authorize(P::ExportOrders->value);
        $showPhone = auth()->user()->can(P::ViewCustomerPhone->value);
        // Rows are read in id order (CsvDownload chunks by id), so the list sort is dropped here.
        $query = $this->query()->reorder()->without(['customer', 'assignee', 'items.product', 'items.product.primaryImage', 'items.variant', 'items.variant.image'])
            ->with(['items:id,order_id,name,variant_title,quantity', 'shipments' => fn ($q) => $q->where('is_active', true)]);

        $audit->log('orders.exported', null, [], [
            'count' => (clone $query)->count(),
            'filters' => array_filter(['search' => trim($this->search), 'status' => $this->status, 'queue' => $this->queue, 'risk' => $this->risk, 'range' => $this->range, 'from' => $this->from, 'to' => $this->to, 'assigned' => $this->assigned, 'label' => $this->label]),
            'phones' => $showPhone ? 'full' : 'masked',
        ]);

        return CsvDownload::make('orders', [
            'Order', 'Placed', 'Status', 'Labels', 'Customer', 'Phone', 'Address', 'Thana', 'District', 'Products',
            'Subtotal', 'Discount', 'Delivery', 'Total', 'Paid', 'Payment method', 'Payment status', 'Source', 'Courier', 'Consignment', 'Risk score', 'Gift wrap', 'Delivery or pickup',
        ], $query, fn (Order $o) => [
            $o->order_number, $o->placed_at->format('Y-m-d H:i'), $o->status->label(), implode(', ', $o->labels ?? []), $o->shipping_name,
            $showPhone ? $o->shipping_phone : Phone::mask($o->shipping_phone),
            $o->shipping_address, $o->thana_name, $o->district_name,
            $o->items->map(fn ($i) => $i->name.($i->variant_title ? ' ('.$i->variant_title.')' : '').' x'.$i->quantity)->implode('; '),
            CsvDownload::taka($o->subtotal), CsvDownload::taka($o->discount_amount), CsvDownload::taka($o->delivery_charge),
            CsvDownload::taka($o->total), CsvDownload::taka($o->paid_amount), $o->payment_method, $o->payment_status, $o->source,
            $o->shipments->first()?->courier, $o->shipments->first()?->consignment_id, $o->risk_score, $o->is_gift ? CsvDownload::taka($o->gift_charge) : '', $o->handoverText(),
        ]);
    }

    private function pickedCourier(CourierManager $couriers): ?string
    {
        return isset($couriers->available()[$this->sendCourier]) ? $this->sendCourier : $couriers->defaultKey();
    }

    /** The dashboard "To do" groups, with the name shown above the list. */
    public const QUEUES = [
        'confirm' => 'Orders to confirm',
        'hold' => 'Orders on hold or waiting',
        'book' => 'Orders to book with a courier',
        'failed' => 'Failed deliveries',
        'risky' => 'Risky orders (ask for an advance)',
        'refund' => 'Orders with money to give back',
    ];

    /**
     * Same groups as the dashboard counts (DashboardStats), so the numbers match.
     *
     * @param  Builder<Order>  $q
     * @return Builder<Order>
     */
    private function applyQueue(Builder $q): Builder
    {
        return match ($this->queue) {
            'confirm' => $q->whereIn('status', DashboardStats::CONFIRM),
            'hold' => $q->whereIn('status', DashboardStats::HOLD),
            'book' => $q->whereIn('status', DashboardStats::BOOK),
            'failed' => $q->where('status', 'failed_delivery'),
            'risky' => $q->whereIn('status', [...DashboardStats::CONFIRM, ...DashboardStats::HOLD])->where('risk_score', '>=', DashboardStats::riskyFrom()),
            'refund' => $q->owedRefund(),
            default => $q,
        };
    }

    /** @return Builder<Order> */
    private function query(): Builder
    {
        return Order::query()->seenBy(auth()->user())->matching($this->search)
            ->with(['customer:id,orders_count,delivered_count,cancelled_count,returned_count', 'assignee:id,name', 'creator:id,name', 'discountGiver:id,name', 'editor:id,name',
                'items:id,order_id,product_id,product_variant_id,name,variant_title,quantity', 'items.product:id', 'items.product.primaryImage', 'items.variant:id,image_id', 'items.variant.image'])
            ->withCount('items')
            ->withExists(['shipments as has_parcel' => fn ($q) => $q->where('is_active', true)])
            ->with(['shipments' => fn ($q) => $q->where('is_active', true)->select(['id', 'order_id', 'courier', 'consignment_id', 'is_active', 'status'])])
            ->when($this->status !== '' && OrderStatus::tryFrom($this->status), fn ($q) => $q->where('status', $this->status))
            ->when(isset(self::QUEUES[$this->queue]), fn ($q) => $this->applyQueue($q))
            ->when($this->risk === 'high', fn ($q) => $q->whereIn('status', DashboardStats::OPEN)->where('risk_score', '>=', DashboardStats::riskyFrom()))
            ->when(isset(self::RANGES[$this->range]) && ! in_array($this->range, ['', 'custom'], true), fn ($q) => $q->where('placed_at', '>=', match ($this->range) {
                'today' => now()->startOfDay(),
                '7d' => now()->subDays(6)->startOfDay(),
                '30d' => now()->subDays(29)->startOfDay(),
                default => now()->subDays(89)->startOfDay(),
            }))
            ->when($this->validDate($this->from), fn ($q) => $q->where('placed_at', '>=', $this->from.' 00:00:00'))
            ->when($this->validDate($this->to), fn ($q) => $q->where('placed_at', '<=', $this->to.' 23:59:59'))
            ->when($this->label !== '', fn ($q) => $q->whereJsonContains('labels', $this->label))
            ->when($this->assigned === 'me', fn ($q) => $q->where('assigned_to', auth()->id()))
            ->when($this->assigned === 'none', fn ($q) => $q->whereNull('assigned_to'))
            ->when($this->sort === 'oldest', fn ($q) => $q->oldest('placed_at'))
            ->when($this->sort === 'total_high', fn ($q) => $q->orderByDesc('total')->latest('placed_at'))
            ->when($this->sort === 'total_low', fn ($q) => $q->orderBy('total')->latest('placed_at'))
            ->when($this->sort === 'risk', fn ($q) => $q->orderByRaw('risk_score is null')->orderByDesc('risk_score')->latest('placed_at'))
            ->when(! in_array($this->sort, ['oldest', 'total_high', 'total_low', 'risk'], true), fn ($q) => $q->latest('placed_at'));
    }

    /** A Y-m-d date from the URL; anything else is ignored. */
    private function validDate(string $value): bool
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 && strtotime($value) !== false;
    }

    public function render(): View
    {
        $counts = Order::query()->seenBy(auth()->user())->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');
        $incomplete = $this->showingIncomplete();
        $recovery = app(CheckoutRecovery::class);
        // The Incomplete tab lists unfinished checkouts instead of orders (same page size).
        $leads = $incomplete ? $this->leadQuery($recovery)->with(['order:id,order_number', 'contactedBy:id,name'])->paginate(10) : null;
        $orders = $incomplete ? new LengthAwarePaginator([], 0, 10) : $this->query()->paginate(10); // the design's page size
        // Saved courier answers only (no courier is asked): success ring, Carrybee name, Pathao rating, Steadfast record.
        $user = auth()->user();
        $canSeeCourier = $user->can(P::CheckCourierRecords->value);
        $courierKey = $this->pickedCourier(app(CourierManager::class));
        $sendTo = $courierKey ? app(CourierManager::class)->driver($courierKey)->label() : null;
        // Orders EcomDrive runs: their courier is booked there, so no "Send" button here.
        $managedIds = app(OrderSync::class)->enabled()
            ? OrderSyncRecord::query()->where('subject_type', OrderSyncRecord::ORDER)->whereIn('status', ['queued', 'sent'])
                ->whereIn('subject_id', $orders->getCollection()->pluck('id'))->pluck('subject_id')->map(fn ($id) => (int) $id)->all()
            : [];
        $courier = $canSeeCourier ? CourierSummary::forPhones($orders->getCollection()->pluck('shipping_phone')->map(fn ($p) => (string) $p)->all()) : [];
        $canUpdate = $user->can(P::UpdateOrderStatus->value);
        $canSeePhone = $user->can(P::ViewCustomerPhone->value);

        return view('livewire.admin.orders.index', [
            'orders' => $orders,
            'rows' => OrderRows::build($orders->getCollection(), [
                'managedIds' => $managedIds, 'canUpdate' => $canUpdate, 'canSeePhone' => $canSeePhone, 'canSeeCourier' => $canSeeCourier,
                'sendTo' => $sendTo, 'bookable' => ShipmentService::BOOKABLE, 'courier' => $courier,
                'riskyFrom' => DashboardStats::riskyFrom(), 'watchFrom' => self::watchFrom(),
            ]),
            'canSeeCourier' => $canSeeCourier,
            'courier' => $courier,
            'counts' => $counts,
            'statuses' => OrderStatus::cases(),
            'bulkStatuses' => array_values(array_filter(OrderStatus::cases(), fn (OrderStatus $s) => ! in_array($s, self::ONE_BY_ONE, true))),
            'incompleteCount' => auth()->user()->can(P::ManageIncompleteCheckouts->value)
                ? CheckoutSession::query()->whereIn('status', CheckoutSession::OPEN_STATUSES)->count() : null,
            'incomplete' => $incomplete,
            'leads' => $leads,
            'leadRows' => $leads ? LeadRows::build($leads->getCollection(), $canSeePhone, $canSeeCourier) : [],
            'leadStats' => $incomplete ? $recovery->stats() : null,
            'canExportLeads' => $incomplete && $user->can(P::ExportCustomers->value),
            'canSeePhone' => $canSeePhone,
            'canUpdate' => $canUpdate,
            'canCreate' => auth()->user()->can(P::CreateOrders->value),
            'sendCouriers' => array_map(fn ($d) => $d->label(), app(CourierManager::class)->available()),
            'sendTo' => $sendTo,
            'labels' => OrderWords::labels(),
            'staff' => User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'canExport' => auth()->user()->can(P::ExportOrders->value),
            'riskyFrom' => DashboardStats::riskyFrom(),
            'watchFrom' => self::watchFrom(),
            'riskCount' => Order::query()->seenBy(auth()->user())->whereIn('status', DashboardStats::OPEN)->where('risk_score', '>=', DashboardStats::riskyFrom())->count(),
        ]);
    }

    /** The risk score from which an order asks for a call (the first band stricter than "allow"). */
    public static function watchFrom(): int
    {
        $band = collect((array) RiskEngine::setting('bands'))->sortBy('min')->first(fn ($b) => ($b['action'] ?? 'allow') !== 'allow');

        return min((int) ($band['min'] ?? 30), DashboardStats::riskyFrom());
    }
}
