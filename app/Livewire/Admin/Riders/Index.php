<?php

namespace App\Livewire\Admin\Riders;

use App\Domain\Access\Permission as P;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Riders\Deliveries;
use App\Domain\Riders\Models\RiderCash;
use App\Domain\ShopTypes\Modules;
use App\Domain\Support\Money;
use App\Models\User;
use Illuminate\Contracts\View\View;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** The shop's own delivery staff: who brings what, and the cash each of them holds. */
#[Layout('layouts::admin')]
#[Title('Delivery staff')]
class Index extends Component
{
    /** @var array<int|string, string> rider id => taka typed */
    public array $cash = [];

    public ?string $error = null;

    public function mount(): void
    {
        $this->allow();
    }

    protected function allow(): void
    {
        $this->authorize(P::ManageRiders->value);
        abort_unless(Modules::on('riders'), 404);
    }

    public function assign(int $orderId, string $riderId, Deliveries $deliveries): void
    {
        $this->allow();
        $this->error = null;
        $order = Order::query()->seenBy(auth()->user())->findOrFail($orderId);
        $rider = $riderId !== '' ? User::query()->findOrFail((int) $riderId) : null;
        try {
            $deliveries->assign($order, $rider);
            $this->dispatch('hs-toast', message: $rider ? $order->order_number.' given to '.$rider->name.'.' : $order->order_number.' taken back.');
        } catch (InvalidArgumentException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function handIn(int $riderId, Deliveries $deliveries): void
    {
        $this->allow();
        $rider = User::query()->findOrFail($riderId);
        $this->validate(["cash.$riderId" => ['required', 'regex:/^\d{1,8}(\.\d{1,2})?$/']], ["cash.$riderId.*" => 'Enter the amount you got.']);
        try {
            $deliveries->handIn($rider, $amount = Money::toPoisha($this->cash[$riderId]), auth()->user());
            unset($this->cash[$riderId]);
            $this->dispatch('hs-toast', message: Money::format($amount).' received from '.$rider->name.'.');
        } catch (InvalidArgumentException $e) {
            $this->addError("cash.$riderId", $e->getMessage());
        }
    }

    public function render(): View
    {
        // Someone who no longer delivers but still holds cash stays in the list.
        $holding = RiderCash::query()->groupBy('rider_id')->selectRaw('rider_id, sum(case when kind = ? then amount else -cast(amount as signed) end) as held', [RiderCash::TAKEN])->pluck('held', 'rider_id')->map(fn ($v) => (int) $v);
        $active = Deliveries::riders();
        $riders = $active->merge(User::query()->whereKey($holding->filter()->keys()->diff($active->modelKeys()))->get());
        $orders = Order::query()->seenBy(auth()->user())->whereNotNull('rider_id')->whereIn('status', [...Deliveries::OPEN, OrderStatus::Shipped])->orderBy('id')->get();

        return view('livewire.admin.riders.index', [
            'riders' => $riders,
            'active' => $active,
            'held' => $holding,
            'orders' => $orders->groupBy('rider_id'),
            'waiting' => Order::query()->seenBy(auth()->user())->whereNull('rider_id')->where('handover', 'delivery')->whereIn('status', Deliveries::OPEN)
                ->whereDoesntHave('shipments', fn ($q) => $q->where('is_active', true))->where('placed_at', '>=', now()->subDays(30))
                ->orderByRaw('coalesce(wanted_from, placed_at)')->limit(50)->get(),
            'entries' => RiderCash::query()->with(['rider:id,name', 'user:id,name', 'order:id,order_number'])->latest('id')->limit(30)->get(),
        ]);
    }
}
