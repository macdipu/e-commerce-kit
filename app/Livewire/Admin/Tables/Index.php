<?php

namespace App\Livewire\Admin\Tables;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Handover\Models\DiningTable;
use App\Domain\ShopTypes\Modules;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Tables of a restaurant, each with a QR code to order from. */
#[Layout('layouts::admin')]
#[Title('Tables')]
class Index extends Component
{
    public string $name = '';

    public function mount(): void
    {
        $this->allow();
    }

    protected function allow(): void
    {
        $this->authorize(P::ManageSettings->value);
        abort_unless(Modules::on('restaurant'), 404);
    }

    public function add(AuditLogger $audit): void
    {
        $this->allow();
        $this->name = trim($this->name);
        $this->validate(['name' => ['required', 'string', 'max:40', Rule::unique('dining_tables', 'name')]],
            ['name.required' => 'Give the table a number or name.', 'name.unique' => 'There is already a table with this name.']);
        $table = DiningTable::query()->create(['name' => $this->name, 'token' => DiningTable::newToken()]);
        $audit->log('table.created', $table);
        $this->name = '';
        $this->dispatch('hs-toast', message: 'Table '.$table->name.' added.');
    }

    /** Off: its code stops working. Old orders keep the table's name. */
    public function toggle(int $id, AuditLogger $audit): void
    {
        $this->allow();
        $table = DiningTable::query()->findOrFail($id);
        $table->update(['is_active' => ! $table->is_active]);
        $audit->log($table->is_active ? 'table.switched_on' : 'table.switched_off', $table);
    }

    /** The printed code stops working: for when people order from home with an old photo of it. */
    public function newCode(int $id, AuditLogger $audit): void
    {
        $this->allow();
        $table = DiningTable::query()->findOrFail($id);
        $table->update(['token' => DiningTable::newToken()]);
        $audit->log('table.new_code', $table);
        $this->dispatch('hs-toast', message: 'New code for table '.$table->name.'. Print it and replace the old one.');
    }

    public function render(): View
    {
        return view('livewire.admin.tables.index', ['tables' => DiningTable::query()->orderBy('id')->get()]);
    }
}
