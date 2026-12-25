<?php

namespace App\Livewire\Admin\Settings\Concerns;

use App\Domain\Access\Permission as P;
use App\Domain\Catalog\Models\Product;
use App\Domain\Content\ShopWindow;
use App\Domain\Support\Money;

/** The "Shop window" card of Settings → Storefront. Saved (and previewed) with the rest of the page; on/off and place are in the list of sections. */
trait EditsShopWindow
{
    /** Taka as typed; empty = no "Under …" tab. */
    public string $windowUnder = '';

    /** @var array<int, int|string> */
    public array $windowProducts = [];

    public string $windowSearch = '';

    public function addWindowProduct(int $id): void
    {
        $this->authorize(P::ManageContent->value);
        if (Product::query()->visible()->whereKey($id)->exists()) {
            $this->windowProducts = ShopWindow::sanitizeProducts([...$this->windowProducts, $id]);
        }
        $this->windowSearch = '';
    }

    public function removeWindowProduct(int $id): void
    {
        $this->authorize(P::ManageContent->value);
        $this->windowProducts = array_values(array_filter($this->windowProducts, fn ($p) => (int) $p !== $id));
    }

    private function loadWindow(): void
    {
        $this->windowProducts = ShopWindow::chosen();
        $under = ShopWindow::under();
        $this->windowUnder = $under > 0 ? Money::toInput($under) : '';
    }

    /** @return array<string, list<string>> */
    private function windowRules(): array
    {
        $this->windowUnder = Money::normaliseDigits(trim($this->windowUnder));

        return [
            'windowUnder' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'windowProducts' => ['array', 'max:'.ShopWindow::MAX_PRODUCTS],
            'windowProducts.*' => ['integer'],
        ];
    }

    /** @return array<string, mixed> */
    private function windowValues(): array
    {
        return [
            ShopWindow::UNDER => Money::toPoisha($this->windowUnder),
            ShopWindow::PRODUCTS => ShopWindow::sanitizeProducts($this->windowProducts) ?: null,
        ];
    }

    /** @return array<string, mixed> */
    private function windowLists(): array
    {
        $ids = ShopWindow::sanitizeProducts($this->windowProducts);
        $term = trim($this->windowSearch);
        $names = $ids ? Product::query()->whereIn('id', $ids)->pluck('name', 'id') : collect();

        return [
            'windowChosen' => collect($ids)->filter(fn ($id) => $names->has($id))->mapWithKeys(fn ($id) => [$id => $names[$id]]),
            'windowFound' => mb_strlen($term) >= 2 && count($ids) < ShopWindow::MAX_PRODUCTS
                ? Product::query()->visible()->where('name', 'like', '%'.addcslashes($term, '%_\\').'%')->whereNotIn('id', $ids)->orderBy('name')->limit(8)->pluck('name', 'id')
                : collect(),
        ];
    }
}
