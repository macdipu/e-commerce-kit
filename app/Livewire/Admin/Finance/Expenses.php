<?php

namespace App\Livewire\Admin\Finance;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Finance\Models\Expense;
use App\Domain\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** What the shop spends besides goods and couriers, one month at a time. */
#[Layout('layouts::admin')]
#[Title('Expenses')]
class Expenses extends Component
{
    use PicksMonth, WithPagination;

    #[Url(except: '')]
    public string $only = '';

    public bool $editing = false;

    #[Locked]
    public ?int $editId = null;

    public string $kind = '';

    public string $amount = '';

    public string $spentOn = '';

    public string $note = '';

    public function mount(): void
    {
        $this->allow();
        $this->month = $this->chosenMonth()->format('Y-m'); // shown in the month box
    }

    private function allow(): void
    {
        $this->authorize(P::ManageExpenses->value);
    }

    public function updatedOnly(): void
    {
        $this->resetPage();
    }

    public function startEdit(?int $id = null): void
    {
        $this->allow();
        $this->cancelEdit();
        $expense = $id ? Expense::query()->findOrFail($id) : null;
        $this->editing = true;
        $this->editId = $expense?->id;
        $this->kind = (string) $expense?->kind;
        $this->amount = Money::toInput($expense?->amount);
        $this->spentOn = $expense ? $expense->spent_on->toDateString() : now()->toDateString();
        $this->note = (string) $expense?->note;
    }

    /** Screen only. */
    public function cancelEdit(): void
    {
        $this->reset('editing', 'editId', 'kind', 'amount', 'spentOn', 'note');
        $this->resetValidation();
    }

    public function save(AuditLogger $audit): void
    {
        $this->allow();
        $this->validate([
            'kind' => ['required', Rule::in(array_keys(Expense::KINDS))],
            'amount' => ['required', 'regex:/^\d{1,8}(\.\d{1,2})?$/'],
            'spentOn' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:today'],
            'note' => ['nullable', 'string', 'max:255'],
        ], [
            'kind.*' => 'Choose what it was for.', 'amount.*' => 'Enter an amount like 1500.', 'spentOn.before_or_equal' => 'The date cannot be in the future.', 'spentOn.*' => 'Choose the date.',
        ]);
        $amount = Money::toPoisha($this->amount);
        if ($amount < 1) {
            $this->addError('amount', 'Enter an amount like 1500.');

            return;
        }
        $expense = $this->editId ? Expense::query()->findOrFail($this->editId) : new Expense(['user_id' => auth()->id()]);
        $before = $expense->only(['kind', 'amount']);
        $expense->fill(['kind' => $this->kind, 'amount' => $amount, 'spent_on' => $this->spentOn, 'note' => trim($this->note) ?: null])->save();
        $audit->log($this->editId ? 'expense.updated' : 'expense.added', $expense, $this->editId ? $before : [], $expense->only(['kind', 'amount']));
        $this->month = $expense->spent_on->format('Y-m');
        $this->cancelEdit();
        $this->dispatch('hs-toast', message: 'Expense saved.');
    }

    public function delete(int $id, AuditLogger $audit): void
    {
        $this->allow();
        $expense = Expense::query()->findOrFail($id);
        $audit->log('expense.deleted', $expense, ['kind' => $expense->kind, 'amount' => $expense->amount, 'spent_on' => $expense->spent_on->toDateString(), 'note' => $expense->note], []);
        $expense->delete();
        $this->dispatch('hs-toast', message: 'Expense deleted.');
    }

    public function render(): View
    {
        $month = $this->chosenMonth();
        $query = Expense::query()->whereBetween('spent_on', [$month->toDateString(), $month->endOfMonth()->toDateString()])
            ->when(isset(Expense::KINDS[$this->only]), fn ($q) => $q->where('kind', $this->only));

        return view('livewire.admin.finance.expenses', [
            'chosen' => $month,
            'total' => (int) (clone $query)->sum('amount'),
            'expenses' => $query->with('user:id,name')->latest('spent_on')->latest('id')->paginate(30),
            'canProfit' => auth()->user()->can(P::ViewProfit->value),
        ]);
    }
}
