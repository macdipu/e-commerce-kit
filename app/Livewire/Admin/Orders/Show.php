<?php

namespace App\Livewire\Admin\Orders;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Catalog\Exceptions\InsufficientStock;
use App\Domain\Fraud\CourierSummary;
use App\Domain\Fraud\Models\RiskAssessment;
use App\Domain\Handover\GiveToCustomer;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderNote;
use App\Domain\Orders\OrderEditor;
use App\Domain\Orders\OrderStatusService;
use App\Domain\Orders\OrderWords;
use App\Domain\OrderSync\Models\OrderSyncRecord;
use App\Domain\OrderSync\OrderSync;
use App\Domain\Payments\Gateways\PaymentException;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\Refund;
use App\Domain\Payments\PaymentService;
use App\Domain\Reports\DashboardStats;
use App\Domain\Riders\Deliveries;
use App\Domain\Settings\AppMode;
use App\Domain\Shipping\CourierManager;
use App\Domain\Shipping\Couriers\CourierException;
use App\Domain\Shipping\Enums\ShipmentStatus;
use App\Domain\Shipping\Models\Shipment;
use App\Domain\Shipping\ShipmentService;
use App\Domain\ShopTypes\Modules;
use App\Domain\Support\Money;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

#[Layout('layouts::admin')]
class Show extends Component
{
    #[Locked]
    public int $orderId;

    public string $statusNote = '';

    /** A status that needs one more answer first (Scheduled: date, Returned: good or damaged). */
    public string $askStatus = '';

    public bool $askCorrection = false;

    public string $followUpAt = '';

    public string $returnCondition = 'restock';

    /** "Correct status": move to any status to fix a mistake. */
    public string $correctTo = '';

    public string $note = '';

    public string $cancelReason = '';

    public ?int $assignTo = null;

    /** True while the products / customer / charges are being edited right on this page. */
    public bool $editing = false;

    public ?string $notice = null;

    public function startEdit(): void
    {
        $this->authorize(P::EditOrders->value);
        $this->notice = null;
        $this->editing = OrderEditor::isEditable($this->order());
    }

    #[On('order-edit-closed')]
    public function stopEdit(?string $message = null): void
    {
        $this->editing = false;
        $this->notice = $message;
    }

    public function mount(Order $order): void
    {
        $this->authorize(P::ManageOrders->value);
        abort_unless(Order::query()->seenBy(auth()->user())->whereKey($order->id)->exists(), 404); // another branch's order
        $this->orderId = $order->id;
        $this->assignTo = $order->assigned_to;
    }

    private function order(): Order
    {
        return Order::query()->seenBy(auth()->user())->findOrFail($this->orderId);
    }

    /** Cancelling asks for a reason first (Settings → Order management); choosing one is optional. */
    public function askCancel(): void
    {
        $this->authorize(P::UpdateOrderStatus->value);
        $this->reset('cancelReason', 'askCorrection');
        $this->askStatus = OrderStatus::Cancelled->value;
        $this->resetErrorBag();
    }

    /** Put one of the shop's own labels on the order, or take it off. Never touches status, stock or money. */
    public function toggleLabel(string $label, AuditLogger $audit): void
    {
        $this->authorize(P::UpdateOrderStatus->value);
        DB::transaction(function () use ($label, $audit) {
            $order = Order::query()->seenBy(auth()->user())->lockForUpdate()->findOrFail($this->orderId);
            $old = $order->labels ?? [];
            $has = in_array($label, $old, true);
            // A label deleted from the settings can still be taken off, but not put on.
            abort_unless($has || in_array($label, OrderWords::labels(), true), 422);
            $new = $has ? array_values(array_diff($old, [$label])) : [...$old, $label];
            $order->forceFill(['labels' => $new ?: null])->save();
            $audit->log('order.labels_changed', $order, ['labels' => $old], ['labels' => $new]);
        });
    }

    public function changeStatus(string $status, OrderStatusService $service, bool $correction = false): void
    {
        $this->authorize(P::UpdateOrderStatus->value);
        $target = OrderStatus::tryFrom($status) ?? abort(422);
        $this->validate(['statusNote' => ['nullable', 'string', 'max:500']]);

        // Scheduled and Returned need one more answer: show the small form first.
        $needsAnswer = in_array($target, [OrderStatus::Scheduled, OrderStatus::Returned], true);
        if ($needsAnswer && ($this->askStatus !== $target->value || $this->askCorrection !== $correction)) {
            $this->askStatus = $target->value;
            $this->askCorrection = $correction;
            $this->followUpAt = $this->followUpAt ?: now()->addDay()->setTime(10, 0)->format('Y-m-d\TH:i');
            $this->returnCondition = 'restock';
            $this->resetErrorBag();

            return;
        }

        if ($target === OrderStatus::Scheduled) {
            $this->validate(['followUpAt' => ['required', 'date', 'after:now']], ['followUpAt.after' => 'Pick a date and time in the future.']);
        }
        if ($target === OrderStatus::Returned) {
            $this->validate(['returnCondition' => ['required', Rule::in(OrderStatusService::RETURN_CONDITIONS)]]);
        }

        $note = trim($this->statusNote);
        if ($target === OrderStatus::Cancelled && $this->cancelReason !== '') {
            $this->validate(['cancelReason' => [Rule::in(OrderWords::reasons())]], ['cancelReason.in' => 'Choose a reason from the list.']);
            $note = trim('Reason: '.$this->cancelReason.'. '.$note);
        }

        try {
            $service->transition(
                $this->order(), $target, auth()->user(), $note ?: null,
                correction: $correction,
                followUpAt: $target === OrderStatus::Scheduled ? Carbon::parse($this->followUpAt) : null,
                returnCondition: $target === OrderStatus::Returned ? $this->returnCondition : 'restock',
            );
        } catch (InvalidArgumentException $e) {
            $this->addError('status', $e->getMessage());

            return;
        } catch (InsufficientStock $e) {
            $this->addError('status', 'Not enough stock to re-open this order: '.$e->getMessage());

            return;
        }

        $this->reset('statusNote', 'askStatus', 'askCorrection', 'followUpAt', 'correctTo', 'cancelReason');
        $this->returnCondition = 'restock';
        $this->dispatch('hs-toast', message: 'Status changed to '.$target->label().'.');
    }

    /** Fix a wrong status: any status is allowed (stock still moves correctly). */
    public function correctStatus(OrderStatusService $service): void
    {
        $this->authorize(P::UpdateOrderStatus->value);
        $this->validate(['correctTo' => ['required', Rule::enum(OrderStatus::class)]], ['correctTo.required' => 'Choose the right status.']);
        $this->changeStatus($this->correctTo, $service, correction: true);
    }

    public function cancelAsk(): void
    {
        $this->reset('askStatus', 'askCorrection', 'cancelReason');
    }

    /** Log a confirmation call. An unanswered call on a pending order marks it "Call not received". */
    public function logCall(string $outcome, OrderStatusService $service): void
    {
        $this->authorize(P::ManageOrders->value);
        if (! in_array($outcome, ['answered', 'no_answer', 'switched_off', 'wrong_number'], true)) {
            return;
        }

        $order = $this->order();
        $order->forceFill([
            'confirmation_attempts' => $order->confirmation_attempts + 1,
            'last_contacted_at' => now(),
        ])->save();

        $labels = ['answered' => 'Call answered', 'no_answer' => 'No answer', 'switched_off' => 'Phone switched off', 'wrong_number' => 'Wrong number'];
        OrderNote::query()->create([
            'order_id' => $order->id,
            'user_id' => auth()->id(),
            'type' => 'call',
            'body' => $labels[$outcome].' (attempt '.$order->confirmation_attempts.')',
        ]);

        if ($outcome !== 'answered' && $order->status === OrderStatus::Pending && auth()->user()->can(P::UpdateOrderStatus->value)
            && ! app(OrderSync::class)->manages($order)) {
            $service->transition($order, OrderStatus::NoAnswer, auth()->user(), $labels[$outcome]);
        }
    }

    /** The customer is at the shop: take what is left to pay and hand the order over, in one step. */
    public function handOver(GiveToCustomer $give): void
    {
        $this->authorize(P::UpdateOrderStatus->value);
        try {
            $give->handle($this->order(), auth()->user());
            $this->dispatch('hs-toast', message: 'Order handed over.');
        } catch (InvalidArgumentException|InsufficientStock $e) {
            $this->addError('status', $e->getMessage());
        }
    }

    /** Give the order to one of the shop's own delivery staff; '' takes it back. */
    public function giveTo(string $riderId, Deliveries $deliveries): void
    {
        $this->authorize(P::ManageRiders->value);
        abort_unless(Modules::on('riders'), 404);
        $rider = $riderId !== '' ? User::query()->findOrFail((int) $riderId) : null;
        try {
            $deliveries->assign($this->order(), $rider);
            $this->dispatch('hs-toast', message: $rider ? 'Given to '.$rider->name.'.' : 'Taken back.');
        } catch (InvalidArgumentException $e) {
            $this->addError('courier', $e->getMessage());
        }
    }

    public string $courier = '';

    /**
     * Send the order to a courier. A new or held order is confirmed first ("Confirm & send"),
     * so staff do not need two steps after the confirmation call.
     */
    public function bookCourier(ShipmentService $shipments, CourierManager $couriers, OrderStatusService $service): void
    {
        $this->authorize(P::UpdateOrderStatus->value);
        $key = $this->courier ?: (string) $couriers->defaultKey();
        $order = $this->order();
        if (! $order->isDelivery()) {
            $this->addError('courier', 'The customer collects this order from the shop, so it needs no courier.');

            return;
        }
        $confirmedNow = false;
        if (! in_array($order->status, ShipmentService::BOOKABLE, true) && $order->status->canTransitionTo(OrderStatus::Confirmed)) {
            if (! isset($couriers->available()[$key])) {
                $this->addError('courier', 'Choose a courier that is set up.');

                return;
            }
            try {
                $service->transition($order, OrderStatus::Confirmed, auth()->user(), 'Confirmed to send to '.$couriers->driver($key)->label());
            } catch (InvalidArgumentException|InsufficientStock $e) {
                $this->addError('courier', 'Could not confirm the order: '.$e->getMessage());

                return;
            }
            $confirmedNow = true;
        }
        try {
            $shipments->book($order->refresh(), $key, auth()->user());
            $this->dispatch('hs-toast', message: ($confirmedNow ? 'Order confirmed and parcel' : 'Parcel').' booked with '.$couriers->driver($key)->label().'.');
        } catch (CourierException $e) {
            $this->addError('courier', ($confirmedNow ? 'The order is now confirmed, but the parcel was not booked. ' : '').$e->getMessage());
        }
    }

    /** Send the order to EcomDrive again after a failure. */
    public function retrySync(OrderSync $sync): void
    {
        $this->authorize(P::ManageOrders->value);
        $record = OrderSyncRecord::forOrder($this->orderId);
        if ($record && $record->canRetry()) {
            $sync->retry($record);
            $this->dispatch('hs-toast', message: 'Sending to '.($sync->driver()?->label() ?? 'order management').' again.');
        }
    }

    public function refreshShipment(int $shipmentId, ShipmentService $shipments): void
    {
        $this->authorize(P::ManageOrders->value);
        $shipment = Shipment::query()->where('order_id', $this->orderId)->findOrFail($shipmentId);
        try {
            $shipments->sync($shipment);
        } catch (CourierException $e) {
            $this->addError('courier', $e->getMessage());
        }
    }

    public function cancelShipment(int $shipmentId, ShipmentService $shipments): void
    {
        $this->authorize(P::UpdateOrderStatus->value);
        $shipment = Shipment::query()->where('order_id', $this->orderId)->findOrFail($shipmentId);
        try {
            $shipments->cancel($shipment, auth()->user());
        } catch (CourierException $e) {
            $this->addError('courier', $e->getMessage());
        }
    }

    public string $approveTrxId = '';

    public string $refundAmount = '';

    public string $reviewAmount = '';

    public string $refundReason = '';

    public function approvePayment(int $paymentId, PaymentService $payments): void
    {
        $this->authorize(P::UpdateOrderStatus->value);
        $this->validate(['approveTrxId' => ['required', 'string', 'max:40']], [], ['approveTrxId' => 'transaction ID']);
        $payment = Payment::query()->where('order_id', $this->orderId)->findOrFail($paymentId);
        try {
            $payments->approveManual($payment, auth()->user(), strtoupper(trim($this->approveTrxId)));
            $this->approveTrxId = '';
            $this->dispatch('hs-toast', message: 'Payment approved.');
        } catch (PaymentException $e) {
            $this->addError('payment', $e->getMessage());
        }
    }

    public function rejectPayment(int $paymentId, PaymentService $payments): void
    {
        $this->authorize(P::UpdateOrderStatus->value);
        $payment = Payment::query()->where('order_id', $this->orderId)->findOrFail($paymentId);
        try {
            $payments->rejectManual($payment, auth()->user(), 'Money not found in wallet statement');
        } catch (PaymentException $e) {
            $this->addError('payment', $e->getMessage());
        }
    }

    public function checkPayment(int $paymentId, PaymentService $payments): void
    {
        $this->authorize(P::ManageOrders->value);
        $payment = Payment::query()->where('order_id', $this->orderId)->findOrFail($paymentId);
        $payments->process($payment, null, 'reconcile');
    }

    /** A payment that needs a review: the money (this amount) is in the gateway account. */
    public function acceptReviewedPayment(int $paymentId, PaymentService $payments): void
    {
        $this->authorize(P::ManagePaymentGateways->value);
        $this->validate(['reviewAmount' => ['required', 'regex:/^\d{1,7}(\.\d{1,2})?$/']], [], ['reviewAmount' => 'amount']);
        $payment = Payment::query()->where('order_id', $this->orderId)->findOrFail($paymentId);
        try {
            $payments->acceptReviewed($payment, Money::toPoisha($this->reviewAmount), auth()->user());
            $this->reset('reviewAmount');
            $this->dispatch('hs-toast', message: 'Payment recorded.');
        } catch (PaymentException $e) {
            $this->addError('payment', $e->getMessage());
        }
    }

    public function closeReviewedPayment(int $paymentId, PaymentService $payments): void
    {
        $this->authorize(P::ManagePaymentGateways->value);
        $payment = Payment::query()->where('order_id', $this->orderId)->findOrFail($paymentId);
        try {
            $payments->closeReviewed($payment, auth()->user());
            $this->dispatch('hs-toast', message: 'Payment closed as not received.');
        } catch (PaymentException $e) {
            $this->addError('payment', $e->getMessage());
        }
    }

    public function refundPayment(int $paymentId, PaymentService $payments): void
    {
        $this->authorize(P::ManagePaymentGateways->value);
        $this->validate([
            'refundAmount' => ['required', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
            'refundReason' => ['required', 'string', 'max:255'],
        ]);
        $payment = Payment::query()->where('order_id', $this->orderId)->findOrFail($paymentId);
        try {
            $refund = $payments->refund($payment, Money::toPoisha($this->refundAmount), trim($this->refundReason), auth()->user());
            $this->reset('refundAmount', 'refundReason');
            if ($refund->status === 'processing') {
                $this->addError('payment', 'The gateway did not confirm this refund. Check its merchant panel, then mark the refund as sent or not sent below.');
            } else {
                $this->dispatch('hs-toast', message: 'Refund recorded.');
            }
        } catch (PaymentException $e) {
            $this->addError('payment', $e->getMessage());
        }
    }

    /** Staff looked an unclear refund up in the gateway's merchant panel. */
    public function settleRefund(int $refundId, bool $sent, PaymentService $payments): void
    {
        $this->authorize(P::ManagePaymentGateways->value);
        $refund = Refund::query()->whereHas('payment', fn ($q) => $q->where('order_id', $this->orderId))->findOrFail($refundId);
        try {
            $payments->settleRefund($refund, $sent, auth()->user());
            $this->dispatch('hs-toast', message: $sent ? 'Refund recorded.' : 'Refund marked as not sent. You can try it again.');
        } catch (PaymentException $e) {
            $this->addError('payment', $e->getMessage());
        }
    }

    public function addNote(): void
    {
        $this->authorize(P::ManageOrders->value);
        $this->validate(['note' => ['required', 'string', 'max:2000']]);

        OrderNote::query()->create(['order_id' => $this->orderId, 'user_id' => auth()->id(), 'body' => trim($this->note), 'type' => 'note']);
        $this->note = '';
    }

    public function assign(AuditLogger $audit): void
    {
        $this->authorize(P::ManageOrders->value);
        $this->validate(['assignTo' => ['nullable', 'integer', Rule::exists('users', 'id')->where('is_active', true)]]);

        $order = $this->order();
        $old = $order->assigned_to;
        $order->forceFill(['assigned_to' => $this->assignTo])->save();
        $audit->log('order.assigned', $order, ['assigned_to' => $old], ['assigned_to' => $this->assignTo]);
        $this->dispatch('hs-toast', message: 'Assignment saved.');
    }

    /** How each orders.source value is named on the order page. */
    public const SOURCES = ['web' => 'Website checkout', 'landing' => 'Landing page', 'phone' => 'Phone / Facebook order', 'admin' => 'Added by staff', 'agent' => 'AI agent (for the customer)', 'counter' => 'Counter sale', 'app' => 'Mobile app'];

    /**
     * One activity log for the order: what still has to happen on top, then everything that
     * happened (staff, customer, system and courier updates), newest first.
     *
     * @param  Collection<int, Shipment>  $shipments
     * @return list<array{at: ?Carbon, title: string, text: string, tone: string, icon: string}>
     */
    private function activity(Order $order, ?RiskAssessment $risk, Collection $shipments): array
    {
        $items = [['at' => $order->placed_at, 'title' => 'Order placed', 'text' => mb_strtolower(self::SOURCES[$order->source] ?? Str::headline((string) $order->source)), 'tone' => 'done', 'icon' => 'cart']];

        if ($risk) {
            $high = $risk->score >= DashboardStats::riskyFrom();
            $items[] = ['at' => $risk->created_at, 'title' => $high ? 'Fraud check: high risk' : 'Fraud check passed', 'text' => 'risk score '.$risk->score.' / 100', 'tone' => $high ? 'bad' : 'done', 'icon' => 'shield-check'];
        }
        // Status changes the courier caused are shown once, as the courier's own update below.
        $courierNotes = $shipments->map(fn (Shipment $sh) => ucfirst($sh->courier).': ')->unique()->all();
        foreach ($order->history as $h) {
            if ($h->from_status === null) {
                continue; // the first entry is the order being placed
            }
            if ($h->user_id === null && $h->note !== null && Str::startsWith($h->note, $courierNotes)) {
                continue;
            }
            $items[] = [
                'at' => $h->created_at,
                'title' => $order->stepLabel($h->to_status),
                'text' => collect(['from '.mb_strtolower($h->from_status->label()), $h->user->name ?? 'customer or system', $h->note ? '“'.$h->note.'”' : null])->filter()->implode(' · '),
                'tone' => $h->to_status->isVoid() || $h->to_status === OrderStatus::FailedDelivery ? 'bad' : 'done',
                'icon' => 'check',
            ];
        }
        foreach ($order->notes as $n) {
            $items[] = [
                'at' => $n->created_at,
                'title' => $n->type === 'call' ? 'Call: '.$n->body : 'Note',
                'text' => collect([$n->type === 'call' ? null : $n->body, $n->user->name ?? 'System'])->filter()->implode(' · '),
                'tone' => 'note',
                'icon' => $n->type === 'call' ? 'phone' : 'chat',
            ];
        }
        foreach ($shipments as $sh) {
            $courier = Str::headline($sh->courier);
            if ($sh->booked_at) {
                $items[] = ['at' => $sh->booked_at, 'title' => 'Parcel booked with '.$courier, 'text' => trim('consignment '.$sh->consignment_id.($sh->is_active ? '' : ' · cancelled')), 'tone' => $sh->is_active ? 'done' : 'note', 'icon' => 'truck'];
            }
            // Every update from the courier (webhook or status check) for this parcel. Webhooks are
            // only stored when both the consignment ID and our order number match (CourierWebhookController).
            foreach ($sh->events as $e) {
                if ($e->source === 'booking') {
                    continue; // already shown as "Parcel booked with …"
                }
                $whereabouts = $e->status === ShipmentStatus::Unknown;
                $items[] = [
                    'at' => $e->occurred_at,
                    'title' => $courier.': '.($whereabouts ? ($e->message ?? $e->raw_status ?? 'update') : $e->status->label()),
                    'text' => collect([
                        $whereabouts ? null : $e->message,
                        'consignment '.$sh->consignment_id,
                        match ($e->source) {
                            'webhook' => 'sent by '.$courier, 'manual' => 'by staff', default => 'status check'
                        },
                    ])->filter()->implode(' · '),
                    'tone' => match ($e->status) {
                        ShipmentStatus::Delivered, ShipmentStatus::PartialDelivered => 'done',
                        ShipmentStatus::FailedAttempt, ShipmentStatus::Returned, ShipmentStatus::Cancelled => 'bad',
                        default => 'note',
                    },
                    'icon' => 'truck',
                ];
            }
        }
        // Newest first: the latest few show, older ones open with "See more".
        usort($items, fn ($a, $b) => ($b['at']?->getTimestamp() ?? 0) <=> ($a['at']?->getTimestamp() ?? 0));

        // Still to happen: on top, above the newest record.
        $todo = [];
        if ($order->status->needsConfirmation()) {
            $todo[] = ['at' => null, 'title' => $order->status === OrderStatus::Scheduled && $order->follow_up_at ? 'Follow up on '.$order->follow_up_at->format('d M, g:i a') : 'Waiting for confirmation call', 'text' => $order->assignee ? 'assigned to '.$order->assignee->name : 'call the customer to confirm', 'tone' => 'todo', 'icon' => 'phone'];
        }
        if (! $order->status->isFinal() && ! $shipments->contains('is_active', true) && ! in_array($order->status, [OrderStatus::Shipped, OrderStatus::FailedDelivery, OrderStatus::Returning], true) && $order->isDelivery()) {
            $todo[] = ['at' => null, 'title' => 'Courier booking', 'text' => $order->status->needsConfirmation() ? 'after confirmation' : 'book the parcel', 'tone' => 'todo', 'icon' => 'truck'];
        }

        return [...$todo, ...$items];
    }

    public function render(): View
    {
        $order = Order::query()->seenBy(auth()->user())->with([
            'items.product.primaryImage', 'items.variant.image', 'history.user:id,name', 'notes.user:id,name',
            'customer', 'assignee:id,name', 'zone',
        ])->findOrFail($this->orderId);

        $user = auth()->user();
        $sync = app(OrderSync::class);
        $managed = $sync->manages($order);
        $editable = OrderEditor::isEditable($order);
        $mayEdit = $user->can(P::EditOrders->value);
        // Say why editing is closed instead of just hiding the button.
        $editBlocked = $mayEdit && ! $editable
            ? ($managed ? $sync->lockedMessage() : ($order->shipments()->where('is_active', true)->exists()
                ? 'This order can no longer be edited: the parcel is already booked with the courier. Cancel the parcel first to edit it.'
                : 'This order can no longer be edited because it is '.mb_strtolower($order->status->label()).'. Only orders that have not gone to the courier yet can be edited.'))
            : null;

        return view('livewire.admin.orders.show', [
            'order' => $order,
            'transitions' => $order->nextSteps(),
            'allStatuses' => OrderStatus::cases(),
            'labels' => array_values(array_unique([...OrderWords::labels(), ...($order->labels ?? [])])),
            'canLabel' => $user->can(P::UpdateOrderStatus->value),
            'cancelReasons' => OrderWords::reasons(),
            'canEdit' => $mayEdit && $editable,
            'editBlocked' => $editBlocked,
            'canUpdate' => $user->can(P::UpdateOrderStatus->value) && ! $managed,
            'managed' => $managed,
            'riders' => Modules::on('riders') && $user->can(P::ManageRiders->value) && $order->isDelivery() && in_array($order->status, Deliveries::OPEN, true) ? Deliveries::riders() : null,
            'syncRecord' => OrderSyncRecord::forOrder($order->id),
            'syncLabel' => $sync->driver(OrderSyncRecord::forOrder($order->id)?->provider)?->label() ?? 'EcomDrive',
            'canRetrySync' => $user->can(P::ManageOrders->value) && $sync->active(),
            'canSeePhone' => $user->can(P::ViewCustomerPhone->value),
            'canSeeCustomer' => $user->can(P::ManageCustomers->value),
            'staff' => User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'paymentAttempts' => Payment::query()->with('refunds')->where('order_id', $order->id)->latest('id')->get(),
            'canRefund' => $user->can(P::ManagePaymentGateways->value),
            'shipments' => $shipments = Shipment::query()->with('events')->where('order_id', $order->id)->latest('id')->get(),
            'allCouriers' => app(CourierManager::class)->drivers(),
            'couriers' => app(CourierManager::class)->available(),
            'defaultCourier' => app(CourierManager::class)->defaultKey(),
            'bookable' => in_array($order->status, ShipmentService::BOOKABLE, true),
            // New or held orders can be confirmed and sent in one step.
            'confirmable' => ! in_array($order->status, ShipmentService::BOOKABLE, true) && $order->status->canTransitionTo(OrderStatus::Confirmed),
            'canSetUpCouriers' => $user->can(P::ManageCourierIntegrations->value),
            'demoMode' => AppMode::isDemo(),
            'risk' => $risk = RiskAssessment::query()->where('order_id', $order->id)->latest('id')->first(),
            'riskyFrom' => DashboardStats::riskyFrom(),
            'watchFrom' => Index::watchFrom(),
            'canCheckCourier' => $canCheckCourier = $user->can(P::CheckCourierRecords->value),
            // Saved courier answers only: opening an order never uses a courier check.
            'courierSummary' => $canCheckCourier ? (CourierSummary::forPhones([(string) $order->shipping_phone])[(string) $order->shipping_phone] ?? null) : null,
            'activity' => $this->activity($order, $risk, $shipments),
            'sourceLabel' => self::SOURCES[$order->source] ?? Str::headline((string) $order->source),
            'otherOrders' => $order->customer
                ? Order::query()->seenBy(auth()->user())->where('customer_id', $order->customer_id)->whereKeyNot($order->id)->latest('placed_at')->limit(5)->get(['id', 'order_number', 'status', 'total', 'placed_at'])
                : collect(),
        ])->title('Order '.$order->order_number);
    }
}
