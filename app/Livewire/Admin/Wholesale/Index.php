<?php

namespace App\Livewire\Admin\Wholesale;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\ShopTypes\Modules;
use App\Domain\Wholesale\Models\CustomerGroup;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Groups of customers with their own prices. */
#[Layout('layouts::admin')]
#[Title('Wholesale prices')]
class Index extends Component
{
    public string $name = '';

    public string $percent = '';

    public function mount(): void
    {
        $this->allow();
    }

    protected function allow(): void
    {
        $this->authorize(P::ManageWholesale->value);
        abort_unless(Modules::on('wholesale'), 404);
    }

    public function add(AuditLogger $audit): void
    {
        $this->allow();
        $this->name = trim($this->name);
        $this->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('customer_groups', 'name')],
            'percent' => ['nullable', 'regex:/^\d{1,2}(\.\d{1,2})?$/'],
        ], ['name.unique' => 'There is already a group with this name.', 'percent.regex' => 'Enter a number from 0 to 99, like 10 or 7.5.']);
        $group = CustomerGroup::query()->create(['name' => $this->name, 'discount_bp' => (int) round((float) $this->percent * 100)]);
        $audit->log('wholesale.group_created', $group, [], $group->only(['name', 'discount_bp']));
        session()->flash('status', $group->name.' added. Now set its prices and choose its customers.');
        $this->redirectRoute('admin.wholesale.show', $group, navigate: true);
    }

    public function render(): View
    {
        return view('livewire.admin.wholesale.index', ['groups' => CustomerGroup::query()->withCount(['customers', 'prices'])->orderBy('name')->get()]);
    }
}
