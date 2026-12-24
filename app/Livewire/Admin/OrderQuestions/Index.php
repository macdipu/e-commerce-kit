<?php

namespace App\Livewire\Admin\OrderQuestions;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Models\OrderQuestion;
use App\Domain\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** The shop's own questions, asked at checkout or on products. Answers are saved with the order. */
#[Layout('layouts::admin')]
#[Title('Order questions')]
class Index extends Component
{
    public const MAX_PRODUCTS = 200;

    public bool $editing = false;

    #[Locked]
    public ?int $questionId = null;

    public string $place = 'order';

    public string $label = '';

    public string $help = '';

    public string $kind = 'text';

    /** One choice per line; on products with an optional price: "Extra cheese = 50". */
    public string $choices = '';

    public string $maxChoices = '';

    public bool $isRequired = false;

    public bool $isActive = true;

    /** all | some */
    public string $scope = 'all';

    /** @var array<int, int|string> */
    public array $categoryIds = [];

    /** @var array<int, int|string> */
    public array $productIds = [];

    public string $productSearch = '';

    public function mount(): void
    {
        $this->authorize(P::ManageSettings->value);
    }

    public function create(): void
    {
        $this->authorize(P::ManageSettings->value);
        $this->resetForm();
        $this->editing = true;
    }

    public function edit(int $id): void
    {
        $this->authorize(P::ManageSettings->value);
        $q = OrderQuestion::query()->findOrFail($id);
        $this->resetForm();
        $this->questionId = $q->id;
        $this->place = $q->place;
        $this->label = $q->label;
        $this->help = (string) $q->help;
        $this->kind = $q->kind;
        $this->choices = implode("\n", array_map(fn (string $c) => $c.($q->priceOf($c) > 0 ? ' = '.Money::toInput($q->priceOf($c)) : ''), $q->choices ?? []));
        $this->maxChoices = (string) $q->max_choices;
        $this->isRequired = $q->is_required;
        $this->isActive = $q->is_active;
        $this->scope = $q->for_all ? 'all' : 'some';
        $this->categoryIds = array_map('strval', $q->category_ids ?? []);
        $this->productIds = $q->product_ids ?? [];
        $this->editing = true;
    }

    public function cancel(): void
    {
        $this->resetForm();
    }

    public function addProduct(int $id): void
    {
        if (count($this->productIds) < self::MAX_PRODUCTS && ! in_array($id, $this->productIds, false)) {
            $this->productIds[] = $id;
        }
        $this->productSearch = '';
    }

    public function removeProduct(int $id): void
    {
        $this->productIds = array_values(array_filter($this->productIds, fn ($p) => (int) $p !== $id));
    }

    public function save(AuditLogger $audit): void
    {
        $this->authorize(P::ManageSettings->value);
        $this->label = trim($this->label);
        $list = in_array($this->kind, OrderQuestion::LISTS, true);
        $prices = [];
        $choices = [];
        $symbols = preg_quote(implode('', array_unique(array_filter([
            Money::symbol(), '৳', '$', '€', '£', '₹', '₨', '₦', '¥',
        ], fn ($s) => $s !== ''))), '/');
        foreach ($list ? preg_split('/\R/u', $this->choices) ?: [] : [] as $line) {
            $choice = trim($line);
            if ($this->place === 'product' && preg_match('/^(.+?)\s*=\s*['.$symbols.']?\s*([\d০-৯]{1,6}(?:\.[\d০-৯]{1,2})?)$/u', $choice, $m)) {
                $choice = $m[1];
                $prices[$choice] = Money::toPoisha(Money::normaliseDigits($m[2]));
            }
            if ($choice !== '' && ! in_array($choice, $choices, true)) {
                $choices[] = $choice;
            }
        }

        $this->validate([
            'place' => ['required', Rule::in(array_keys(OrderQuestion::PLACES))],
            'label' => ['required', 'string', 'max:120'],
            'help' => ['nullable', 'string', 'max:200'],
            'kind' => ['required', Rule::in(array_keys(OrderQuestion::KINDS))],
            'choices' => ['nullable', 'string', 'max:5000'],
            'maxChoices' => ['nullable', 'integer', 'min:1', 'max:'.OrderQuestion::MAX_CHOICES],
            'isRequired' => ['boolean'],
            'isActive' => ['boolean'],
            'scope' => ['required', 'in:all,some'],
            'categoryIds' => ['array', 'max:500'],
            'categoryIds.*' => ['integer'],
            'productIds' => ['array', 'max:'.self::MAX_PRODUCTS],
            'productIds.*' => ['integer'],
        ], [], ['label' => 'question', 'help' => 'help text']);
        $least = $this->kind === 'multi' ? 1 : 2;
        if ($list && (count($choices) < $least || count($choices) > OrderQuestion::MAX_CHOICES)) {
            $this->addError('choices', 'Write between '.$least.' and '.OrderQuestion::MAX_CHOICES.' choices, one on each line.');

            return;
        }
        if (array_filter($choices, fn ($c) => mb_strlen($c) > 120)) {
            $this->addError('choices', 'Keep each choice under 120 letters.');

            return;
        }

        $some = $this->place === 'product' && $this->scope === 'some';
        $categories = $some ? Category::query()->whereIn('id', $this->categoryIds)->pluck('id')->all() : [];
        $products = $some ? Product::query()->whereIn('id', $this->productIds)->pluck('id')->all() : [];
        if ($some && $categories === [] && $products === []) {
            $this->addError('scope', 'Choose at least one category or product.');

            return;
        }

        $question = $this->questionId ? OrderQuestion::query()->findOrFail($this->questionId) : new OrderQuestion;
        if (! $question->exists && OrderQuestion::query()->count() >= OrderQuestion::MAX) {
            $this->addError('label', 'You can have up to '.OrderQuestion::MAX.' questions.');

            return;
        }
        $fields = ['place', 'label', 'kind', 'choices', 'prices', 'is_required', 'is_active'];
        $old = $question->exists ? $question->only($fields) : [];
        $question->fill([
            'place' => $this->place, 'label' => $this->label, 'help' => trim($this->help) ?: null, 'kind' => $this->kind,
            'choices' => $choices ?: null, 'prices' => array_filter($prices) ?: null, 'max_choices' => $this->kind === 'multi' ? ((int) $this->maxChoices ?: null) : null, 'is_required' => $this->isRequired, 'is_active' => $this->isActive, 'for_all' => ! $some,
            'category_ids' => $categories ?: null, 'product_ids' => $products ?: null,
            'position' => $question->exists ? $question->position : (int) OrderQuestion::query()->max('position') + 1,
        ])->save();

        $audit->log($old ? 'order_question.updated' : 'order_question.created', $question, $old, $question->only($fields));
        $this->resetForm();
        $this->dispatch('hs-toast', message: 'Question saved.');
    }

    /** Up or down: the order customers see. */
    public function move(int $id, int $direction): void
    {
        $this->authorize(P::ManageSettings->value);
        $ids = OrderQuestion::query()->orderByRaw("place = 'product'")->ordered()->pluck('id')->all();
        $from = array_search($id, $ids, true);
        $to = $from === false ? null : $from + ($direction < 0 ? -1 : 1);
        if ($to === null || ! isset($ids[$to])) {
            return;
        }
        [$ids[$from], $ids[$to]] = [$ids[$to], $ids[$from]];
        DB::transaction(function () use ($ids) {
            foreach ($ids as $position => $questionId) {
                OrderQuestion::query()->whereKey($questionId)->update(['position' => $position]);
            }
        });
    }

    public function delete(AuditLogger $audit): void
    {
        $this->authorize(P::ManageSettings->value);
        $question = OrderQuestion::query()->findOrFail($this->questionId);
        $audit->log('order_question.deleted', $question, $question->only(['place', 'label', 'kind']));
        $question->delete();
        $this->resetForm();
        $this->dispatch('hs-toast', message: 'Question deleted.');
    }

    private function resetForm(): void
    {
        $this->reset(['editing', 'questionId', 'place', 'label', 'help', 'kind', 'choices', 'maxChoices', 'isRequired', 'isActive', 'scope', 'categoryIds', 'productIds', 'productSearch']);
        $this->resetValidation();
    }

    public function render(): View
    {
        $picking = $this->editing && $this->place === 'product' && $this->scope === 'some';
        $term = trim($this->productSearch);
        $all = Category::query()->ordered()->get(['id', 'name', 'parent_id']);

        return view('livewire.admin.order-questions.index', [
            'rows' => OrderQuestion::query()->orderByRaw("place = 'product'")->ordered()->get(),
            'categoryNames' => $all->pluck('name', 'id'),
            // Each main category followed by its sub-categories.
            'categories' => $picking ? $all->whereNull('parent_id')->flatMap(fn (Category $c) => [$c, ...$all->where('parent_id', $c->id)])->values() : collect(),
            'products' => $picking && $this->productIds ? Product::query()->whereIn('id', $this->productIds)->orderBy('name')->get(['id', 'name']) : collect(),
            'found' => $picking && mb_strlen($term) >= 2
                ? Product::query()->where('name', 'like', '%'.addcslashes($term, '%_\\').'%')->whereNotIn('id', $this->productIds)->orderBy('name')->limit(8)->get(['id', 'name'])
                : collect(),
        ]);
    }
}
