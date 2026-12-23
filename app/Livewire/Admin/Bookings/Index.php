<?php

namespace App\Livewire\Admin\Bookings;

use App\Domain\Access\Permission as P;
use App\Domain\Bookings\Bookings;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\ShopTypes\Modules;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Who comes when. */
#[Layout('layouts::admin')]
#[Title('Bookings')]
class Index extends Component
{
    use WithPagination;

    /** From this day on; empty = today. */
    #[Url(except: '')]
    public string $from = '';

    #[Locked]
    public ?int $moving = null;

    public string $timeKey = '';

    public function mount(): void
    {
        $this->allow();
    }

    protected function allow(): void
    {
        $this->authorize(P::ManageOrders->value);
        abort_unless(Modules::on('bookings'), 404);
    }

    public function updatedFrom(): void
    {
        $this->resetPage();
    }

    /** @return Builder<OrderItem> bookings this person may see, without cancelled ones */
    private function bookings(): Builder
    {
        return OrderItem::query()->whereHas('product', fn ($q) => $q->withTrashed()->where('kind', 'booking'))
            ->whereHas('order', fn ($q) => $q->seenBy(auth()->user())->whereNotIn('status', [...Order::NEVER_SENT, 'returned']));
    }

    /** Screen only. */
    public function startMove(int $id): void
    {
        $this->reset('timeKey');
        $this->resetValidation();
        $this->moving = $this->bookings()->find($id)?->id;
    }

    /** Screen only. */
    public function cancel(): void
    {
        $this->reset('moving', 'timeKey');
        $this->resetValidation();
    }

    public function move(Bookings $bookings): void
    {
        $this->allow();
        try {
            $bookings->move($this->bookings()->findOrFail((int) $this->moving), $this->timeKey, auth()->user());
        } catch (InvalidArgumentException $e) {
            $this->addError('timeKey', $e->getMessage());

            return;
        }
        $this->cancel();
        $this->dispatch('hs-toast', message: 'Time saved. Tell the customer: no message is sent.');
    }

    public function render(): View
    {
        $from = rescue(fn () => $this->from !== '' ? Carbon::createFromFormat('!Y-m-d', $this->from) : null, null, false) ?? today();
        $moving = $this->moving ? $this->bookings()->with('product')->find($this->moving) : null;

        return view('livewire.admin.bookings.index', [
            'items' => $this->bookings()->where('booked_from', '>=', $from)->with('order')->orderBy('booked_from')->orderBy('id')->paginate(40),
            'untimed' => $this->bookings()->whereNull('booked_from')->whereHas('order', fn ($q) => $q->whereNotIn('status', ['delivered', 'partial_delivered']))->with('order')->latest('id')->limit(30)->get(),
            'move' => $moving,
            'choices' => $moving?->product ? Bookings::choices($moving->product, staff: true) : [],
            'canSeePhone' => auth()->user()->can(P::ViewCustomerPhone->value),
        ]);
    }
}
