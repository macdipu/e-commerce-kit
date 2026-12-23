<?php

namespace App\Livewire\Admin\Purchases;

use App\Domain\Access\Permission as P;
use App\Domain\Purchasing\Models\Purchase;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Stock bought from suppliers, newest first. */
#[Layout('layouts::admin')]
#[Title('Purchases')]
class Index extends Component
{
    use WithPagination;

    public const TABS = ['open' => 'To receive', 'done' => 'Received', 'all' => 'All'];

    #[Url(except: 'open')]
    public string $tab = 'open';

    #[Url(except: '')]
    public string $search = '';

    public function mount(): void
    {
        $this->authorize(P::ManagePurchases->value);
        if (! array_key_exists($this->tab, self::TABS)) {
            $this->tab = 'open';
        }
    }

    public function updatedSearch(): void
    {
        $this->search = mb_substr($this->search, 0, 80);
        $this->resetPage();
    }

    public function setTab(string $tab): void
    {
        $this->tab = array_key_exists($tab, self::TABS) ? $tab : 'open';
        $this->resetPage();
    }

    public function render(): View
    {
        $term = trim($this->search);
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';
        $purchases = Purchase::query()->with('supplier:id,name')->withCount('items')
            ->when($this->tab === 'open', fn ($q) => $q->whereIn('status', Purchase::OPEN))
            ->when($this->tab === 'done', fn ($q) => $q->whereNotIn('status', Purchase::OPEN))
            ->when($term !== '', fn ($q) => $q->where(fn ($q) => $q->where('number', 'like', $like)
                ->orWhereHas('supplier', fn ($s) => $s->where('name', 'like', $like))))
            ->latest('ordered_on')->latest('id')->paginate(25);

        return view('livewire.admin.purchases.index', [
            'purchases' => $purchases,
            'openCount' => Purchase::query()->whereIn('status', Purchase::OPEN)->count(),
        ]);
    }
}
