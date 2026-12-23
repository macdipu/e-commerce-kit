<?php

namespace App\Livewire\Admin\Orders;

use App\Domain\Access\Permission as P;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\ReturnedUnits;
use App\Domain\Returns\CustomerRequests;
use App\Domain\Returns\Models\CustomerRequest;
use App\Domain\Returns\Models\OrderReturn;
use App\Domain\Returns\ReturnedGoods;
use App\Domain\Returns\ReturnException;
use App\Domain\Support\Money;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** On the order page: what the customer asked for, and the items that came back. */
class Returns extends Component
{
    #[Locked]
    public int $orderId;

    /** @var array<int|string, string> request id => the shop's answer being typed */
    public array $replies = [];

    /** The "Items that came back" box is open. */
    #[Locked]
    public bool $receiving = false;

    /** The request these goods belong to; null when staff write a return down themselves. */
    #[Locked]
    public ?int $requestId = null;

    /** @var array<int|string, int|string> order item id => units in good condition */
    public array $good = [];

    /** @var array<int|string, int|string> order item id => damaged units */
    public array $damaged = [];

    public bool $exchange = false;

    public string $amount = '';

    public string $note = '';

    public function mount(Order $order): void
    {
        $this->authorize(P::ManageOrders->value);
        abort_unless(Order::query()->seenBy(auth()->user())->whereKey($order->id)->exists(), 404); // another branch's order
        $this->orderId = $order->id;
    }

    private function order(): Order
    {
        return Order::query()->seenBy(auth()->user())->with('items')->findOrFail($this->orderId);
    }

    private function request(int $id): CustomerRequest
    {
        return CustomerRequest::query()->where('order_id', $this->orderId)->with('items')->findOrFail($id);
    }

    public function approve(int $id, CustomerRequests $requests): void
    {
        $this->authorize(P::UpdateOrderStatus->value);
        $this->answer($id, fn (CustomerRequest $r, string $reply) => $requests->approve($r, $reply, auth()->user()));
    }

    public function refuse(int $id, CustomerRequests $requests): void
    {
        $this->authorize(P::UpdateOrderStatus->value);
        $this->answer($id, fn (CustomerRequest $r, string $reply) => $requests->refuse($r, $reply, auth()->user()));
    }

    /** @param callable(CustomerRequest, string): CustomerRequest $how */
    private function answer(int $id, callable $how): void
    {
        $this->validate(['replies.'.$id => ['nullable', 'string', 'max:500']], [], ['replies.'.$id => 'answer']);
        try {
            $request = $how($this->request($id), (string) ($this->replies[$id] ?? ''));
        } catch (ReturnException $e) {
            $this->addError('replies.'.$id, $e->getMessage());

            return;
        }
        $this->reload($request->typeLabel().' request: '.mb_strtolower($request->statusLabel()).'.');
    }

    /** Open "Items that came back", filled in from the request when there is one. */
    public function startReceive(?int $requestId = null): void
    {
        $this->authorize(P::UpdateOrderStatus->value);
        $this->cancelReceive();
        $left = array_filter(ReturnedUnits::left($this->order()));
        $request = $requestId ? $this->request($requestId) : null;
        $asked = $request ? $request->items->pluck('quantity', 'order_item_id')->all() : [];
        foreach ($left as $id => $n) {
            $this->good[$id] = min($n, (int) ($asked[$id] ?? 0));
            $this->damaged[$id] = 0;
        }
        $this->requestId = $request?->id;
        $this->exchange = $request?->type === 'exchange';
        $this->receiving = true;
    }

    /** Screen only. */
    public function cancelReceive(): void
    {
        $this->reset('receiving', 'requestId', 'good', 'damaged', 'exchange', 'amount', 'note');
        $this->resetErrorBag();
    }

    public function receive(ReturnedGoods $goods): void
    {
        $this->authorize(P::UpdateOrderStatus->value);
        if ($this->amount !== '') {
            $this->authorize(P::ManagePaymentGateways->value);
        }
        $this->validate([
            'good.*' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'damaged.*' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'amount' => ['nullable', 'regex:/^\d{1,7}(\.\d{1,2})?$/'],
            'note' => ['nullable', 'string', 'max:255'],
        ], ['good.*' => 'Enter whole numbers.', 'damaged.*' => 'Enter whole numbers.', 'amount.regex' => 'Enter an amount like 500 or 499.50.']);
        try {
            $goods->record($this->order(), $this->good, $this->damaged, $this->amount === '' ? 0 : Money::toPoisha($this->amount), $this->exchange, $this->note, auth()->user(), $this->requestId ? $this->request($this->requestId) : null);
        } catch (ReturnException $e) {
            $this->addError('receive', $e->getMessage());

            return;
        }
        $this->reload('Saved. Good items are back in stock.');
    }

    /** The whole page again: status, stock, payments and activity may all have changed. */
    private function reload(string $message): void
    {
        session()->flash('status', $message);
        $this->redirectRoute('admin.orders.show', $this->order(), navigate: true);
    }

    public function render(): View
    {
        $order = $this->order();
        $user = auth()->user();
        $units = [];
        if ($this->receiving) {
            foreach ($order->items as $item) {
                $units[$item->id] = max(0, (int) ($this->good[$item->id] ?? 0)) + max(0, (int) ($this->damaged[$item->id] ?? 0));
            }
        }

        return view('livewire.admin.orders.returns', [
            'order' => $order,
            'requests' => CustomerRequest::query()->where('order_id', $order->id)->with(['items.orderItem:id,name,variant_title', 'decider:id,name'])->latest('id')->get(),
            'returns' => OrderReturn::query()->where('order_id', $order->id)->with(['items.orderItem:id,name,variant_title', 'user:id,name'])->latest('id')->get(),
            'left' => $left = ReturnedGoods::possible($order) ? array_filter(ReturnedUnits::left($order)) : [],
            'canRecord' => $left !== [] && $user->can(P::UpdateOrderStatus->value),
            'canDecide' => $user->can(P::UpdateOrderStatus->value),
            'canMoney' => $user->can(P::ManagePaymentGateways->value),
            'canCreate' => $user->can(P::CreateOrders->value),
            'worth' => ReturnedGoods::worth($order, $units),
        ]);
    }
}
