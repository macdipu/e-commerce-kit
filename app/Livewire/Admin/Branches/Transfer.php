<?php

namespace App\Livewire\Admin\Branches;

use App\Domain\Access\Permission as P;
use App\Domain\Branches\Branches;
use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\StockTransfers;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\ShopTypes\Modules;
use Illuminate\Contracts\View\View;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Move goods from one branch to another. */
#[Layout('layouts::admin')]
#[Title('Move goods')]
class Transfer extends Component
{
    public string $from = '';

    public string $to = '';

    public string $note = '';

    /** @var list<array{product_id: int, variant_id: int|null, quantity: int|string}> */
    public array $lines = [];

    public ?string $error = null;

    public function mount(): void
    {
        $this->allow();
        $choices = Branches::choices(auth()->user());
        $asked = (int) request()->query('from');
        $this->from = (string) (($choices->firstWhere('id', $asked) ?? $choices->first())?->id);
    }

    protected function allow(): void
    {
        $this->authorize(P::ManageInventory->value);
        abort_unless(Modules::on('branches'), 404);
    }

    #[On('order-product-picked')]
    public function addItem(int $productId, ?int $variantId = null): void
    {
        $this->allow();
        foreach ($this->lines as $i => $line) {
            if ($line['product_id'] === $productId && $line['variant_id'] === $variantId) {
                $this->lines[$i]['quantity'] = (int) $line['quantity'] + 1;

                return;
            }
        }
        if (count($this->lines) < StockTransfers::MAX_LINES) {
            $this->lines[] = ['product_id' => $productId, 'variant_id' => $variantId, 'quantity' => 1];
        }
    }

    /** Screen only. */
    public function removeLine(int $index): void
    {
        unset($this->lines[$index]);
        $this->lines = array_values($this->lines);
    }

    public function save(StockTransfers $transfers): void
    {
        $this->allow();
        $this->error = null;
        $this->validate([
            'from' => ['required', 'integer'], 'to' => ['required', 'integer'], 'note' => ['nullable', 'string', 'max:255'],
            'lines' => ['array', 'max:'.StockTransfers::MAX_LINES], 'lines.*.product_id' => ['required', 'integer'], 'lines.*.variant_id' => ['nullable', 'integer'],
            'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:100000'],
        ], ['to.*' => 'Choose where the goods go.', 'from.*' => 'Choose where the goods are.', 'lines.*.quantity.*' => 'Enter how many.']);
        try {
            $transfer = $transfers->move(Branch::query()->findOrFail((int) $this->from), Branch::query()->findOrFail((int) $this->to),
                array_map(fn (array $l) => ['product_id' => (int) $l['product_id'], 'variant_id' => $l['variant_id'] ? (int) $l['variant_id'] : null, 'quantity' => (int) $l['quantity']], $this->lines),
                $this->note, auth()->user());
        } catch (InvalidArgumentException $e) {
            $this->error = $e->getMessage();

            return;
        }
        session()->flash('status', 'Goods moved: '.$transfer->number.'.');
        $this->redirectRoute('admin.branches', navigate: true);
    }

    public function render(): View
    {
        $from = Branch::query()->find((int) $this->from);
        $products = Product::query()->whereKey(array_column($this->lines, 'product_id'))->get()->keyBy('id');
        $variants = ProductVariant::query()->whereKey(array_filter(array_column($this->lines, 'variant_id')))->get()->keyBy('id');

        return view('livewire.admin.branches.transfer', [
            'choices' => Branches::choices(auth()->user()),
            'all' => Branches::active(),
            'fromBranch' => $from,
            'rows' => collect($this->lines)->map(function (array $l) use ($products, $variants, $from) {
                $product = $products->get($l['product_id']);
                $variant = $l['variant_id'] ? $variants->get($l['variant_id']) : null;

                return ['name' => ($product->name ?? 'Removed product').($variant ? ' — '.$variant->title : ''), 'there' => $product && $from ? Branches::stock($from, $product, $variant) : 0];
            }),
        ]);
    }
}
