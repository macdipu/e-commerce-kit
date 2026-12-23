<?php

namespace App\Livewire\Admin\Branches;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Branches\Branches;
use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\StockTransfer;
use App\Domain\Counter\Models\CounterDrawer;
use App\Domain\Finance\ProfitReport;
use App\Domain\ShopTypes\Modules;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** The shop's branches and warehouses: their stock, what they earned, and goods moved between them. */
#[Layout('layouts::admin')]
#[Title('Branches')]
class Index extends Component
{
    /** The add/change box: null = closed, 0 = a new branch. */
    #[Locked]
    public ?int $editing = null;

    public string $name = '';

    public string $address = '';

    public string $phone = '';

    #[Url]
    public string $month = '';

    public function mount(): void
    {
        $this->allow();
        $this->month = preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $this->month) ? $this->month : now()->format('Y-m');
    }

    protected function allow(): void
    {
        $this->authorize(P::ManageInventory->value);
        abort_unless(Modules::on('branches'), 404);
    }

    /** Adding and changing branches is a setting of the shop. */
    private function allowSetup(): void
    {
        $this->allow();
        $this->authorize(P::ManageSettings->value);
        abort_unless(Branches::of(auth()->user()) === null, 403);
    }

    public function edit(int $id = 0): void
    {
        $this->allowSetup();
        $branch = $id ? Branch::query()->findOrFail($id) : new Branch(['name' => '']);
        $this->editing = $id;
        $this->name = $branch->name;
        $this->address = (string) $branch->address;
        $this->phone = (string) $branch->phone;
        $this->resetValidation();
    }

    /** Screen only. */
    public function cancel(): void
    {
        $this->reset('editing', 'name', 'address', 'phone');
        $this->resetValidation();
    }

    public function save(AuditLogger $audit): void
    {
        $this->allowSetup();
        abort_if($this->editing === null, 422);
        $this->name = trim($this->name);
        $data = $this->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('branches', 'name')->ignore($this->editing ?: null)],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
        ], ['name.unique' => 'There is already a branch with this name.']);
        $branch = $this->editing ? Branch::query()->findOrFail($this->editing) : new Branch;
        $old = $branch->exists ? $branch->only(['name', 'address', 'phone']) : [];
        $branch->fill(['name' => $data['name'], 'address' => trim((string) $data['address']) ?: null, 'phone' => trim((string) $data['phone']) ?: null])->save();
        $audit->log($old ? 'branch.updated' : 'branch.created', $branch, $old, $branch->only(['name', 'address', 'phone']));
        $this->cancel();
        $this->dispatch('hs-toast', message: $branch->name.' saved.');
    }

    public function toggle(int $id, AuditLogger $audit): void
    {
        $this->allowSetup();
        $branch = Branch::query()->findOrFail($id);
        $problem = ! $branch->is_active ? null : match (true) {
            $branch->is_main => 'The website sells from the main branch, so it stays on.',
            $branch->stock()->where('stock', '!=', 0)->exists() => 'Move the goods of '.$branch->name.' to another branch first.',
            $branch->staff()->exists() => 'Some employees work only in '.$branch->name.'. Give them another branch first.',
            CounterDrawer::query()->where('branch_id', $branch->id)->whereNull('closed_at')->exists() => 'A cash drawer is still open in '.$branch->name.'.',
            default => null,
        };
        if ($problem) {
            $this->dispatch('hs-toast', message: $problem, error: true);

            return;
        }
        $branch->update(['is_active' => ! $branch->is_active]);
        $audit->log($branch->is_active ? 'branch.switched_on' : 'branch.switched_off', $branch);
    }

    public function render(ProfitReport $report): View
    {
        $user = auth()->user();
        $own = Branches::of($user);
        $month = preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $this->month) ? CarbonImmutable::parse($this->month.'-01') : CarbonImmutable::now()->startOfMonth();
        $seesProfit = $user->can(P::ViewProfit->value);
        $orders = $seesProfit ? $report->orders($month)->groupBy(fn (array $o) => $o['branch'] ?? 0) : collect();

        return view('livewire.admin.branches.index', [
            'branches' => Branch::query()->when($own, fn ($q) => $q->whereKey($own->id))->withCount('staff')->withSum('stock as units', 'stock')->orderByDesc('is_main')->orderByDesc('is_active')->orderBy('name')->get(),
            'results' => $orders->map(fn ($rows) => ['orders' => $rows->count(), 'sales' => $rows->sum('sales'), 'profit' => $rows->sum('profit'), 'no_cost' => $rows->contains('no_cost', true)]),
            'seesProfit' => $seesProfit,
            'canSetUp' => $own === null && $user->can(P::ManageSettings->value),
            'transfers' => StockTransfer::query()->with(['from:id,name', 'to:id,name', 'user:id,name', 'items'])
                ->when($own, fn ($q) => $q->where(fn ($q) => $q->where('from_branch_id', $own->id)->orWhere('to_branch_id', $own->id)))
                ->latest('id')->limit(30)->get(),
        ]);
    }
}
