<?php

namespace App\Livewire\Admin\Orders;

use App\Domain\Access\Permission as P;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Warranty\SerialNumbers;
use App\Domain\Warranty\WarrantyException;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** On the order page: serial numbers of what was sold, and until when the warranty runs. */
class Serials extends Component
{
    #[Locked]
    public int $orderId;

    /** @var array<int|string, string> order item id => numbers, one on each line */
    public array $lists = [];

    public function mount(Order $order): void
    {
        $this->authorize(P::ManageOrders->value);
        abort_unless(Order::query()->seenBy(auth()->user())->whereKey($order->id)->exists(), 404); // another branch's order
        $this->orderId = $order->id;
        $this->fillLists();
    }

    private function order(): Order
    {
        return Order::query()->seenBy(auth()->user())->with(['items.serials', 'items.product:id,has_serials'])->findOrFail($this->orderId);
    }

    private function fillLists(): void
    {
        $this->lists = $this->order()->items->mapWithKeys(fn (OrderItem $i) => [$i->id => $i->serials->whereNull('returned_at')->pluck('serial')->implode("\n")])->all();
    }

    public function save(int $itemId, SerialNumbers $serials): void
    {
        $this->authorize(P::ManageOrders->value);
        $this->validate(['lists.'.$itemId => ['nullable', 'string', 'max:20000']]);
        try {
            $serials->save($this->order()->items->findOrFail($itemId), preg_split('/[\r\n,;]+/', (string) ($this->lists[$itemId] ?? '')) ?: [], auth()->user());
        } catch (WarrantyException $e) {
            $this->addError('lists.'.$itemId, $e->getMessage());

            return;
        }
        $this->fillLists();
        $this->dispatch('hs-toast', message: 'Serial numbers saved.');
    }

    public function setReturned(int $serialId, bool $returned, SerialNumbers $serials): void
    {
        $this->authorize(P::ManageOrders->value);
        try {
            $serials->setReturned($this->order(), $serialId, $returned);
        } catch (WarrantyException $e) {
            $this->dispatch('hs-toast', message: $e->getMessage(), error: true);
        }
        $this->fillLists();
    }

    public function render(): View
    {
        $order = $this->order();

        return view('livewire.admin.orders.serials', [
            'order' => $order,
            'items' => $order->items->filter(fn (OrderItem $i) => $i->warranty_months || $i->product?->has_serials || $i->serials->isNotEmpty()),
        ]);
    }
}
