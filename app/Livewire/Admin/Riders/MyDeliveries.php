<?php

namespace App\Livewire\Admin\Riders;

use App\Domain\Access\Permission as P;
use App\Domain\Catalog\Exceptions\InsufficientStock;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Riders\Deliveries;
use App\Domain\ShopTypes\Modules;
use Illuminate\Contracts\View\View;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** The phone page of a delivery person: only their own orders, with what they need to bring them. */
#[Layout('layouts::admin')]
#[Title('My deliveries')]
class MyDeliveries extends Component
{
    public const REASONS = ['Nobody opened the door', 'Phone not answered', 'Wrong address', 'Customer refused it', 'Customer wants it later'];

    public ?string $error = null;

    /** The order they could not deliver, while they choose why. */
    public ?int $failing = null;

    public function mount(): void
    {
        $this->allow();
    }

    protected function allow(): void
    {
        $this->authorize(P::DeliverOrders->value);
        abort_unless(Modules::on('riders'), 404);
    }

    public function pickUp(int $id, Deliveries $deliveries): void
    {
        $this->run(fn () => $deliveries->pickUp($this->mine($id), auth()->user()), 'Picked up.');
    }

    public function deliver(int $id, int $seen, Deliveries $deliveries): void
    {
        $this->run(fn () => $deliveries->deliver($this->mine($id), auth()->user(), $seen), 'Delivered.');
    }

    /** Screen only. */
    public function startFailing(?int $id = null): void
    {
        $this->failing = $id;
    }

    public function couldNotDeliver(int $reason, Deliveries $deliveries): void
    {
        $this->run(function () use ($reason, $deliveries) {
            abort_unless(isset(self::REASONS[$reason]) && $this->failing, 422);
            $deliveries->couldNotDeliver($this->mine($this->failing), auth()->user(), self::REASONS[$reason]);
            $this->failing = null;
        }, 'Saved. Bring the order back to the shop.');
    }

    private function run(callable $do, string $done): void
    {
        $this->allow();
        $this->error = null;
        try {
            $do();
            $this->dispatch('hs-toast', message: $done);
        } catch (InvalidArgumentException|InsufficientStock $e) {
            $this->error = $e->getMessage();
        }
    }

    private function mine(int $id): Order
    {
        return Order::query()->where('rider_id', auth()->id())->findOrFail($id);
    }

    public function render(): View
    {
        $orders = Order::query()->where('rider_id', auth()->id())
            ->whereIn('status', [...Deliveries::OPEN, OrderStatus::Shipped])
            ->with('items')->orderByRaw('coalesce(wanted_from, placed_at)')->orderBy('id')->get();

        return view('livewire.admin.riders.my-deliveries', [
            'onTheWay' => $orders->where('status', OrderStatus::Shipped)->values(),
            'waiting' => $orders->where('status', '!==', OrderStatus::Shipped)->values(),
            'held' => Deliveries::held((int) auth()->id()),
            'doneToday' => Order::query()->where('rider_id', auth()->id())->where('status', OrderStatus::Delivered)->where('delivered_at', '>=', today())->count(),
        ]);
    }
}
