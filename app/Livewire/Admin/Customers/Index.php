<?php

namespace App\Livewire\Admin\Customers;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Customers\CustomerDirectory;
use App\Domain\Customers\Models\Customer;
use App\Domain\Support\Money;
use App\Domain\Support\Phone;
use App\Support\Export\CsvDownload;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

#[Layout('layouts::admin')]
#[Title('Customers')]
class Index extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $filter = '';

    #[Url(except: '')]
    public string $sort = '';

    /** @var list<int|string> ticked rows (for "Export selected") */
    public array $selected = [];

    public function mount(): void
    {
        $this->authorize(P::ManageCustomers->value);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'filter', 'sort'], true)) {
            $this->resetPage();
        }
    }

    /** Download the list (all matching, or only the ticked rows) as CSV. */
    public function export(CustomerDirectory $directory, AuditLogger $audit): StreamedResponse
    {
        $this->authorize(P::ManageCustomers->value);
        $this->authorize(P::ExportCustomers->value);

        $filter = array_key_exists($this->filter, CustomerDirectory::FILTERS) ? $this->filter : '';
        $sort = array_key_exists($this->sort, CustomerDirectory::SORTS) ? $this->sort : '';
        $ids = array_values(array_unique(array_map('intval', $this->selected)));
        $query = $directory->query($this->search, $filter, $sort)->when($ids !== [], fn ($q) => $q->whereKey($ids));
        $fullPhone = auth()->user()->can(P::ViewCustomerPhone->value);

        $audit->log('customers.exported', null, [], [
            'rows' => (clone $query)->count(),
            'search' => $this->search !== '' ? '[set]' : null,
            'filter' => $filter ?: null,
            'selected' => $ids !== [] ? count($ids) : null,
            'full_phone_numbers' => $fullPhone,
        ]);

        $rows = $query->lazy(500);

        return CsvDownload::make('customers', [
            'Name', 'Phone', 'Email', 'Joined', 'Orders', 'Delivered', 'Returned / failed', 'Cancelled',
            'Return rate %', 'Spent ('.Money::currency().', delivered)', 'Last order', 'Status', 'Blocked reason',
        ], $rows, fn (Customer $c) => [
            $c->name,
            $c->phone === null ? null : ($fullPhone ? $c->phone : Phone::mask($c->phone)),
            $c->email,
            $c->created_at?->format('Y-m-d'),
            $c->orders_count,
            $c->delivered_count,
            $c->returned_count,
            $c->cancelled_count,
            $c->returnRate(),
            CsvDownload::taka($c->total_spent),
            $c->last_order_at?->format('Y-m-d H:i'),
            $c->is_blocked ? 'Blocked' : 'Active',
            $c->is_blocked ? $c->blocked_reason : null,
        ]);
    }

    public function render(CustomerDirectory $directory): View
    {
        $filter = array_key_exists($this->filter, CustomerDirectory::FILTERS) ? $this->filter : '';
        $sort = array_key_exists($this->sort, CustomerDirectory::SORTS) ? $this->sort : '';

        return view('livewire.admin.customers.index', [
            'customers' => $directory->query($this->search, $filter, $sort)->paginate(10),
            'stats' => $directory->stats(),
            'canSeePhone' => auth()->user()->can(P::ViewCustomerPhone->value),
            'canExport' => auth()->user()->can(P::ExportCustomers->value),
        ]);
    }
}
