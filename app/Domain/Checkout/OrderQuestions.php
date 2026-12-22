<?php

namespace App\Domain\Checkout;

use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Models\OrderQuestion;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * The owner's own questions (Admin → Order questions). One place decides which questions
 * apply, checks the answers and turns them into the copy that is saved with the order,
 * for the shop, landing pages, staff orders and AI agents alike.
 *
 * "Input" is question id => what was typed. A "copy" is [{id, question, answer}] in plain words.
 */
class OrderQuestions
{
    /** @var Collection<int, OrderQuestion>|null */
    private ?Collection $active = null;

    /** @var array<int, Collection<int, OrderQuestion>> */
    private array $byProduct = [];

    /** @var Collection<int, int|null>|null category id => parent id */
    private ?Collection $parents = null;

    /** @return Collection<int, OrderQuestion> */
    public function forOrder(): Collection
    {
        return $this->active()->where('place', 'order')->values();
    }

    /** @return Collection<int, OrderQuestion> */
    public function forProduct(Product $product): Collection
    {
        return $this->byProduct[$product->id] ??= $this->active()->where('place', 'product')
            ->filter(fn (OrderQuestion $q) => $q->for_all
                || in_array($product->id, $q->product_ids ?? [], true)
                || ($q->category_ids && array_intersect($this->categoriesOf($product), $q->category_ids)))
            ->values();
    }

    /** Products that cannot be added without an answer. */
    public function mustAnswer(Product $product): bool
    {
        return $this->forProduct($product)->contains(fn (OrderQuestion $q) => $q->is_required);
    }

    /**
     * Rules for a form that keeps its answers in $prefix.<question id>.
     *
     * @param  Collection<int, OrderQuestion>  $questions
     * @return array<string, list<mixed>>
     */
    public static function rules(Collection $questions, string $prefix = '', bool $enforce = true): array
    {
        return $questions->mapWithKeys(fn (OrderQuestion $q) => [self::key($prefix, $q) => [
            $enforce && $q->is_required ? 'required' : 'nullable', 'string',
            ...match ($q->kind) {
                'choice' => [Rule::in($q->choices ?? [])],
                'yesno' => [Rule::in(['yes', 'no'])],
                'date' => ['date_format:Y-m-d'],
                'long' => ['max:500'],
                default => ['max:120'],
            },
        ]])->all();
    }

    /**
     * @param  Collection<int, OrderQuestion>  $questions
     * @return array<string, string>
     */
    public static function attributes(Collection $questions, string $prefix = ''): array
    {
        return $questions->mapWithKeys(fn (OrderQuestion $q) => [self::key($prefix, $q) => '“'.$q->label.'”'])->all();
    }

    /**
     * Only known questions, trimmed and checked. $enforce = false (staff) lets required ones stay empty.
     *
     * @param  Collection<int, OrderQuestion>  $questions
     * @param  array<int|string, mixed>  $input
     * @return array{input: array<int, string>, errors: array<int, string>}
     */
    public static function check(Collection $questions, array $input, bool $enforce = true): array
    {
        $clean = [];
        foreach ($questions as $q) {
            $value = $input[$q->id] ?? '';
            $clean[$q->id] = is_scalar($value) ? trim((string) $value) : '';
        }
        $found = Validator::make($clean, self::rules($questions, '', $enforce), [], self::attributes($questions))->errors();
        $errors = [];
        foreach ($questions as $q) {
            if ($found->has((string) $q->id)) {
                $errors[$q->id] = $found->first((string) $q->id);
            }
        }

        return ['input' => array_filter($clean, fn (string $v) => $v !== ''), 'errors' => $errors];
    }

    /**
     * The copy saved with the order, or null when nothing was answered.
     *
     * @param  Collection<int, OrderQuestion>  $questions
     * @param  array<int|string, mixed>  $input
     * @return list<array{id: int, question: string, answer: string}>|null
     */
    public static function copy(Collection $questions, array $input): ?array
    {
        $given = self::check($questions, $input, false)['input'];
        $copy = $questions->filter(fn (OrderQuestion $q) => isset($given[$q->id]))->map(fn (OrderQuestion $q) => [
            'id' => $q->id,
            'question' => $q->label,
            'answer' => match ($q->kind) {
                'yesno' => $given[$q->id] === 'yes' ? __('Yes') : __('No'),
                'date' => rescue(fn () => Carbon::createFromFormat('Y-m-d', $given[$q->id])->format('d M Y'), $given[$q->id], false),
                default => $given[$q->id],
            },
        ])->values()->all();

        return $copy ?: null;
    }

    /**
     * Staff correct answers that are already on an order (a misspelled name to print).
     *
     * @param  list<array{id: int, question: string, answer: string}>|null  $copy
     * @param  array<int|string, mixed>  $changes  position in the copy => new text
     * @return list<array{id: int, question: string, answer: string}>|null
     */
    public static function correct(?array $copy, array $changes): ?array
    {
        $out = [];
        foreach ($copy ?? [] as $i => $row) {
            $text = is_string($changes[$i] ?? null) ? mb_substr(trim($changes[$i]), 0, 500) : $row['answer'];
            if ($text !== '') {
                $out[] = ['answer' => $text] + $row;
            }
        }

        return $out ?: null;
    }

    /**
     * One line for labels, messages and other systems: "Name to print: Rahim; Gift: Yes".
     *
     * @param  list<array{id: int, question: string, answer: string}>|null  $copy
     */
    public static function text(?array $copy): ?string
    {
        return $copy ? collect($copy)->map(fn (array $a) => $a['question'].': '.preg_replace('/\s+/u', ' ', $a['answer']))->implode('; ') : null;
    }

    /** After the owner changed a question in the same request. */
    public function forget(): void
    {
        $this->active = null;
        $this->byProduct = [];
        $this->parents = null;
    }

    private static function key(string $prefix, OrderQuestion $q): string
    {
        return ($prefix !== '' ? $prefix.'.' : '').$q->id;
    }

    /** @return Collection<int, OrderQuestion> */
    private function active(): Collection
    {
        return $this->active ??= OrderQuestion::query()->where('is_active', true)->ordered()->get()->toBase();
    }

    /** @return list<int> the product's categories and their main categories */
    private function categoriesOf(Product $product): array
    {
        $own = $product->relationLoaded('categories') ? $product->categories->modelKeys() : $product->categories()->pluck('categories.id')->all();
        $this->parents ??= Category::query()->pluck('parent_id', 'id');
        $all = [];
        foreach ($own as $id) {
            while ($id && ! in_array($id, $all, true)) {
                $all[] = $id;
                $id = $this->parents[$id] ?? null;
            }
        }

        return $all;
    }
}
