<?php

namespace App\Livewire\Admin\Credit;

use App\Domain\Access\Permission as P;
use App\Domain\Credit\CustomerCredit;
use App\Domain\Customers\Models\Customer;
use App\Domain\ShopTypes\Modules;
use App\Domain\Support\Phone;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Who may buy on account, and what each of them owes. */
#[Layout('layouts::admin')]
#[Title('Money owed')]
class Index extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    public string $phone = '';

    public function mount(): void
    {
        $this->allow();
    }

    protected function allow(): void
    {
        $this->authorize(P::ManageCredit->value);
        abort_unless(Modules::on('due'), 404);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    /** Opens the customer's page, where the limit is set. */
    public function find(): void
    {
        $this->allow();
        $customer = Customer::query()->where('phone', (string) Phone::normalize($this->phone))->first();
        if (! $customer) {
            $this->addError('phone', 'No customer has this number yet. They are added with their first order or sign-in.');

            return;
        }
        $this->redirectRoute('admin.credit.show', $customer, navigate: true);
    }

    public function render(): View
    {
        $owed = CustomerCredit::open()->toBase()->groupBy('customer_id')
            ->selectRaw('customer_id, sum('.CustomerCredit::OWED_SQL.') as owed, min(placed_at) as oldest, count(*) as n');
        $term = '%'.addcslashes(trim($this->search), '%_\\').'%';

        return view('livewire.admin.credit.index', [
            'customers' => Customer::query()->leftJoinSub($owed, 'o', 'o.customer_id', '=', 'customers.id')
                ->where(fn ($q) => $q->whereNotNull('customers.credit_limit')->orWhereNotNull('o.owed'))
                ->when(trim($this->search) !== '', fn ($q) => $q->where(fn ($q) => $q->where('customers.name', 'like', $term)->orWhere('customers.phone', 'like', $term)))
                ->select('customers.*')->selectRaw('coalesce(o.owed, 0) as owed, o.oldest, coalesce(o.n, 0) as open_orders')
                ->orderByDesc('owed')->orderBy('customers.id')->paginate(40),
            'total' => (int) CustomerCredit::open()->toBase()->selectRaw('sum('.CustomerCredit::OWED_SQL.') as t')->value('t'),
            'canSeePhone' => auth()->user()->can(P::ViewCustomerPhone->value),
        ]);
    }
}
