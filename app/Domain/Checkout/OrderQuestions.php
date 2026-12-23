<?php

namespace App\Domain\Checkout;

use App\Domain\Bookings\Bookings;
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
            $enforce && $q->is_required ? 'required' : 'nullable',
            ...match ($q->kind) {
                'choice' => ['string', Rule::in($q->choices ?? [])],
                'multi' => ['array', fn (string $attribute, mixed $value, callable $fail) => self::checkSeveral($q, self::several($q, $value), $enforce, $fail)],
                'yesno' => ['string', Rule::in(['yes', 'no'])],
                'date' => ['string', 'date_format:Y-m-d'],
                'long' => ['string', 'max:500'],
                default => ['string', 'max:120'],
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
     * @return array{input: array<int, string|list<string>>, errors: array<int, string>}
     */
    public static function check(Collection $questions, array $input, bool $enforce = true): array
    {
        $clean = [];
        foreach ($questions as $q) {
            $value = $input[$q->id] ?? '';
            if ($q->kind === 'multi') {
                $clean[$q->id] = self::several($q, $value);

                continue;
            }
            $clean[$q->id] = is_scalar($value) ? trim((string) $value) : '';
        }
        $found = Validator::make($clean, self::rules($questions, '', $enforce), [], self::attributes($questions))->errors();
        $errors = [];
        foreach ($questions as $q) {
            if ($found->has((string) $q->id)) {
                $errors[$q->id] = $found->first((string) $q->id);
            }
        }

        return ['input' => array_filter($clean, fn (string|array $v) => $v !== '' && $v !== []), 'errors' => $errors];
    }

    /**
     * What a form starts with: every box of a "choose several" question unticked. Without them, a box ticked
     * while the browser waits for the answer to the one before is lost.
     *
     * @param  Collection<int, OrderQuestion>  $questions
     * @return array<int, list<bool>>
     */
    public static function blank(Collection $questions): array
    {
        return $questions->where('kind', 'multi')->mapWithKeys(fn (OrderQuestion $q) => [$q->id => array_fill(0, count($q->choices ?? []), false)])->all();
    }

    /** @param  array<int|string, mixed>  $input  is anything filled in or ticked? */
    public static function answered(array $input): bool
    {
        return collect($input)->flatten()->contains(fn (mixed $v) => $v !== false && trim((string) $v) !== '');
    }

    /**
     * The copy saved with the order, or null when nothing was answered.
     *
     * @param  Collection<int, OrderQuestion>  $questions
     * @param  array<int|string, mixed>  $input
     * @return list<array{id: int, question: string, answer: string, value?: string|list<string>, extra?: int}>|null value: what was
     *                                                                                                               chosen; extra: poisha it added to each unit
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
                'choice' => $q->withPrice($given[$q->id]),
                'multi' => implode(', ', array_map($q->withPrice(...), $given[$q->id])),
                default => $given[$q->id],
            },
        ] + ($q->kind === 'multi' || self::extra(collect([$q]), $given) > 0 ? ['value' => $given[$q->id], 'extra' => self::extra(collect([$q]), $given)] : []))->values()->all();

        return $copy ?: null;
    }

    /**
     * What the chosen add-ons cost for one unit (poisha). Only choices the owner offers count.
     *
     * @param  Collection<int, OrderQuestion>  $questions
     * @param  array<int|string, mixed>  $input
     */
    public static function extra(Collection $questions, array $input): int
    {
        return (int) $questions->sum(function (OrderQuestion $q) use ($input) {
            $value = $input[$q->id] ?? '';
            $chosen = $q->kind === 'multi' ? self::several($q, $value) : (is_string($value) ? [trim($value)] : []);

            return array_sum(array_map(fn (string $c) => in_array($c, $q->choices ?? [], true) ? $q->priceOf($c) : 0, $chosen));
        });
    }

    /**
     * The choices of a "choose several" question, in the owner's order. Forms send position => ticked, the cart and
     * other systems send the choices themselves. What is not offered is kept, so the check can refuse it.
     *
     * @return list<string>
     */
    private static function several(OrderQuestion $q, mixed $value): array
    {
        $chosen = [];
        foreach (is_array($value) ? $value : [$value] as $position => $one) {
            if (is_bool($one)) {
                $one = $one ? (string) ($q->choices[$position] ?? '?') : '';
            }
            $chosen[] = is_scalar($one) ? trim((string) $one) : '?';
        }
        $chosen = array_values(array_unique(array_filter($chosen, fn (string $c) => $c !== '')));
        $offered = $q->choices ?? [];

        return [...array_values(array_filter($offered, fn (string $c) => in_array($c, $chosen, true))), ...array_values(array_diff($chosen, $offered))];
    }

    /** @param  list<string>  $chosen */
    private static function checkSeveral(OrderQuestion $q, array $chosen, bool $enforce, callable $fail): void
    {
        if (array_diff($chosen, $q->choices ?? []) !== []) {
            $fail(__('validation.in', ['attribute' => '“'.$q->label.'”']));
        } elseif ($q->max_choices && count($chosen) > $q->max_choices) {
            $fail(__('Choose at most :count.', ['count' => $q->max_choices]));
        } elseif ($enforce && $q->is_required && $chosen === []) {
            $fail(__('validation.required', ['attribute' => '“'.$q->label.'”']));
        }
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
            if ($row['id'] === Bookings::ANSWER) {
                $out[] = $row; // changed on the Bookings page only

                continue;
            }
            $text = is_string($changes[$i] ?? null) ? mb_substr(trim($changes[$i]), 0, 500) : $row['answer'];
            if ($text !== '') {
                // A corrected text no longer matches the choice that was ticked.
                $out[] = ['answer' => $text] + ($text === $row['answer'] ? $row : array_diff_key($row, ['value' => 1]));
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
