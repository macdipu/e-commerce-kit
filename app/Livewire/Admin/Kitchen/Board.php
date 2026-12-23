<?php

namespace App\Livewire\Admin\Kitchen;

use App\Domain\Access\Permission as P;
use App\Domain\Catalog\Exceptions\InsufficientStock;
use App\Domain\Handover\GiveToCustomer;
use App\Domain\Handover\Handover;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderStatusService;
use App\Domain\ShopTypes\Modules;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** What to cook now: new, cooking, ready. Looks for new orders every 10 seconds. No phone numbers here. */
#[Layout('layouts::admin')]
#[Title('Kitchen')]
class Board extends Component
{
    /** Orders for a later time move to the board this many minutes before. */
    public const AHEAD = 60;

    public const COLUMNS = [
        'new' => ['name' => 'New', 'statuses' => [OrderStatus::Pending]],
        'cooking' => ['name' => 'Cooking', 'statuses' => [OrderStatus::Confirmed, OrderStatus::Processing]],
        'ready' => ['name' => 'Ready', 'statuses' => [OrderStatus::ReadyToShip]],
    ];

    /** The newest order already announced. */
    #[Locked]
    public int $newest = 0;

    public ?string $error = null;

    public function mount(): void
    {
        $this->allow();
        $this->newest = (int) $this->orders()->max('id');
    }

    protected function allow(): void
    {
        $this->authorize(P::UseKitchen->value);
        abort_unless(Modules::on('restaurant'), 404);
    }

    /** Asked every few seconds by the page. */
    public function look(): void
    {
        $this->allow();
        $newest = (int) $this->orders()->max('id');
        if ($newest > $this->newest) {
            $this->newest = $newest;
            $this->dispatch('kitchen-new-order');
        }
    }

    public function start(int $id): void
    {
        $this->allow();
        $this->move($id, OrderStatus::Confirmed);
    }

    public function ready(int $id): void
    {
        $this->allow();
        $this->move($id, OrderStatus::ReadyToShip);
    }

    /** A delivery leaves with someone who is not on the delivery staff list. */
    public function sent(int $id): void
    {
        $this->allow();
        $this->move($id, OrderStatus::Shipped);
    }

    /** Taking money is for staff who may change orders; an order that is paid can be given by anyone here. */
    public function handOver(int $id, GiveToCustomer $give): void
    {
        $this->allow();
        $this->error = null;
        $order = $this->orders()->findOrFail($id);
        if ($order->amountDue() > 0) {
            $this->authorize(P::UpdateOrderStatus->value);
        }
        try {
            $give->handle($order, auth()->user());
        } catch (InvalidArgumentException|InsufficientStock $e) {
            $this->error = $e->getMessage();
        }
    }

    private function move(int $id, OrderStatus $to): void
    {
        $this->error = null;
        try {
            app(OrderStatusService::class)->transition($this->orders()->findOrFail($id), $to, auth()->user());
        } catch (InvalidArgumentException|InsufficientStock $e) {
            $this->error = $e->getMessage();
        }
    }

    /**
     * Orders of the last day and those for a later time. Older ones that nobody finished stay on the Orders page only.
     *
     * @return Builder<Order>
     */
    private function orders(): Builder
    {
        return Order::query()->seenBy(auth()->user())->whereNotIn('handover', [Handover::ONLINE, Handover::VISIT])
            ->whereIn('status', collect(self::COLUMNS)->flatMap(fn (array $c) => $c['statuses'])->all())
            ->whereRaw('coalesce(wanted_from, placed_at) >= ?', [now()->subDay()]);
    }

    public function render(): View
    {
        $orders = $this->orders()->with(['items', 'rider:id,name'])->withExists(['shipments as has_parcel' => fn ($q) => $q->where('is_active', true)])
            ->orderByRaw('coalesce(wanted_from, placed_at)')->orderBy('id')->limit(200)->get();
        $later = $orders->filter(fn (Order $o) => $o->wanted_from?->gt(now()->addMinutes(self::AHEAD)) && $o->status !== OrderStatus::ReadyToShip);
        $now = $orders->except($later->modelKeys());

        return view('livewire.admin.kitchen.board', [
            'columns' => collect(self::COLUMNS)->map(fn (array $c) => ['name' => $c['name'], 'orders' => $now->filter(fn (Order $o) => in_array($o->status, $c['statuses'], true))->values()]),
            'later' => $later->values(),
            'canTakeMoney' => auth()->user()->can(P::UpdateOrderStatus->value),
            'riders' => Modules::on('riders'),
        ]);
    }
}
