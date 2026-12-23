<?php

namespace App\Livewire\Admin\Wholesale;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Customers\Models\Customer;
use App\Domain\ShopTypes\Modules;
use App\Domain\Support\Money;
use App\Domain\Support\Phone;
use App\Domain\Wholesale\Models\CustomerGroup;
use App\Domain\Wholesale\Models\GroupPrice;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;

/** One group: its percentage, its own prices for some products, and its customers. */
#[Layout('layouts::admin')]
class Show extends Component
{
    use WithPagination;

    #[Locked]
    public int $groupId;

    public string $name = '';

    public string $percent = '';

    /** The product a price is being set for. */
    #[Locked]
    public ?int $productId = null;

    #[Locked]
    public ?int $variantId = null;

    public string $price = '';

    public string $from = '1';

    public string $phone = '';

    public function mount(CustomerGroup $group): void
    {
        $this->allow();
        $this->groupId = $group->id;
        $this->name = $group->name;
        $this->percent = (string) ($group->discount_bp / 100);
    }

    protected function allow(): void
    {
        $this->authorize(P::ManageWholesale->value);
        abort_unless(Modules::on('wholesale'), 404);
    }

    private function group(): CustomerGroup
    {
        return CustomerGroup::query()->findOrFail($this->groupId);
    }

    public function save(AuditLogger $audit): void
    {
        $this->allow();
        $this->name = trim($this->name);
        $this->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('customer_groups', 'name')->ignore($this->groupId)],
            'percent' => ['nullable', 'regex:/^\d{1,2}(\.\d{1,2})?$/'],
        ], ['name.unique' => 'There is already a group with this name.', 'percent.regex' => 'Enter a number from 0 to 99, like 10 or 7.5.']);
        $group = $this->group();
        $old = $group->only(['name', 'discount_bp']);
        $group->update(['name' => $this->name, 'discount_bp' => (int) round((float) $this->percent * 100)]);
        $audit->log('wholesale.group_updated', $group, $old, $group->only(['name', 'discount_bp']));
        $this->dispatch('hs-toast', message: 'Group saved.');
    }

    #[On('order-product-picked')]
    public function choose(int $productId, ?int $variantId = null): void
    {
        $this->allow();
        $this->productId = Product::query()->findOrFail($productId)->id;
        $this->variantId = $variantId ? ProductVariant::query()->where('product_id', $productId)->findOrFail($variantId)->id : null;
        $this->reset('price', 'from');
        $this->resetValidation();
    }

    /** Screen only. */
    public function cancel(): void
    {
        $this->reset('productId', 'variantId', 'price', 'from');
    }

    public function savePrice(AuditLogger $audit): void
    {
        $this->allow();
        abort_if($this->productId === null, 422);
        $this->validate([
            'price' => ['required', 'regex:/^\d{1,7}(\.\d{1,2})?$/'],
            'from' => ['required', 'integer', 'min:1', 'max:5000'],
        ], ['price.*' => 'Enter the price of one unit, like 450.', 'from.*' => 'Enter from how many units, 1 or more.']);
        $row = GroupPrice::query()->where('customer_group_id', $this->groupId)->where('product_id', $this->productId)
            ->where('product_variant_id', $this->variantId)->where('min_quantity', (int) $this->from)->first() ?? new GroupPrice;
        $old = $row->exists ? ['price' => $row->price] : [];
        $row->forceFill(['customer_group_id' => $this->groupId])->fill(['product_id' => $this->productId, 'product_variant_id' => $this->variantId, 'min_quantity' => (int) $this->from, 'price' => Money::toPoisha($this->price)])->save();
        $audit->log('wholesale.price_saved', $this->group(), $old, $row->only(['product_id', 'product_variant_id', 'min_quantity', 'price']));
        $this->cancel();
        $this->dispatch('hs-toast', message: 'Price saved.');
    }

    public function removePrice(int $id, AuditLogger $audit): void
    {
        $this->allow();
        $row = GroupPrice::query()->where('customer_group_id', $this->groupId)->findOrFail($id);
        $audit->log('wholesale.price_removed', $this->group(), $row->only(['product_id', 'product_variant_id', 'min_quantity', 'price']));
        $row->delete();
    }

    public function addCustomer(AuditLogger $audit): void
    {
        $this->allow();
        $customer = Customer::query()->where('phone', (string) Phone::normalize($this->phone))->first();
        if (! $customer) {
            $this->addError('phone', 'No customer has this number yet. They are added with their first order or sign-in.');

            return;
        }
        $audit->log('customer.group_changed', $customer, ['customer_group_id' => $customer->customer_group_id], ['customer_group_id' => $this->groupId]);
        $customer->forceFill(['customer_group_id' => $this->groupId])->save();
        $this->reset('phone');
        $this->resetValidation();
        $this->dispatch('hs-toast', message: ($customer->name ?: 'The customer').' gets these prices now.');
    }

    public function removeCustomer(int $id, AuditLogger $audit): void
    {
        $this->allow();
        $customer = Customer::query()->where('customer_group_id', $this->groupId)->findOrFail($id);
        $customer->forceFill(['customer_group_id' => null])->save();
        $audit->log('customer.group_changed', $customer, ['customer_group_id' => $this->groupId], ['customer_group_id' => null]);
    }

    public function delete(AuditLogger $audit): void
    {
        $this->allow();
        $group = $this->group();
        $audit->log('wholesale.group_deleted', $group, $group->only(['name', 'discount_bp']));
        $group->delete();
        session()->flash('status', $group->name.' deleted. Its customers pay the usual prices again.');
        $this->redirectRoute('admin.wholesale', navigate: true);
    }

    public function render(): View
    {
        $group = $this->group();

        return view('livewire.admin.wholesale.show', [
            'group' => $group,
            'product' => $this->productId ? Product::query()->withTrashed()->find($this->productId) : null,
            'variant' => $this->variantId ? ProductVariant::query()->find($this->variantId) : null,
            'prices' => $group->prices()->with(['product:id,name,price', 'variant:id,title,price'])->orderBy('product_id')->orderBy('product_variant_id')->orderBy('min_quantity')->paginate(50, pageName: 'prices'),
            'customers' => $group->customers()->orderBy('name')->paginate(30, pageName: 'customers'),
            'canSeePhone' => auth()->user()->can(P::ViewCustomerPhone->value),
        ])->title($group->name);
    }
}
