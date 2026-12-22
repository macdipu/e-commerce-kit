<?php

namespace App\Livewire\Admin\SizeCharts;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\SizeChart;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** The shop's size charts, picked on a category or a product and opened from the product page. */
#[Layout('layouts::admin')]
#[Title('Size charts')]
class Index extends Component
{
    public bool $editing = false;

    #[Locked]
    public ?int $chartId = null;

    public string $name = '';

    /** @var array<int, string> */
    public array $columns = [];

    /** @var array<int, array<int, string>> */
    public array $rows = [];

    public string $note = '';

    public function mount(): void
    {
        $this->authorize(P::ManageCategories->value);
    }

    public function create(): void
    {
        $this->authorize(P::ManageCategories->value);
        $this->resetForm();
        $this->columns = ['Size', 'Chest (inch)', 'Length (inch)'];
        $this->rows = array_map(fn ($size) => [$size, '', ''], ['S', 'M', 'L', 'XL']);
        $this->editing = true;
    }

    public function edit(int $id): void
    {
        $this->authorize(P::ManageCategories->value);
        $chart = SizeChart::query()->findOrFail($id);
        $this->resetForm();
        $this->chartId = $chart->id;
        $this->name = $chart->name;
        $this->columns = $chart->columns;
        $this->rows = $chart->rows;
        $this->note = (string) $chart->note;
        $this->editing = true;
    }

    public function cancel(): void
    {
        $this->resetForm();
    }

    public function addColumn(): void
    {
        if (count($this->columns) < SizeChart::MAX_COLUMNS) {
            $this->columns[] = '';
            $this->rows = array_map(fn ($row) => [...$row, ''], $this->rows);
        }
    }

    public function removeColumn(int $index): void
    {
        if (count($this->columns) < 2 || ! isset($this->columns[$index])) {
            return;
        }
        array_splice($this->columns, $index, 1);
        $this->rows = array_map(function ($row) use ($index) {
            array_splice($row, $index, 1);

            return $row;
        }, $this->rows);
    }

    public function addRow(): void
    {
        if (count($this->rows) < SizeChart::MAX_ROWS) {
            $this->rows[] = array_fill(0, count($this->columns), '');
        }
    }

    public function removeRow(int $index): void
    {
        unset($this->rows[$index]);
        $this->rows = array_values($this->rows);
    }

    public function save(AuditLogger $audit): void
    {
        $this->authorize(P::ManageCategories->value);
        $this->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('size_charts', 'name')->ignore($this->chartId)],
            'columns' => ['required', 'array', 'max:'.SizeChart::MAX_COLUMNS],
            'columns.*' => ['required', 'string', 'max:40'],
            'rows' => ['required', 'array', 'max:'.SizeChart::MAX_ROWS],
            'rows.*' => ['array', 'max:'.SizeChart::MAX_COLUMNS],
            'rows.*.*' => ['nullable', 'string', 'max:40'],
            'note' => ['nullable', 'string', 'max:500'],
        ], [
            'name.unique' => 'There is already a size chart with this name.',
            'columns.*.required' => 'Every column needs a heading.',
            'rows.required' => 'Add at least one size.',
        ], ['columns.*' => 'heading', 'rows.*.*' => 'box']);

        // Every row as wide as the headings; rows left empty are not used.
        $width = count($this->columns);
        $rows = collect($this->rows)
            ->map(fn (array $row) => array_map(fn (int $c) => trim((string) ($row[$c] ?? '')), range(0, $width - 1)))
            ->filter(fn (array $row) => implode('', $row) !== '')->values()->all();
        if ($rows === []) {
            $this->addError('rows', 'Add at least one size.');

            return;
        }

        $chart = $this->chartId ? SizeChart::query()->findOrFail($this->chartId) : new SizeChart;
        $old = $chart->exists ? $chart->only(['name', 'columns', 'rows']) : [];
        $chart->fill(['name' => trim($this->name), 'columns' => array_map('trim', array_values($this->columns)), 'rows' => $rows, 'note' => trim($this->note) ?: null])->save();

        $audit->log($old ? 'size_chart.updated' : 'size_chart.created', $chart, $old, $chart->only(['name', 'columns', 'rows']));
        $this->resetForm();
        $this->dispatch('hs-toast', message: 'Size chart saved.');
    }

    public function delete(AuditLogger $audit): void
    {
        $this->authorize(P::ManageCategories->value);
        $chart = SizeChart::query()->findOrFail($this->chartId);
        $audit->log('size_chart.deleted', $chart, $chart->only(['name', 'columns', 'rows']));
        $chart->delete();
        $this->resetForm();
        $this->dispatch('hs-toast', message: "“{$chart->name}” deleted.");
    }

    private function resetForm(): void
    {
        $this->reset(['editing', 'chartId', 'name', 'columns', 'rows', 'note']);
        $this->resetValidation();
    }

    public function render(): View
    {
        return view('livewire.admin.size-charts.index', [
            'charts' => SizeChart::query()->orderBy('name')->get(),
            'categories' => Category::query()->whereNotNull('size_chart_id')->ordered()->get(['id', 'name', 'size_chart_id'])->groupBy('size_chart_id'),
            'products' => Product::query()->whereNotNull('size_chart_id')->selectRaw('size_chart_id, COUNT(*) AS n')->groupBy('size_chart_id')->pluck('n', 'size_chart_id'),
        ]);
    }
}
