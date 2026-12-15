<?php

namespace App\Domain\Recommendations;

use App\Domain\Catalog\Models\Product;
use App\Domain\Recommendations\Ai\LlmException;
use App\Domain\Recommendations\Ai\PromptBuilder;
use App\Domain\Recommendations\Ai\ProviderManager;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * "Ask the shop" assistant.
 *  1. The database finds up to 30 candidate products (FULLTEXT + LIKE, in-stock first).
 *  2. The AI only chooses among those ids and writes a short reason.
 *  3. Unknown ids are dropped; products are re-read from the database, so names,
 *     prices and stock always come from the shop, never from the model.
 * Answers are cached (6 h) and a monthly cap limits cost. Any failure falls back
 * to the plain database matches.
 */
class ShoppingAssistant
{
    public const MAX_QUESTION = 300;

    public const MAX_RESULTS = 4;

    public function __construct(private ProviderManager $providers) {}

    /** Shown on the shop: a provider is set up and the owner has not hidden it (Settings → AI assistant). */
    public function enabled(): bool
    {
        return $this->ready() && (bool) settings('ai.show_on_shop', true);
    }

    /** A provider is chosen and set up (it can answer), whether or not it is shown on the shop. */
    public function ready(): bool
    {
        return $this->providers->enabled();
    }

    /**
     * @return array{message: string, products: Collection<int, Product>, reasons: array<int, string>, ai: bool}
     */
    public function ask(string $question): array
    {
        $question = Str::limit(trim(preg_replace('/\s+/u', ' ', strip_tags($question)) ?? ''), self::MAX_QUESTION, '');
        $candidates = $this->candidates($question);
        if ($question === '' || $candidates->isEmpty()) {
            return $this->result('', new Collection, [], false);
        }

        // Tone and owner notes change the answer, so they are part of the cache key.
        $cacheKey = self::cacheKey($question);
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return $this->hydrate($cached['message'], $cached['picks'], true);
        }

        $provider = $this->providers->provider();
        if (! $provider || $this->overMonthlyLimit()) {
            return $this->fallback($candidates);
        }

        try {
            $answer = $provider->pick(
                PromptBuilder::system((string) settings('business.name', config('app.name')), (string) settings('ai.tone', 'friendly'), (string) settings('ai.instructions', '')),
                $question,
                $candidates->map(fn (Product $p) => ['id' => $p->id, 'text' => $this->describe($p)])->values()->all(),
                self::MAX_RESULTS,
            );
        } catch (LlmException $e) {
            Log::warning('Shopping assistant fell back to search results', ['provider' => $provider->key(), 'reason' => $e->getMessage()]);

            return $this->fallback($candidates);
        } finally {
            $this->countCall();
        }

        // Keep only ids we offered, once each, in the model's order.
        $allowed = $candidates->pluck('id')->all();
        $picks = [];
        foreach ($answer->picks as $pick) {
            if (in_array($pick['id'], $allowed, true) && ! isset($picks[$pick['id']]) && count($picks) < self::MAX_RESULTS) {
                $picks[$pick['id']] = Str::limit(trim(strip_tags($pick['reason'])), 200);
            }
        }
        $message = Str::limit(trim(strip_tags($answer->message)), 400);

        Cache::put($cacheKey, ['message' => $message, 'picks' => $picks], 21600);

        return $this->hydrate($message, $picks, true);
    }

    public static function cacheKey(string $question): string
    {
        return 'assistant.'.md5(mb_strtolower(trim($question)).'|'.settings('ai.tone', 'friendly').'|'.settings('ai.instructions', ''));
    }

    /** Remaining answers this month (null = no limit). */
    public function remainingThisMonth(): ?int
    {
        $limit = (int) settings('ai.monthly_limit', 500);

        return $limit <= 0 ? null : max(0, $limit - $this->callsThisMonth());
    }

    public function callsThisMonth(): int
    {
        return (int) Cache::get($this->counterKey(), 0);
    }

    /** @return Collection<int, Product> */
    private function candidates(string $question): Collection
    {
        if ($question === '') {
            return new Collection;
        }
        $words = array_values(array_filter(preg_split('/[^\p{L}\p{N}]+/u', $question) ?: [], fn ($w) => mb_strlen($w) >= 3));
        $natural = implode(' ', $words);

        $query = Product::query()->visible()->with('categories:id,name');
        $matches = $words === [] ? new Collection : (clone $query)
            ->where(function ($q) use ($natural, $words) {
                $q->whereFullText(['name', 'short_description'], $natural);
                foreach (array_slice($words, 0, 6) as $w) {
                    $like = '%'.addcslashes($w, '%_\\').'%';
                    $q->orWhere('name', 'like', $like)
                        ->orWhereHas('categories', fn ($c) => $c->where('name', 'like', $like))
                        ->orWhereHas('tags', fn ($t) => $t->where('name', 'like', $like));
                }
            })
            ->orderByDesc('sold_count')->limit(30)->get();

        // Too few matches (e.g. "gift for my mother"): let the model choose from best sellers too.
        if ($matches->count() < 8) {
            $more = (clone $query)->whereNotIn('id', $matches->pluck('id'))->orderByDesc('sold_count')->limit(30 - $matches->count())->get();
            $matches = $matches->concat($more);
        }

        return new Collection($matches->filter(fn (Product $p) => $p->isVariable() || $p->isBundle() || $p->inStock())->values()->all());
    }

    private function describe(Product $product): string
    {
        $category = $product->categories->first()?->name;
        $text = $product->name.($category ? ' ['.$category.']' : '').($product->unit_label ? ' ('.$product->unit_label.')' : '');
        $summary = trim(preg_replace('/\s+/u', ' ', strip_tags((string) ($product->short_description ?: $product->description))) ?? '');

        return Str::limit($text.($summary !== '' ? ' — '.$summary : ''), 220);
    }

    /** @param Collection<int, Product> $candidates */
    private function fallback(Collection $candidates): array
    {
        $ids = $candidates->take(self::MAX_RESULTS)->pluck('id')->all();

        return $this->hydrate('', array_fill_keys($ids, ''), false);
    }

    /** @param array<int, string> $picks id => reason */
    private function hydrate(string $message, array $picks, bool $ai): array
    {
        $products = Product::query()->visible()->forCards()->whereIn('id', array_keys($picks))->get()->keyBy('id');
        $ordered = array_values(array_filter(array_map(fn ($id) => $products->get($id), array_keys($picks))));

        return $this->result($message, new Collection($ordered), $picks, $ai);
    }

    private function result(string $message, Collection $products, array $reasons, bool $ai): array
    {
        return ['message' => $message, 'products' => $products, 'reasons' => $reasons, 'ai' => $ai];
    }

    private function overMonthlyLimit(): bool
    {
        return $this->remainingThisMonth() === 0;
    }

    private function countCall(): void
    {
        Cache::add($this->counterKey(), 0, now()->addDays(40));
        Cache::increment($this->counterKey());
    }

    private function counterKey(): string
    {
        return 'ai.calls.'.now()->format('Ym');
    }
}
