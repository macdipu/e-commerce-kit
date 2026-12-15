<?php

namespace App\Livewire\Admin\Marketing;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Landing\Models\LandingPage;
use App\Domain\Promotions\Models\Promotion;
use App\Domain\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Automatic bundle offers: "combo price" and "buy more, save more" tiers.
 * The PricingEngine applies them in the cart, checkout and landing pages;
 * combos can also be offered on product pages ("show on product pages").
 */
#[Layout('layouts::admin')]
#[Title('Bundle offers')]
class Offers extends Component
{
    use WithPagination;

    #[Locked]
    public ?int $promotionId = null;

    public string $name = '';

    public string $type = 'combo_price';

    /** combo: [{product_id, variant_id, quantity}] */
    public array $items = [];

    public string $comboPrice = '';

    /** tier: product ids (empty = all) and tiers [{min_qty, percent}] */
    public array $productIds = [];

    public array $tiers = [];

    public ?int $landingPageId = null;

    public string $startsAt = '';

    public string $endsAt = '';

    public bool $isActive = true;

    public bool $showOnProductPages = true;

    public int $priority = 0;

    /** The new/edit bundle popup is open. Only the view; every action checks the permission itself. */
    public bool $formOpen = false;

    public function mount(): void
    {
        $this->authorize(P::ManageCoupons->value);
        $this->freshForm();
    }

    public function create(): void
    {
        $this->authorize(P::ManageCoupons->value);
        $this->freshForm();
        $this->formOpen = true;
    }

    public function edit(int $id): void
    {
        $this->authorize(P::ManageCoupons->value);
        $p = Promotion::query()->findOrFail($id);
        $this->resetForm();
        $this->promotionId = $p->id;
        $this->formOpen = true;
        $this->name = $p->name;
        $this->type = $p->type;
        $this->items = $p->rule['items'] ?? [];
        $this->comboPrice = isset($p->rule['price']) ? Money::toInput((int) $p->rule['price']) : '';
        $this->productIds = $p->rule['product_ids'] ?? [];
        $this->tiers = array_map(fn ($t) => ['min_qty' => $t['min_qty'], 'percent' => (string) ($t['percent_bp'] / 100)], $p->rule['tiers'] ?? []);
        $this->landingPageId = $p->landing_page_id;
        $this->startsAt = $p->starts_at?->format('Y-m-d\TH:i') ?? '';
        $this->endsAt = $p->ends_at?->format('Y-m-d\TH:i') ?? '';
        $this->isActive = $p->is_active;
        $this->showOnProductPages = $p->show_on_product_pages;
        $this->priority = $p->priority;
        if ($this->type === 'combo_price' && $this->tiers === []) {
            $this->tiers = [['min_qty' => 2, 'percent' => '5'], ['min_qty' => 3, 'percent' => '10']];
        }
        if ($this->type === 'quantity_tier' && $this->items === []) {
            $this->items = [['product_id' => null, 'variant_id' => null, 'quantity' => 1], ['product_id' => null, 'variant_id' => null, 'quantity' => 1]];
        }
    }

    public function addItem(): void
    {
        if (count($this->items) < 10) {
            $this->items[] = ['product_id' => null, 'variant_id' => null, 'quantity' => 1];
        }
    }

    public function removeItem(int $i): void
    {
        unset($this->items[$i]);
        $this->items = array_values($this->items);
    }

    public function addTier(): void
    {
        if (count($this->tiers) < 5) {
            $this->tiers[] = ['min_qty' => 2, 'percent' => '5'];
        }
    }

    public function removeTier(int $i): void
    {
        unset($this->tiers[$i]);
        $this->tiers = array_values($this->tiers);
    }

    public function cancel(): void
    {
        $this->freshForm();
        $this->formOpen = false;
    }

    public function save(AuditLogger $audit): void
    {
        $this->authorize(P::ManageCoupons->value);
        $combo = $this->type === 'combo_price';

        $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::in(Promotion::TYPES)],
            'items' => [$combo ? 'required' : 'nullable', 'array', $combo ? 'min:2' : 'min:0', 'max:10'],
            'items.*.product_id' => [$combo ? 'required' : 'nullable', 'integer', Rule::exists('products', 'id')],
            'items.*.variant_id' => ['nullable', 'integer', Rule::exists('product_variants', 'id')],
            'items.*.quantity' => [$combo ? 'required' : 'nullable', 'integer', 'min:1', 'max:20'],
            'comboPrice' => [$combo ? 'required' : 'nullable', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
            'productIds.*' => ['integer', Rule::exists('products', 'id')],
            'tiers' => [$combo ? 'nullable' : 'required', 'array', 'max:5'],
            'tiers.*.min_qty' => [$combo ? 'nullable' : 'required', 'integer', 'min:2', 'max:100'],
            'tiers.*.percent' => [$combo ? 'nullable' : 'required', 'numeric', 'min:0.5', 'max:90'],
            'landingPageId' => ['nullable', 'integer', Rule::exists('landing_pages', 'id')],
            'startsAt' => ['nullable', 'date'],
            'endsAt' => ['nullable', 'date', 'after:startsAt'],
            'isActive' => ['boolean'],
            'showOnProductPages' => ['boolean'],
            'priority' => ['integer', 'min:0', 'max:100'],
        ], ['items.min' => 'A combo needs at least two products (or two of the same product).', 'items.*.product_id.required' => 'Choose a product.']);

        if ($combo) {
            foreach ($this->items as $i => $item) {
                $product = Product::query()->find($item['product_id']);
                if ($product?->isVariable() && ! ProductVariant::query()->where('product_id', $product->id)->whereKey($item['variant_id'])->exists()) {
                    $this->addError("items.$i.variant_id", 'Choose a variation of '.$product->name.'.');

                    return;
                }
            }
        }

        $rule = $combo
            ? ['items' => array_map(fn ($i) => ['product_id' => (int) $i['product_id'], 'variant_id' => $i['variant_id'] ? (int) $i['variant_id'] : null, 'quantity' => (int) $i['quantity']], array_values($this->items)), 'price' => Money::toPoisha($this->comboPrice)]
            : ['product_ids' => array_map('intval', $this->productIds), 'tiers' => array_map(fn ($t) => ['min_qty' => (int) $t['min_qty'], 'percent_bp' => (int) round((float) $t['percent'] * 100)], array_values($this->tiers))];

        $promotion = $this->promotionId ? Promotion::query()->findOrFail($this->promotionId) : new Promotion;
        $promotion->fill([
            'name' => trim($this->name), 'type' => $this->type, 'rule' => $rule,
            'landing_page_id' => $this->landingPageId ?: null, 'starts_at' => $this->startsAt ?: null, 'ends_at' => $this->endsAt ?: null,
            'is_active' => $this->isActive, 'priority' => $this->priority,
            // Only combos can be offered on product pages, and never landing-only offers.
            'show_on_product_pages' => $combo && ! $this->landingPageId && $this->showOnProductPages,
        ])->save();

        $audit->log($this->promotionId ? 'offer.updated' : 'offer.created', $promotion, [], ['name' => $promotion->name, 'type' => $promotion->type, 'show_on_product_pages' => $promotion->show_on_product_pages]);
        $this->freshForm();
        $this->formOpen = false;
        $this->dispatch('hs-toast', message: 'Offer saved.');
    }

    public function toggle(int $id, AuditLogger $audit): void
    {
        $this->authorize(P::ManageCoupons->value);
        $p = Promotion::query()->findOrFail($id);
        $p->update(['is_active' => ! $p->is_active]);
        $audit->log('offer.toggled', $p, [], ['is_active' => $p->is_active]);
    }

    private function freshForm(): void
    {
        $this->resetForm();
        $this->items = [['product_id' => null, 'variant_id' => null, 'quantity' => 1], ['product_id' => null, 'variant_id' => null, 'quantity' => 1]];
        $this->tiers = [['min_qty' => 2, 'percent' => '5'], ['min_qty' => 3, 'percent' => '10']];
    }

    private function resetForm(): void
    {
        $this->reset(['promotionId', 'name', 'type', 'items', 'comboPrice', 'productIds', 'tiers', 'landingPageId', 'startsAt', 'endsAt', 'isActive', 'showOnProductPages', 'priority']);
        $this->resetValidation();
    }

    /**
     * Normal price of each combo at today's prices (shown crossed out).
     *
     * @param  Collection<int, Promotion>  $offers
     * @return array<int, int>
     */
    private function normalPrices(Collection $offers): array
    {
        $combos = $offers->where('type', 'combo_price');
        $items = $combos->flatMap(fn (Promotion $p) => (array) ($p->rule['items'] ?? []));
        $products = Product::query()->whereIn('id', $items->pluck('product_id')->filter()->unique())->get(['id', 'name', 'price'])->keyBy('id');
        $variants = ProductVariant::query()->whereIn('id', $items->pluck('variant_id')->filter()->unique())->get(['id', 'price'])->keyBy('id');

        $out = [];
        foreach ($combos as $p) {
            $out[$p->id] = (int) collect((array) ($p->rule['items'] ?? []))->sum(function ($i) use ($products, $variants) {
                $variant = ! empty($i['variant_id']) ? $variants->get((int) $i['variant_id']) : null;
                $price = $variant->price ?? $products->get((int) ($i['product_id'] ?? 0))->price ?? 0;

                return (int) $price * max(1, (int) ($i['quantity'] ?? 1));
            });
        }

        return $out;
    }

    public function render(): View
    {
        $offers = Promotion::query()->latest('id')->paginate(10);
        $productIds = array_filter(array_column($this->items, 'product_id'));
        $names = Product::query()->whereIn('id', $offers->getCollection()->flatMap(fn (Promotion $p) => array_merge(
            array_column((array) ($p->rule['items'] ?? []), 'product_id'),
            (array) ($p->rule['product_ids'] ?? []),
        ))->unique())->pluck('name', 'id');

        return view('livewire.admin.marketing.offers', [
            'offers' => $offers,
            'names' => $names,
            'normal' => $this->normalPrices($offers->getCollection()),
            'products' => Product::query()->where('type', '!=', 'bundle')->orderBy('name')->get(['id', 'name', 'type']),
            'variants' => ProductVariant::query()->whereIn('product_id', $productIds)->get(['id', 'product_id', 'title'])->groupBy('product_id'),
            'pages' => LandingPage::query()->orderBy('title')->get(['id', 'title']),
        ]);
    }
}
