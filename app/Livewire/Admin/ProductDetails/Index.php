<?php

namespace App\Livewire\Admin\ProductDetails;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Catalog\Enums\DetailKind;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\ProductDetail;
use App\Domain\Catalog\Models\ProductDetailValue;
use App\Domain\Support\Slugger;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** The shop's own specifications ("Organic", "Fabric", "RAM"): asked on the product form, shown and filtered in the shop. */
#[Layout('layouts::admin')]
#[Title('Specifications')]
class Index extends Component
{
    /** Suggested in the Group box; the owner can type any name. */
    public const GROUP_EXAMPLES = ['General', 'Display', 'Camera', 'Battery', 'Memory & storage', 'Connectivity', 'Size & fit', 'Fabric & care', 'Nutrition', 'Ingredients', 'Storage & shelf life', 'Package', 'Warranty'];

    public bool $editing = false;

    #[Locked]
    public ?int $detailId = null;

    public string $name = '';

    public string $kind = 'choice';

    public string $unit = '';

    /** Lists only: several answers (Skin type: Oily + Dry) or one (Fabric: Cotton). */
    public bool $multiple = false;

    public bool $isFilter = true;

    public bool $required = false;

    public string $hint = '';

    public string $group = '';

    /** "Paste a list": one choice per line or separated by commas. */
    public string $paste = '';

    /** @var array<int, string> Table: the headings */
    public array $tableColumns = [];

    /** @var array<int, array<int, string>> Table: the rows */
    public array $tableRows = [];

    public string $tableNote = '';

    /** Table: a "Size chart" button beside the size choice. */
    public bool $nearSizes = false;

    /** @var array<int, array<string, mixed>> rows edited in the browser: id (null = new), label */
    public array $choices = [];

    /** @var list<int|string> empty = every category */
    public array $categoryIds = [];

    public function mount(): void
    {
        $this->authorize(P::ManageCategories->value);
    }

    public function create(): void
    {
        $this->authorize(P::ManageCategories->value);
        $this->resetForm();
        $this->choices = array_fill(0, 3, ['id' => null, 'label' => '']);
        $this->editing = true;
    }

    public function edit(int $id): void
    {
        $this->authorize(P::ManageCategories->value);
        $detail = ProductDetail::query()->with(['choices', 'categories:id'])->findOrFail($id);
        $this->resetForm();
        $this->detailId = $detail->id;
        $this->name = $detail->name;
        $this->kind = $detail->kind->value;
        $this->unit = (string) $detail->unit;
        $this->multiple = $detail->multiple;
        $this->isFilter = $detail->is_filter;
        $this->required = $detail->required;
        $this->hint = (string) $detail->hint;
        $this->group = (string) $detail->group;
        $this->tableColumns = $detail->standard_table['columns'] ?? [];
        $this->tableRows = $detail->standard_table['rows'] ?? [];
        $this->tableNote = (string) ($detail->standard_table['note'] ?? '');
        $this->nearSizes = $detail->near_sizes;
        $this->choices = $detail->choices->map(fn ($c) => ['id' => $c->id, 'label' => $c->label])->values()->all();
        $this->categoryIds = $detail->categories->pluck('id')->map(fn ($id) => (string) $id)->all();
        $this->editing = true;
    }

    public function cancel(): void
    {
        $this->resetForm();
    }

    /** Adds every line (or comma-separated part) of the pasted list; empty ones and ones already there are skipped. */
    public function addPasted(): void
    {
        $have = collect($this->choices)->pluck('label')->map(fn ($l) => mb_strtolower(trim((string) $l)))->filter()->all();
        $rows = array_values(array_filter($this->choices, fn ($c) => trim((string) ($c['label'] ?? '')) !== '' || ($c['id'] ?? null)));
        foreach (preg_split('/[\r\n,]+/u', $this->paste) ?: [] as $label) {
            $label = mb_substr(trim($label), 0, 80);
            if ($label === '' || in_array(mb_strtolower($label), $have, true) || count($rows) >= ProductDetail::MAX_CHOICES) {
                continue;
            }
            $rows[] = ['id' => null, 'label' => $label];
            $have[] = mb_strtolower($label);
        }
        $this->choices = $rows;
        $this->paste = '';
    }

    /** A table starts as two headings and three empty rows. */
    public function updatedKind(string $kind): void
    {
        if ($kind === DetailKind::Table->value && $this->tableColumns === []) {
            $this->tableColumns = ['', ''];
            $this->tableRows = array_fill(0, 3, ['', '']);
        }
    }

    public function addColumn(): void
    {
        if (count($this->tableColumns) < ProductDetail::MAX_COLUMNS) {
            $this->tableColumns[] = '';
            $this->tableRows = array_map(fn ($row) => [...$row, ''], $this->tableRows);
        }
    }

    public function removeColumn(int $index): void
    {
        if (count($this->tableColumns) < 2 || ! isset($this->tableColumns[$index])) {
            return;
        }
        array_splice($this->tableColumns, $index, 1);
        $this->tableRows = array_map(function ($row) use ($index) {
            array_splice($row, $index, 1);

            return $row;
        }, $this->tableRows);
    }

    public function addRow(): void
    {
        if (count($this->tableRows) < ProductDetail::MAX_ROWS) {
            $this->tableRows[] = array_fill(0, max(1, count($this->tableColumns)), '');
        }
    }

    public function removeRow(int $index): void
    {
        unset($this->tableRows[$index]);
        $this->tableRows = array_values($this->tableRows);
    }

    public function addChoice(): void
    {
        if (count($this->choices) < ProductDetail::MAX_CHOICES) {
            $this->choices[] = ['id' => null, 'label' => ''];
        }
    }

    public function removeChoice(int $index): void
    {
        unset($this->choices[$index]);
        $this->choices = array_values($this->choices);
    }

    public function moveChoice(int $index, int $direction): void
    {
        $target = $index + ($direction < 0 ? -1 : 1);
        if (isset($this->choices[$index], $this->choices[$target])) {
            [$this->choices[$index], $this->choices[$target]] = [$this->choices[$target], $this->choices[$index]];
        }
    }

    public function save(AuditLogger $audit): void
    {
        $this->authorize(P::ManageCategories->value);
        // Empty rows are simply not used.
        $this->choices = $this->kind === DetailKind::Choice->value
            ? array_values(array_filter(array_map(fn ($c) => ['id' => $c['id'] ?? null, 'label' => trim((string) ($c['label'] ?? ''))], $this->choices), fn ($c) => $c['label'] !== ''))
            : [];
        $this->name = trim($this->name);

        $this->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('product_details', 'name')->ignore($this->detailId)],
            'kind' => ['required', Rule::enum(DetailKind::class)],
            'unit' => ['nullable', 'string', 'max:20'],
            'multiple' => ['boolean'],
            'isFilter' => ['boolean'],
            'required' => ['boolean'],
            'hint' => ['nullable', 'string', 'max:120'],
            'group' => ['nullable', 'string', 'max:40'],
            'tableColumns' => [$this->kind === DetailKind::Table->value ? 'required' : 'nullable', 'array', 'max:'.ProductDetail::MAX_COLUMNS],
            'tableColumns.*' => [$this->kind === DetailKind::Table->value ? 'required' : 'nullable', 'string', 'max:40'],
            'tableRows' => ['array', 'max:'.ProductDetail::MAX_ROWS],
            'tableRows.*' => ['array', 'max:'.ProductDetail::MAX_COLUMNS],
            'tableRows.*.*' => ['nullable', 'string', 'max:40'],
            'tableNote' => ['nullable', 'string', 'max:500'],
            'nearSizes' => ['boolean'],
            'choices' => [$this->kind === DetailKind::Choice->value ? 'required' : 'nullable', 'array', 'max:'.ProductDetail::MAX_CHOICES],
            'choices.*.label' => ['required', 'string', 'max:80', 'distinct:ignore_case'],
            'categoryIds' => ['array'],
            'categoryIds.*' => ['integer', Rule::exists('categories', 'id')],
        ], [
            'name.unique' => 'There is already a specification with this name.',
            'choices.required' => 'Add at least one choice, e.g. 3–5 years.',
            'choices.*.label.distinct' => 'This choice is in the list twice.',
            'tableColumns.*.required' => 'Every column needs a heading.',
        ], ['choices.*.label' => 'choice']);

        $detail = $this->detailId ? ProductDetail::query()->findOrFail($this->detailId) : new ProductDetail;
        if (! $detail->exists && ProductDetail::query()->count() >= ProductDetail::MAX) {
            $this->addError('general', 'You can have up to '.ProductDetail::MAX.' specifications.');

            return;
        }
        if ($detail->exists && $detail->kind->value !== $this->kind && $detail->values()->exists()) {
            $this->addError('kind', 'Products already use this specification, so how it is answered cannot change. Make a new one instead.');

            return;
        }

        if ($detail->exists && $detail->multiple && ! $this->multiple && $this->kind === DetailKind::Choice->value
            && ($n = $detail->values()->select('product_id')->groupBy('product_id')->havingRaw('COUNT(*) > 1')->toBase()->getCountForPagination()) > 0) {
            $this->addError('multiple', $n.($n === 1 ? ' product has' : ' products have').' more than one answer. Leave one on '.($n === 1 ? 'it' : 'each').' first, or keep several answers.');

            return;
        }

        $table = null;
        if ($this->kind === DetailKind::Table->value) {
            $table = ProductDetail::cleanTable(['columns' => $this->tableColumns, 'rows' => $this->tableRows, 'note' => $this->tableNote]);
            if ($table === null) {
                $this->addError('tableRows', 'Add at least one row, e.g. a size or a nutrient.');

                return;
            }
        }

        $kind = DetailKind::from($this->kind);
        $old = $detail->exists ? $detail->only(['name', 'kind', 'multiple', 'is_filter', 'required', 'group']) : [];
        DB::transaction(function () use ($detail, $kind, $table) {
            $detail->fill([
                'name' => $this->name,
                // The filter link keeps working when the name changes.
                'slug' => $detail->slug ?: Slugger::unique(ProductDetail::class, $this->name),
                'kind' => $kind,
                'unit' => $kind === DetailKind::Number ? (trim($this->unit) ?: null) : null,
                'multiple' => $kind === DetailKind::Choice && $this->multiple,
                'is_filter' => $this->isFilter && $kind->canFilter(),
                'required' => $this->required,
                'hint' => trim($this->hint) ?: null,
                'group' => trim($this->group) ?: null,
                'standard_table' => $table,
                'near_sizes' => $table !== null && $this->nearSizes,
                'position' => $detail->exists ? $detail->position : (int) ProductDetail::query()->max('position') + 1,
            ])->save();
            $detail->categories()->sync(array_map('intval', $this->categoryIds));
            $this->saveChoices($detail);
        });

        $audit->log($old ? 'product_detail.updated' : 'product_detail.created', $detail, $old, $detail->only(['name', 'kind', 'multiple', 'is_filter', 'required', 'group']));
        $this->resetForm();
        $this->dispatch('hs-toast', message: 'Specification saved.');
    }

    /** Renamed choices keep their products; choices taken off the list are taken off the products too. */
    private function saveChoices(ProductDetail $detail): void
    {
        $existing = $detail->choices()->get()->keyBy('id');
        $rows = collect($this->choices)->map(fn ($c, $i) => ['choice' => $existing->get((int) $c['id']), 'label' => $c['label'], 'position' => $i]);
        $kept = $rows->pluck('choice.id')->filter()->all();
        $detail->choices()->whereNotIn('id', $kept)->delete();
        // Two choices may swap names: free the names first, because a name is unique within a detail.
        foreach ($rows->filter(fn ($r) => $r['choice'] && $r['choice']->label !== $r['label']) as $r) {
            $r['choice']->update(['label' => '~'.$r['choice']->id]);
        }
        foreach ($rows as $r) {
            $data = ['label' => $r['label'], 'position' => $r['position']];
            $r['choice'] ? $r['choice']->update($data) : $detail->choices()->create($data);
        }
    }

    /** Up or down in the list: the order on the product page and beside the product list. */
    public function move(int $id, int $direction): void
    {
        $this->authorize(P::ManageCategories->value);
        $ids = ProductDetail::query()->ordered()->pluck('id')->all();
        $from = array_search($id, $ids, true);
        $to = $from === false ? null : $from + ($direction < 0 ? -1 : 1);
        if ($to === null || ! isset($ids[$to])) {
            return;
        }
        [$ids[$from], $ids[$to]] = [$ids[$to], $ids[$from]];
        DB::transaction(function () use ($ids) {
            foreach ($ids as $position => $detailId) {
                ProductDetail::query()->whereKey($detailId)->update(['position' => $position]);
            }
        });
    }

    public function delete(AuditLogger $audit): void
    {
        $this->authorize(P::ManageCategories->value);
        $detail = ProductDetail::query()->findOrFail($this->detailId);
        $audit->log('product_detail.deleted', $detail, $detail->only(['name', 'kind']) + ['products' => $this->productCount($detail->id)]);
        $detail->delete();
        $this->resetForm();
        $this->dispatch('hs-toast', message: "“{$detail->name}” deleted.");
    }

    private function productCount(int $detailId): int
    {
        return ProductDetailValue::query()->where('product_detail_id', $detailId)->distinct()->count('product_id');
    }

    private function resetForm(): void
    {
        $this->reset(['editing', 'detailId', 'name', 'kind', 'unit', 'multiple', 'isFilter', 'required', 'hint', 'group', 'paste', 'tableColumns', 'tableRows', 'tableNote', 'nearSizes', 'choices', 'categoryIds']);
        $this->resetValidation();
    }

    public function render(): View
    {
        $all = Category::query()->ordered()->get(['id', 'name', 'parent_id']);

        return view('livewire.admin.product-details.index', [
            'rows' => $rows = ProductDetail::query()->ordered()->with(['choices', 'categories:id,name'])->get(),
            // The shop's own groups first, then common ones to pick from.
            'groups' => $rows->pluck('group')->filter()->concat(self::GROUP_EXAMPLES)->unique(fn ($g) => mb_strtolower($g))->values()->all(),
            'used' => ProductDetailValue::query()->selectRaw('product_detail_id, COUNT(DISTINCT product_id) AS n')->groupBy('product_detail_id')->pluck('n', 'product_detail_id'),
            'choiceUse' => $this->detailId
                ? ProductDetailValue::query()->where('product_detail_id', $this->detailId)->whereNotNull('product_detail_choice_id')->selectRaw('product_detail_choice_id, COUNT(*) AS n')->groupBy('product_detail_choice_id')->pluck('n', 'product_detail_choice_id')
                : collect(),
            // Each main category followed by its sub-categories.
            'categories' => $all->whereNull('parent_id')->flatMap(fn (Category $c) => [$c, ...$all->where('parent_id', $c->id)])
                ->concat($all->whereNotNull('parent_id'))->unique('id')->values(),
        ]);
    }
}
