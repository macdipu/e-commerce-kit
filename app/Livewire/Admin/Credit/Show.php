<?php

namespace App\Livewire\Admin\Credit;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Credit\CustomerCredit;
use App\Domain\Credit\Models\CustomerPayment;
use App\Domain\Customers\Models\Customer;
use App\Domain\ShopTypes\Modules;
use App\Domain\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** One customer's account: the limit, what is still to pay, and what they paid. */
#[Layout('layouts::admin')]
class Show extends Component
{
    #[Locked]
    public int $customerId;

    public string $limit = '';

    public string $amount = '';

    public string $method = 'cash';

    public string $reference = '';

    public function mount(Customer $customer): void
    {
        $this->allow();
        $this->customerId = $customer->id;
        $this->limit = $customer->credit_limit === null ? '' : Money::toInput($customer->credit_limit);
    }

    protected function allow(): void
    {
        $this->authorize(P::ManageCredit->value);
        abort_unless(Modules::on('due'), 404);
    }

    private function customer(): Customer
    {
        return Customer::query()->findOrFail($this->customerId);
    }

    public function saveLimit(AuditLogger $audit): void
    {
        $this->allow();
        $this->validate(['limit' => ['nullable', 'regex:/^\d{1,8}(\.\d{1,2})?$/']], ['limit.regex' => 'Enter an amount like 20000, or leave it empty.']);
        $customer = $this->customer();
        $old = $customer->credit_limit;
        $customer->forceFill(['credit_limit' => trim($this->limit) === '' ? null : Money::toPoisha($this->limit)])->save();
        $audit->log('customer.credit_limit', $customer, ['credit_limit' => $old], ['credit_limit' => $customer->credit_limit]);
        $this->dispatch('hs-toast', message: $customer->credit_limit === null ? 'This customer can no longer buy on account.' : 'Limit saved.');
    }

    public function take(CustomerCredit $credit): void
    {
        $this->allow();
        $this->validate([
            'amount' => ['required', 'regex:/^\d{1,8}(\.\d{1,2})?$/'],
            'method' => ['required', Rule::in(array_keys(CustomerCredit::METHODS))],
            'reference' => ['nullable', 'string', 'max:100'],
        ], ['amount.*' => 'Enter the amount that came in, like 5000.']);
        try {
            $credit->take($this->customer(), Money::toPoisha($this->amount), $this->method, $this->reference, auth()->user());
        } catch (InvalidArgumentException $e) {
            $this->addError('amount', $e->getMessage());

            return;
        }
        $this->reset('amount', 'method', 'reference');
        $this->dispatch('hs-toast', message: 'Payment saved.');
    }

    public function undo(int $id, CustomerCredit $credit): void
    {
        $this->allow();
        try {
            $credit->undo(CustomerPayment::query()->where('customer_id', $this->customerId)->findOrFail($id), auth()->user());
        } catch (InvalidArgumentException $e) {
            $this->dispatch('hs-toast', message: $e->getMessage(), error: true);
        }
    }

    public function render(): View
    {
        $customer = $this->customer();

        return view('livewire.admin.credit.show', [
            'customer' => $customer,
            'owed' => CustomerCredit::owed($customer),
            'orders' => CustomerCredit::open()->where('customer_id', $customer->id)->orderBy('placed_at')->limit(200)->get(),
            'payments' => CustomerPayment::query()->where('customer_id', $customer->id)->with('user:id,name')->latest('id')->limit(50)->get(),
        ])->title($customer->name ?: 'Customer');
    }
}
