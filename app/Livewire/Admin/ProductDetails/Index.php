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

/** The shop's own product details ("Age", "Material", "RAM"): asked on the product form, shown and filtered in the shop. */
#[Layout('layouts::admin')]
#[Title('Product details')]
class Index extends Component
{
    public bool $editing = false;

    #[Locked]
    public ?int $detailId = null;

    public string $name = '';

    public string $kind = 'choice';

    public string $unit = '';

    public bool $isFilter = true;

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
        $this->isFilter = $detail->is_filter;
        $this->choices = $detail->choices->map(fn ($c) => ['id' => $c->id, 'label' => $c->label])->values()->all();
        $this->categoryIds = $detail->categories->pluck('id')->map(fn ($id) => (string) $id)->all();
        $this->editing = true;
    }

    public function cancel(): void
    {
        $this->resetForm();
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
            'isFilter' => ['boolean'],
            'choices' => [$this->kind === DetailKind::Choice->value ? 'required' : 'nullable', 'array', 'max:'.ProductDetail::MAX_CHOICES],
            'choices.*.label' => ['required', 'string', 'max:80', 'distinct:ignore_case'],
            'categoryIds' => ['array'],
            'categoryIds.*' => ['integer', Rule::exists('categories', 'id')],
        ], [
            'name.unique' => 'There is already a detail with this name.',
            'choices.required' => 'Add at least one choice, e.g. 3–5 years.',
            'choices.*.label.distinct' => 'This choice is in the list twice.',
        ], ['choices.*.label' => 'choice']);

        $detail = $this->detailId ? ProductDetail::query()->findOrFail($this->detailId) : new ProductDetail;
        if (! $detail->exists && ProductDetail::query()->count() >= ProductDetail::MAX) {
            $this->addError('general', 'You can have up to '.ProductDetail::MAX.' details.');

            return;
        }
        if ($detail->exists && $detail->kind->value !== $this->kind && $detail->values()->exists()) {
            $this->addError('kind', 'Products already use this detail, so its kind cannot change. Make a new detail instead.');

            return;
        }

        $kind = DetailKind::from($this->kind);
        $old = $detail->exists ? $detail->only(['name', 'kind', 'is_filter']) : [];
        DB::transaction(function () use ($detail, $kind) {
            $detail->fill([
                'name' => $this->name,
                // The filter link keeps working when the name changes.
                'slug' => $detail->slug ?: Slugger::unique(ProductDetail::class, $this->name),
                'kind' => $kind,
                'unit' => $kind === DetailKind::Number ? (trim($this->unit) ?: null) : null,
                'is_filter' => $this->isFilter && $kind->canFilter(),
                'position' => $detail->exists ? $detail->position : (int) ProductDetail::query()->max('position') + 1,
            ])->save();
            $detail->categories()->sync(array_map('intval', $this->categoryIds));
            $this->saveChoices($detail);
        });

        $audit->log($old ? 'product_detail.updated' : 'product_detail.created', $detail, $old, $detail->only(['name', 'kind', 'is_filter']));
        $this->resetForm();
        $this->dispatch('hs-toast', message: 'Detail saved.');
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
        $this->reset(['editing', 'detailId', 'name', 'kind', 'unit', 'isFilter', 'choices', 'categoryIds']);
        $this->resetValidation();
    }

    public function render(): View
    {
        $all = Category::query()->ordered()->get(['id', 'name', 'parent_id']);

        return view('livewire.admin.product-details.index', [
            'rows' => ProductDetail::query()->ordered()->with(['choices', 'categories:id,name'])->get(),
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
