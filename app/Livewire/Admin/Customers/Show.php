<?php

namespace App\Livewire\Admin\Customers;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Cart\Models\Cart;
use App\Domain\Credit\CustomerCredit;
use App\Domain\Customers\CustomerActivity;
use App\Domain\Customers\CustomerSecurity;
use App\Domain\Customers\Models\Customer;
use App\Domain\Support\Phone;
use App\Livewire\Admin\Customers\Concerns\SendsCustomerSms;
use Illuminate\Contracts\View\View;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts::admin')]
class Show extends Component
{
    use SendsCustomerSms;
    use WithPagination;

    #[Locked]
    public int $customerId;

    public string $notes = '';

    public string $blockReason = '';

    public bool $blockOpen = false;

    public bool $numberOpen = false;

    public string $newPhone = '';

    public string $numberReason = '';

    public function mount(Customer $customer): void
    {
        $this->authorize(P::ManageCustomers->value);
        $this->customerId = $customer->id;
        $this->notes = (string) $customer->notes;
    }

    public function saveNotes(AuditLogger $audit): void
    {
        $this->authorize(P::ManageCustomers->value);
        $this->validate(['notes' => ['nullable', 'string', 'max:5000']]);
        $customer = Customer::query()->findOrFail($this->customerId);
        $customer->forceFill(['notes' => trim($this->notes) ?: null])->save();
        $audit->log('customer.notes_updated', $customer);
        $this->dispatch('hs-toast', message: 'Notes saved.');
        $this->dispatch('hs-toast', message: 'Notes saved.');
    }

    public function toggleBlock(AuditLogger $audit): void
    {
        $this->authorize(P::ManageCustomers->value);
        $customer = Customer::query()->findOrFail($this->customerId);

        if (! $customer->is_blocked) {
            $this->validate(['blockReason' => ['required', 'string', 'max:255']], ['blockReason.required' => 'Write why this customer is blocked (staff will see it).']);
        }

        $customer->forceFill([
            'is_blocked' => ! $customer->is_blocked,
            'blocked_reason' => $customer->is_blocked ? null : trim($this->blockReason),
        ])->save();
        $audit->log($customer->is_blocked ? 'customer.blocked' : 'customer.unblocked', $customer, [], ['reason' => $customer->blocked_reason]);
        $this->blockReason = '';
        $this->blockOpen = false;
        $this->dispatch('hs-toast', message: $customer->is_blocked ? 'Number blocked. This customer cannot order online.' : 'Customer unblocked.');
    }

    /**
     * A shopper lost their SIM or changed number: move the account (and its orders) to the new
     * number. Staff check who they are speaking to first; the reason goes to the activity log.
     * The shopper is signed out everywhere and confirms the new number by SMS code next time.
     */
    public function changeNumber(CustomerSecurity $security, AuditLogger $audit): void
    {
        $this->authorize(P::ManageCustomers->value);
        $this->authorize(P::ViewCustomerPhone->value);
        $this->validate([
            'newPhone' => ['required', 'string', 'max:20'],
            'numberReason' => ['required', 'string', 'max:255'],
        ], ['numberReason.required' => 'Write why the number changes (staff will see it).'], ['newPhone' => 'new number']);
        $phone = Phone::normalize($this->newPhone);
        if (! $phone) {
            $this->addError('newPhone', 'Enter a valid Bangladeshi mobile number, e.g. 01712345678.');

            return;
        }
        $customer = Customer::query()->findOrFail($this->customerId);
        $old = $customer->phone;
        $wasBlocked = $customer->is_blocked;
        if ($wasBlocked) {
            $this->addError('newPhone', 'Unblock this customer first. A blocked number cannot be moved.');

            return;
        }
        try {
            $security->moveNumber($customer, $phone, confirmed: false);
        } catch (InvalidArgumentException $e) {
            $this->addError('newPhone', $e->getMessage());

            return;
        }
        $audit->log('customer.number_changed', $customer, ['phone' => $old], ['phone' => $phone, 'reason' => trim($this->numberReason)]);
        $this->reset('newPhone', 'numberReason', 'numberOpen');
        $this->dispatch('hs-toast', message: 'Number changed. The customer was signed out everywhere.');
    }

    public function signOutEverywhere(CustomerSecurity $security, AuditLogger $audit): void
    {
        $this->authorize(P::ManageCustomers->value);
        $customer = Customer::query()->findOrFail($this->customerId);
        $security->signOutEverywhere($customer);
        $audit->log('customer.signed_out_everywhere', $customer);
        $this->dispatch('hs-toast', message: 'The customer is signed out on every device.');
    }

    public function render(CustomerActivity $activity): View
    {
        $customer = Customer::query()->findOrFail($this->customerId);
        // Ten orders per page, newest first (a regular buyer can have hundreds).
        $orders = $customer->orders()->seenBy(auth()->user())->with('items:id,order_id,name,quantity')->paginate(10, pageName: 'orders');

        return view('livewire.admin.customers.show', [
            'customer' => $customer,
            'orders' => $orders,
            'owed' => CustomerCredit::owed($customer),
            'canSeePhone' => auth()->user()->can(P::ViewCustomerPhone->value),
            'address' => $customer->addresses()->orderByDesc('is_default')->latest('id')->value('address')
                ?? $customer->orders()->value('shipping_address'),
            'activity' => $activity->for($customer),
            'cart' => Cart::query()->where('customer_id', $customer->id)->whereHas('items')
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->with(['items.product:id,name,slug,price,deleted_at', 'items.variant:id,title,price'])->latest('updated_at')->first(),
            'wishlist' => $customer->wishlistItems()->latest('id')->with('product:id,name,slug,price,deleted_at')->limit(60)->get(),
        ])->title($customer->name ?: 'Customer');
    }
}
