<?php

namespace App\Livewire\Admin\OrderRequests;

use App\Domain\Access\Permission as P;
use App\Domain\Returns\Models\CustomerRequest;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Every cancel, return and exchange request. They are answered on the order's own page. */
#[Layout('layouts::admin')]
#[Title('Customer requests')]
class Index extends Component
{
    use WithPagination;

    public const TABS = ['waiting' => 'Waiting for you', 'approved' => 'Goods on the way back', 'closed' => 'Closed'];

    #[Url(except: 'waiting')]
    public string $tab = 'waiting';

    public function mount(): void
    {
        $this->authorize(P::ManageOrders->value);
    }

    /** Screen only. */
    public function setTab(string $tab): void
    {
        $this->tab = $tab;
        $this->resetPage();
    }

    public function render(): View
    {
        $this->authorize(P::ManageOrders->value);
        $tab = array_key_exists($this->tab, self::TABS) ? $this->tab : 'waiting';
        $counts = CustomerRequest::query()->whereHas('order', fn ($q) => $q->seenBy(auth()->user()))->toBase()->whereIn('status', CustomerRequest::OPEN)->groupBy('status')->selectRaw('status, count(*) as n')->pluck('n', 'status');

        return view('livewire.admin.order-requests.index', [
            'shown' => $tab,
            'counts' => $counts,
            'requests' => CustomerRequest::query()->with(['order:id,order_number,shipping_name,status,total', 'items.orderItem:id,name'])
                ->whereHas('order', fn ($q) => $q->seenBy(auth()->user()))
                ->when($tab === 'closed', fn ($q) => $q->whereNotIn('status', CustomerRequest::OPEN)->latest('id'), fn ($q) => $q->where('status', $tab)->oldest('id'))
                ->paginate(30),
        ]);
    }
}
