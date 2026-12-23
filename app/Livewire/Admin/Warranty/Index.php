<?php

namespace App\Livewire\Admin\Warranty;

use App\Domain\Access\Permission as P;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Warranty\SerialNumbers;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** "Is this still covered?": find what was sold by serial number, order number, mobile number or name. */
#[Layout('layouts::admin')]
#[Title('Warranty check')]
class Index extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    public function mount(): void
    {
        $this->authorize(P::ManageOrders->value);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $this->authorize(P::ManageOrders->value);
        $term = trim(mb_substr($this->search, 0, 100));
        $serial = SerialNumbers::clean($term);

        return view('livewire.admin.warranty.index', [
            'items' => mb_strlen($term) < 3 ? null : OrderItem::query()
                ->where(fn ($q) => $q->whereNotNull('warranty_months')->orWhereHas('serials'))
                ->where(fn ($q) => $q->whereHas('serials', fn ($q) => $q->where('serial', 'like', addcslashes($serial, '%_\\').'%'))
                    ->orWhereHas('order', fn ($q) => $q->matching($term)))
                ->with(['serials', 'order'])->latest('id')->paginate(30),
        ]);
    }
}
