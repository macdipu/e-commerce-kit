<?php

namespace App\Livewire\Admin\Products;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Branches\Branches;
use App\Domain\Catalog\Actions\SaveProduct;
use App\Domain\Catalog\ColourNames;
use App\Domain\Catalog\Enums\DetailKind;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Enums\ProductType;
use App\Domain\Catalog\Exceptions\InsufficientStock;
use App\Domain\Catalog\FeaturedProducts;
use App\Domain\Catalog\Jobs\NotifyProductAlerts;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductAlert;
use App\Domain\Catalog\Models\ProductDetail;
use App\Domain\Catalog\Models\ProductDetailValue;
use App\Domain\Catalog\Models\ProductImage;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Catalog\ProductLinks;
use App\Domain\Catalog\Services\ImageProcessor;
use App\Domain\Finance\Vat;
use App\Domain\Media\UploadRules;
use App\Domain\Payments\PaymentManager;
use App\Domain\Recommendations\FrequentlyBoughtTogether;
use App\Domain\Shipping\Models\DeliveryZone;
use App\Domain\Support\Money;
use App\Domain\Warranty\Warranty;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

#[Layout('layouts::admin')]
class Form extends Component
{
    use WithFileUploads;

    public const MAX_TAGS = 10;

    #[Locked]
    public ?int $productId = null;

    public string $type = 'simple';

    public string $name = '';

    public string $brand = '';

    public string $slug = '';

    /** Optional short link, e.g. "eid-panjabi" for shop.com/eid-panjabi (D-060). */
    public string $customPath = '';

    public string $sku = '';

    public string $shortDescription = '';

    public string $description = '';

    public string $price = '';

    public string $compareAtPrice = '';

    public string $costPrice = '';

    public bool $trackStock = true;

    public string $stock = '0';

    public string $lowStockThreshold = '5';

    public bool $allowBackorder = false;

    /** off | waitlist | preorder */
    public string $preorderMode = 'off';

    public int|string $preorderAdvancePercent = 50;

    public string $preorderNote = '';

    public string $bundleStockMode = 'components';

    public string $status = 'draft';

    public bool $isFeatured = false;

    public string $weightGrams = '';

    public string $unitLabel = '';

    /** Percent; empty = the shop's rate (Settings → Business). */
    public string $vatRate = '';

    public string $warrantyMonths = '';

    public bool $hasSerials = false;

    public string $videoUrl = '';

    /** default | free | fixed (see Product::DELIVERY_*) */
    public string $deliveryChargeMode = 'default';

    public string $deliveryCharge = '';

    public string $seoTitle = '';

    public string $seoDescription = '';

    /** @var list<int|string> */
    public array $categoryIds = [];

    public string $tags = '';

    /**
     * Product details by id: list of choice ids, a number, "1" / "0" (yes / no), or text.
     *
     * @var array<int, mixed>
     */
    public array $details = [];

    /** @var array<int, array<string, mixed>> name, values (comma separated), colours (value => "#e02424") */
    public array $options = [];

    /** @var array<int, array<string, mixed>> rows edited in the browser (id, title, values, sku, price, compareAtPrice, stock, isActive, costPrice, weight, lowStock, photo: image id, "n0" = first new upload, or empty) */
    public array $variants = [];

    /** @var list<array{productId: int|string|null, variantId: int|string|null, quantity: int|string}> */
    public array $bundleItems = [];

    /**
     * The stock numbers this page showed when it was opened ("own" = the product itself, else the
     * variation id). Only the difference staff typed is saved, so units sold meanwhile stay sold.
     *
     * @var array<int|string, int>
     */
    #[Locked]
    public array $shownStock = [];

    /**
     * The cost prices this page showed (poisha), with the same keys. A cost staff did not change is not
     * saved, so the average cost of goods received meanwhile stays.
     *
     * @var array<int|string, int|null>
     */
    #[Locked]
    public array $shownCost = [];

    /** "Frequently bought together": up to 3 product ids shown with this one (empty = automatic). */
    public array $pairedIds = [];

    /** @var list<array{id: int, url: string, alt: string}> */
    public array $images = [];

    /** @var list<int> */
    #[Locked]
    public array $removedImageIds = [];

    /** @var array<int, TemporaryUploadedFile> */
    public array $uploads = [];

    public function mount(?Product $product = null): void
    {
        if ($product?->exists) {
            $this->authorize(P::EditProducts->value);
            $this->fillFrom($product->load(['categories', 'tags', 'options.values', 'variants.optionValues', 'bundleItems', 'images', 'pairedProducts:id']));
        } else {
            $this->authorize(P::CreateProducts->value);
            $this->options = [['name' => 'Size', 'values' => '']];
        }
        $this->pairedIds = array_pad($this->pairedIds, FrequentlyBoughtTogether::MAX, '');
        $this->fillDetails($product?->exists ? $product : null);
    }

    /** Every detail gets an (empty) answer, so the boxes on the page have something to fill. */
    private function fillDetails(?Product $p): void
    {
        $saved = $p ? $p->detailValues->groupBy('product_detail_id') : collect();
        foreach (ProductDetail::query()->get(['id', 'kind', 'multiple', 'standard_table']) as $detail) {
            $values = $saved->get($detail->id);
            $this->details[$detail->id] = match ($detail->kind) {
                // Several answers: a list of choice ids (tick boxes). One answer: one id (radio buttons).
                DetailKind::Choice => $detail->multiple
                    ? ($values?->pluck('product_detail_choice_id')->map(fn ($id) => (string) $id)->all() ?? [])
                    : (string) $values?->first()?->product_detail_choice_id,
                DetailKind::Number => $values ? ProductDetailValue::plainNumber($values->first()->number_value) : '',
                DetailKind::YesNo => $values ? (string) (int) $values->first()->number_value : '',
                DetailKind::Date => (string) $values?->first()?->date_value?->toDateString(),
                DetailKind::Text => $values ? (string) $values->first()->text_value : '',
                // Its own table; else '' = the standard one. A standard table without values (nutrition facts)
                // is opened ready to fill in, since each product has its own numbers.
                DetailKind::Table => $values?->first()->table_value
                    ?? (ProductDetail::tableFilledIn($detail->standard_table) ? '' : ($detail->standard_table ?? '')),
            };
        }
    }

    /** Gives the product its own copy of a Table specification, to change. */
    public function tableOwn(int $id): void
    {
        $detail = ProductDetail::query()->where('kind', DetailKind::Table->value)->find($id);
        if ($detail && ! is_array($this->details[$id] ?? null)) {
            $this->details[$id] = $detail->standard_table ?? ['columns' => ['', ''], 'rows' => [['', '']], 'note' => null];
        }
    }

    /** Back to the standard table of the specification. */
    public function tableStandard(int $id): void
    {
        if (is_array($this->details[$id] ?? null)) {
            $this->details[$id] = '';
        }
    }

    public function tableAddRow(int $id): void
    {
        $table = $this->details[$id] ?? null;
        if (is_array($table) && count($table['rows'] ?? []) < ProductDetail::MAX_ROWS) {
            $this->details[$id]['rows'][] = array_fill(0, max(1, count($table['columns'] ?? [])), '');
        }
    }

    public function tableRemoveRow(int $id, int $row): void
    {
        if (is_array($this->details[$id] ?? null) && isset($this->details[$id]['rows'][$row])) {
            unset($this->details[$id]['rows'][$row]);
            $this->details[$id]['rows'] = array_values($this->details[$id]['rows']);
        }
    }

    /**
     * The details asked for in the chosen categories.
     *
     * @return Collection<int, ProductDetail>
     */
    private function askedDetails(): Collection
    {
        $all = ProductDetail::query()->ordered()->with(['choices', 'categories:id'])->get();
        if ($all->isEmpty()) {
            return $all;
        }
        $parentOf = Category::query()->pluck('parent_id', 'id');

        return $all->filter(fn (ProductDetail $d) => $d->appliesTo(array_map('intval', $this->categoryIds), $parentOf))->values();
    }

    private function fillFrom(Product $p): void
    {
        $this->productId = $p->id;
        $this->type = $p->type->value;
        $this->name = $p->name;
        $this->brand = (string) $p->brand;
        $this->slug = $p->slug;
        $this->customPath = (string) $p->custom_path;
        $this->sku = (string) $p->sku;
        $this->shortDescription = (string) $p->short_description;
        $this->description = (string) $p->description;
        $this->price = Money::toInput($p->price);
        $this->compareAtPrice = Money::toInput($p->compare_at_price);
        $this->costPrice = Money::toInput($p->cost_price);
        $this->trackStock = $p->track_stock;
        $this->stock = (string) $p->stock;
        $this->lowStockThreshold = (string) $p->low_stock_threshold;
        $this->allowBackorder = $p->allow_backorder;
        $this->preorderMode = $p->preorder_mode;
        $this->preorderAdvancePercent = $p->advancePercent();
        $this->preorderNote = (string) $p->preorder_note;
        $this->bundleStockMode = $p->bundle_stock_mode;
        $this->status = $p->status->value;
        $this->isFeatured = $p->is_featured;
        $this->weightGrams = (string) $p->weight_grams;
        $this->unitLabel = (string) $p->unit_label;
        $this->vatRate = Vat::text($p->vat_rate);
        $this->warrantyMonths = (string) $p->warranty_months;
        $this->hasSerials = $p->has_serials;
        $this->videoUrl = (string) $p->video_url;
        $this->deliveryChargeMode = $p->delivery_charge_mode ?: Product::DELIVERY_DEFAULT;
        $this->deliveryCharge = Money::toInput($p->delivery_charge);
        $this->seoTitle = (string) $p->seo_title;
        $this->seoDescription = (string) $p->seo_description;
        $this->categoryIds = $p->categories->pluck('id')->all();
        $this->tags = $p->tags->pluck('name')->implode(', ');

        $this->options = $p->options->map(fn ($o) => [
            'name' => $o->name,
            'values' => $o->values->pluck('value')->implode(', '),
            'colours' => $o->values->whereNotNull('colour')->pluck('colour', 'value')->all(),
        ])->all() ?: [['name' => 'Size', 'values' => '']];

        $this->variants = $p->variants->map(fn ($v) => [
            'id' => $v->id,
            'title' => $v->title,
            'values' => $p->options->map(fn ($o) => (string) $v->optionValues->firstWhere('product_option_id', $o->id)?->value)->all(),
            'sku' => (string) $v->sku,
            'price' => Money::toInput($v->price),
            'compareAtPrice' => Money::toInput($v->compare_at_price),
            'stock' => (string) $v->stock,
            'isActive' => $v->is_active,
            'costPrice' => Money::toInput($v->cost_price),
            'weight' => (string) $v->weight_grams,
            'lowStock' => (string) $v->low_stock_threshold,
            'photo' => (string) $v->image_id,
        ])->all();

        $this->bundleItems = $p->bundleItems->map(fn ($b) => [
            'productId' => $b->component_product_id,
            'variantId' => $b->component_variant_id,
            'quantity' => $b->quantity,
        ])->all();

        $this->pairedIds = $p->pairedProducts->pluck('id')->map(fn ($id) => (string) $id)->pad(FrequentlyBoughtTogether::MAX, '')->all();

        $this->images = $p->images->map(fn (ProductImage $i) => ['id' => $i->id, 'url' => $i->url('thumb'), 'alt' => (string) $i->alt])->all();
        $this->rememberStock();
    }

    private function rememberStock(): void
    {
        $this->shownStock = ['own' => (int) $this->stock]
            + collect($this->variants)->filter(fn ($v) => ! empty($v['id']))->mapWithKeys(fn ($v) => [(int) $v['id'] => (int) $v['stock']])->all();
        $this->shownCost = ['own' => self::poisha($this->costPrice)]
            + collect($this->variants)->filter(fn ($v) => ! empty($v['id']))->mapWithKeys(fn ($v) => [(int) $v['id'] => self::poisha((string) ($v['costPrice'] ?? ''))])->all();
    }

    private static function poisha(string $taka): ?int
    {
        return $taka === '' ? null : Money::toPoisha($taka);
    }

    // ---- Category + sub category (the design's two selects) ------------------

    /**
     * Read the chosen categories as the design shows them: one main category, one sub
     * category under it, and any other categories the product is also listed in.
     *
     * @param  Collection<int, Category>  $categories
     * @return array{main: ?int, sub: ?int, extra: list<int>}
     */
    private function categoryPick(Collection $categories): array
    {
        $parentOf = $categories->pluck('parent_id', 'id');
        $ids = array_values(array_filter(array_map('intval', $this->categoryIds), fn ($id) => $parentOf->has($id)));
        $main = null;
        $sub = null;
        if ($ids) {
            $first = $ids[0];
            if ($parentOf[$first]) {
                [$main, $sub] = [(int) $parentOf[$first], $first];
            } else {
                $main = $first;
                $sub = collect($ids)->first(fn ($id) => (int) $parentOf[$id] === $main);
            }
        }
        $extra = array_values(array_diff($ids, array_filter([$main, $sub])));

        return ['main' => $main, 'sub' => $sub, 'extra' => $extra];
    }

    /** Choose the main category; the sub category is cleared, other listings stay. */
    public function pickCategory(string $id): void
    {
        $categories = Category::query()->get(['id', 'parent_id']);
        $pick = $this->categoryPick($categories);
        $id = ctype_digit($id) && $categories->contains('id', (int) $id) ? (int) $id : null;
        $this->categoryIds = array_values(array_filter([$id, ...$pick['extra']]));
    }

    /** Choose a sub category under the chosen main category. */
    public function pickSubCategory(string $id): void
    {
        $categories = Category::query()->get(['id', 'parent_id']);
        $pick = $this->categoryPick($categories);
        $sub = ctype_digit($id) ? $categories->firstWhere('id', (int) $id) : null;
        $sub = $sub && $pick['main'] && (int) $sub->parent_id === $pick['main'] ? $sub->id : null;
        $this->categoryIds = array_values(array_unique(array_filter([$pick['main'], $sub, ...$pick['extra']])));
    }

    /** Stop listing the product in one of its extra categories. */
    public function removeCategory(int $id): void
    {
        $this->categoryIds = array_values(array_filter($this->categoryIds, fn ($c) => (int) $c !== $id));
    }

    // ---- Variations -------------------------------------------------------

    /** The design's "Add option" on a product with one price: turn it into a product with variations. */
    public function startVariations(): void
    {
        if ($this->type !== 'simple') {
            return;
        }
        $this->type = 'variable';
        if (! $this->options) {
            $this->options = [['name' => 'Size', 'values' => '']];
        }
    }

    public function addOption(): void
    {
        if (count($this->options) < 3) {
            $this->options[] = ['name' => '', 'values' => ''];
        }
    }

    public function removeOption(int $index): void
    {
        unset($this->options[$index]);
        $this->options = array_values($this->options);
    }

    /** The values typed for an option. @return list<string> */
    public static function valueList(string $values): array
    {
        return array_values(array_unique(array_filter(array_map('trim', explode(',', $values)), fn ($v) => $v !== '')));
    }

    /** Choose the colour circle of one value ("" = back to automatic). */
    public function setColour(int $option, string $value, string $hex): void
    {
        if (! isset($this->options[$option]) || ! in_array($value, self::valueList((string) $this->options[$option]['values']), true)) {
            return;
        }
        $colours = (array) ($this->options[$option]['colours'] ?? []);
        unset($colours[$value]);
        if (preg_match(ColourNames::HEX, $hex)) {
            $colours[$value] = strtolower($hex);
        }
        $this->options[$option]['colours'] = $colours;
    }

    /** One photo for every variation with this value, e.g. all sizes of "Red". */
    public function setPhotoFor(int $option, string $value, string $photo): void
    {
        foreach ($this->variantsWith($option, $value) as $i) {
            $this->variants[$i]['photo'] = $photo;
        }
    }

    /**
     * Rows of the variations with this value. Options without a name or values make no variations,
     * so they are skipped when counting which value of a variation belongs to this option.
     *
     * @return list<int>
     */
    public function variantsWith(int $option, string $value): array
    {
        $used = array_keys(array_filter($this->options, fn ($o) => trim((string) $o['name']) !== '' && self::valueList((string) $o['values'])));
        $axis = array_search($option, $used, true);

        return $axis === false ? [] : array_keys(array_filter($this->variants, fn ($v) => ($v['values'][$axis] ?? null) === $value));
    }

    /** @return list<string> photos a variation can use: saved ones by id, new ones as "n0", "n1"… */
    private function photoKeys(): array
    {
        return [...array_map(fn ($i) => (string) $i['id'], $this->images), ...array_map(fn ($i) => 'n'.$i, array_keys($this->uploads))];
    }

    /** A photo was taken away: variations go back to the cover photo, and later new photos move up one place. */
    private function forgetPhoto(string $key): void
    {
        foreach ($this->variants as $i => $variant) {
            $photo = (string) ($variant['photo'] ?? '');
            if ($photo === $key) {
                $photo = '';
            } elseif (str_starts_with($key, 'n') && str_starts_with($photo, 'n') && (int) substr($photo, 1) > (int) substr($key, 1)) {
                $photo = 'n'.((int) substr($photo, 1) - 1);
            }
            $this->variants[$i]['photo'] = $photo;
        }
    }

    /** Build every combination of option values, keeping existing rows (matched by title). */
    public function generateVariants(): void
    {
        $axes = [];
        foreach ($this->options as $option) {
            $values = self::valueList((string) $option['values']);
            if (trim((string) $option['name']) !== '' && $values) {
                $axes[] = $values;
            }
        }
        if (! $axes) {
            $this->addError('options', 'Add an option name and at least one value, e.g. Size: S, M, L.');

            return;
        }

        $combos = [[]];
        foreach ($axes as $values) {
            $next = [];
            foreach ($combos as $combo) {
                foreach ($values as $value) {
                    $next[] = [...$combo, $value];
                }
            }
            $combos = $next;
        }
        if (count($combos) > 100) {
            $this->addError('options', 'That would create more than 100 variations. Use fewer values.');

            return;
        }

        $existing = collect($this->variants)->keyBy('title');
        $this->variants = array_map(function (array $values) use ($existing) {
            $title = implode(' / ', $values);

            return $existing->has($title) ? [...$existing[$title], 'values' => $values] : [
                'id' => null, 'title' => $title, 'values' => $values, 'sku' => '',
                'price' => $this->price, 'compareAtPrice' => $this->compareAtPrice, 'stock' => '0', 'isActive' => true,
                'costPrice' => '', 'weight' => '', 'lowStock' => '', 'photo' => '',
            ];
        }, $combos);
        $this->resetErrorBag('options');
    }

    public function removeVariant(int $index): void
    {
        unset($this->variants[$index]);
        $this->variants = array_values($this->variants);
    }

    // ---- Bundles ----------------------------------------------------------

    public function addBundleItem(): void
    {
        $this->bundleItems[] = ['productId' => null, 'variantId' => null, 'quantity' => 1];
    }

    public function removeBundleItem(int $index): void
    {
        unset($this->bundleItems[$index]);
        $this->bundleItems = array_values($this->bundleItems);
    }

    // ---- Images -----------------------------------------------------------

    public function removeImage(int $index): void
    {
        if (isset($this->images[$index])) {
            $this->forgetPhoto((string) $this->images[$index]['id']);
            $this->removedImageIds[] = (int) $this->images[$index]['id'];
            unset($this->images[$index]);
            $this->images = array_values($this->images);
        }
    }

    public function moveImage(int $index, int $direction): void
    {
        $target = $index + $direction;
        if (isset($this->images[$index], $this->images[$target])) {
            [$this->images[$index], $this->images[$target]] = [$this->images[$target], $this->images[$index]];
        }
    }

    public function removeUpload(int $index): void
    {
        if (! isset($this->uploads[$index])) {
            return;
        }
        $this->forgetPhoto('n'.$index);
        unset($this->uploads[$index]);
        $this->uploads = array_values($this->uploads);
    }

    // ---- Validation & save -----------------------------------------------

    protected function rules(): array
    {
        $money = ['nullable', 'regex:/^\d{1,9}(\.\d{1,2})?$/'];

        $rules = [
            'type' => ['required', Rule::enum(ProductType::class)],
            'name' => ['required', 'string', 'max:200'],
            'brand' => ['nullable', 'string', 'max:80'],
            'slug' => ['nullable', 'string', 'max:200', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            // Never a word the shop already uses, and one product per short link (ProductLinks).
            'customPath' => ['nullable', 'string', function ($attr, $value, $fail) {
                if (($problem = ProductLinks::problem(Str::lower(trim((string) $value)), $this->productId)) !== null) {
                    $fail($problem);
                }
            }],
            // One list of SKUs across products and variations: EcomDrive matches products by SKU.
            'sku' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9._\-\/]+$/', Rule::unique('products', 'sku')->ignore($this->productId),
                Rule::unique('product_variants', 'sku')->where(fn ($q) => $q->where('product_id', '!=', (int) $this->productId))],
            'shortDescription' => ['nullable', 'string', 'max:500'],
            'description' => ['nullable', 'string', 'max:100000'],
            'price' => $this->type === 'variable' ? $money : ['required', ...array_slice($money, 1)],
            'compareAtPrice' => $money,
            'costPrice' => $money,
            'trackStock' => ['boolean'],
            // Below zero = pre-ordered units still owed to customers.
            'stock' => ['required', 'integer', 'min:-1000000', 'max:1000000'],
            'lowStockThreshold' => ['required', 'integer', 'min:0', 'max:100000'],
            'allowBackorder' => ['boolean'],
            'preorderMode' => ['required', Rule::in([Product::PREORDER_OFF, Product::PREORDER_WAITLIST, Product::PREORDER_OPEN])],
            'preorderAdvancePercent' => ['required', 'integer', Rule::in(Product::ADVANCE_CHOICES)],
            'preorderNote' => ['nullable', 'string', 'max:190'],
            'bundleStockMode' => ['required', Rule::in(['components', 'own'])],
            'status' => ['required', Rule::enum(ProductStatus::class)],
            'isFeatured' => ['boolean'],
            'weightGrams' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'unitLabel' => ['nullable', 'string', 'max:40'],
            'vatRate' => Vat::RULE,
            'warrantyMonths' => ['nullable', 'integer', 'min:0', 'max:'.Warranty::MAX_MONTHS],
            'hasSerials' => ['boolean'],
            'videoUrl' => ['nullable', 'string', 'max:255', function ($attr, $value, $fail) {
                if (filled($value) && Product::youtubeIdFrom($value) === null) {
                    $fail('Paste a YouTube video link, for example https://www.youtube.com/watch?v=… or https://youtu.be/…');
                }
            }],
            'deliveryChargeMode' => ['required', Rule::in(Product::DELIVERY_MODES)],
            'deliveryCharge' => $this->deliveryChargeMode === Product::DELIVERY_FIXED ? ['required', ...array_slice($money, 1)] : $money,
            'seoTitle' => ['nullable', 'string', 'max:160'],
            'seoDescription' => ['nullable', 'string', 'max:320'],
            'categoryIds' => ['array'],
            'categoryIds.*' => ['integer', Rule::exists('categories', 'id')],
            'tags' => ['nullable', 'string', 'max:500', function ($attr, $value, $fail) {
                if (count(self::tagList((string) $value)) > self::MAX_TAGS) {
                    $fail('Use at most '.self::MAX_TAGS.' tags.');
                }
            }],
            'options' => ['array', 'max:3'],
            'options.*.name' => ['nullable', 'string', 'max:60'],
            'options.*.values' => ['nullable', 'string', 'max:500'],
            'options.*.colours' => ['nullable', 'array', 'max:100'],
            'options.*.colours.*' => ['regex:'.ColourNames::HEX],
            'variants' => [$this->type === 'variable' ? 'required' : 'nullable', 'array', 'max:100'],
            'variants.*.title' => ['required', 'string', 'max:160', 'distinct'],
            'variants.*.sku' => ['nullable', 'string', 'max:64', 'distinct', 'regex:/^[A-Za-z0-9._\-\/]+$/', 'different:sku',
                Rule::unique('products', 'sku'),
                Rule::unique('product_variants', 'sku')->where(fn ($q) => $q->where('product_id', '!=', (int) $this->productId))],
            'variants.*.price' => ['required', ...array_slice($money, 1)],
            'variants.*.compareAtPrice' => $money,
            'variants.*.stock' => ['required', 'integer', 'min:0', 'max:1000000'],
            'variants.*.isActive' => ['boolean'],
            'variants.*.costPrice' => $money,
            'variants.*.weight' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'variants.*.lowStock' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'variants.*.photo' => ['nullable', Rule::in($this->photoKeys())],
            'bundleItems' => [$this->type === 'bundle' ? 'required' : 'nullable', 'array', 'max:20'],
            'bundleItems.*.productId' => ['required', 'integer', Rule::exists('products', 'id')->whereNull('deleted_at')->whereNot('type', 'bundle')],
            'bundleItems.*.variantId' => ['nullable', 'integer', Rule::exists('product_variants', 'id')],
            'bundleItems.*.quantity' => ['required', 'integer', 'min:1', 'max:100'],
            'pairedIds' => ['array', 'max:'.FrequentlyBoughtTogether::MAX],
            'pairedIds.*' => ['nullable', 'integer', Rule::exists('products', 'id')->whereNull('deleted_at')->where('type', 'simple')],
            'images' => ['array'],
            'images.*.alt' => ['nullable', 'string', 'max:200'],
            'uploads' => UploadRules::photos(12)[0],
            'uploads.*' => UploadRules::photos(12)[1],
        ];

        foreach ($this->askedDetails() as $detail) {
            $key = 'details.'.$detail->id;
            $choice = Rule::exists('product_detail_choices', 'id')->where('product_detail_id', $detail->id);
            $rules[$key] = [$detail->required ? 'required' : 'nullable', ...match ($detail->kind) {
                DetailKind::Choice => $detail->multiple ? ['array', 'max:'.ProductDetail::MAX_CHOICES] : ['integer', $choice],
                DetailKind::Number => ['numeric', 'decimal:0,3', 'min:0', 'max:99999999'],
                DetailKind::YesNo => [Rule::in(['0', '1'])],
                DetailKind::Date => ['date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before_or_equal:2200-12-31'],
                DetailKind::Text => ['string', 'max:255'],
                DetailKind::Table => [],
            }];
            if ($detail->kind === DetailKind::Table) {
                // '' = the standard table. Required: a product needs a table with values, its own or the standard one.
                $rules[$key] = ['nullable', function (string $attribute, mixed $value, \Closure $fail) use ($detail) {
                    if ($value !== '' && $value !== null && ! is_array($value)) {
                        $fail('This table could not be read.');
                    } elseif ($detail->required && ! ProductDetail::tableFilledIn(is_array($value) ? ProductDetail::cleanTable($value) : $detail->standard_table)) {
                        $fail('Fill in '.$detail->name.'.');
                    }
                }];
                $rules[$key.'.rows'] = ['sometimes', 'array', 'max:'.ProductDetail::MAX_ROWS];
                $rules[$key.'.rows.*'] = ['array', 'max:'.ProductDetail::MAX_COLUMNS];
                $rules[$key.'.rows.*.*'] = ['nullable', 'string', 'max:40'];
            }
            if ($detail->kind === DetailKind::Choice && $detail->multiple) {
                $rules[$key.'.*'] = ['integer', $choice];
            }
        }

        // Without the "Adjust stock" permission the stock values from the browser are
        // not used at all (see payload()), so they are not checked either.
        if (! $this->canAdjustStock()) {
            unset($rules['stock'], $rules['variants.*.stock']);
        }

        return $rules;
    }

    /** Changing stock needs the same permission here as on the products list ("Adjust stock"). */
    private function canAdjustStock(): bool
    {
        return (bool) auth()->user()?->can(P::ManageInventory->value) && Branches::atMain(auth()->user());
    }

    protected function messages(): array
    {
        return [
            'price.regex' => 'Enter a price, e.g. 850 or 850.50.',
            'deliveryCharge.required' => 'Enter the delivery charge for this product, e.g. 80.',
            'deliveryCharge.regex' => 'Enter an amount, e.g. 80.',
            'variants.*.price.regex' => 'Enter a price.',
            'variants.*.costPrice.regex' => 'Enter the cost.',
            'variants.*.photo.in' => 'Choose one of this product’s photos.',
            'variants.required' => 'Add your variations, then click “Generate variations”.',
            'bundleItems.required' => 'Add at least one product to the bundle.',
            'slug.regex' => 'Use only lowercase English letters, numbers and dashes.',
            ...UploadRules::messages('uploads.*'),
            'uploads.max' => 'You can add up to 12 images at a time.',
        ];
    }

    protected function validationAttributes(): array
    {
        $details = [];
        foreach (ProductDetail::query()->pluck('name', 'id') as $id => $name) {
            $details['details.'.$id] = $name;
            $details['details.'.$id.'.*'] = $name;
        }

        return $details + ['variants.*.title' => 'variation name', 'variants.*.sku' => 'variation SKU', 'variants.*.weight' => 'weight', 'variants.*.lowStock' => 'low-stock alert', 'bundleItems.*.productId' => 'bundle product'];
    }

    /** "Save as draft": saved but hidden from the shop. */
    public function saveDraft(SaveProduct $saver, ImageProcessor $processor, AuditLogger $audit): void
    {
        $this->status = ProductStatus::Draft->value;
        $this->save($saver, $processor, $audit);
    }

    /** "Publish product": saved and visible in the shop. */
    public function publish(SaveProduct $saver, ImageProcessor $processor, AuditLogger $audit): void
    {
        $this->status = ProductStatus::Active->value;
        $this->save($saver, $processor, $audit);
    }

    /** Clean tag names from the comma separated box (empty and repeated names removed). */
    public static function tagList(string $tags): array
    {
        return collect(explode(',', $tags))->map(fn ($t) => trim($t))->filter()
            ->unique(fn ($t) => Str::lower($t))->values()->all();
    }

    /**
     * How complete the product is, for the "Product completion" chip: each step the
     * shop needs before customers see a good product page.
     *
     * @return array{percent: int, missing: list<string>}
     */
    public function completion(): array
    {
        $steps = [
            'Product title' => trim($this->name) !== '',
            'Description' => trim(strip_tags($this->description)) !== '' || trim($this->shortDescription) !== '',
            'Photo' => count($this->images) + count($this->uploads) > 0,
            'Price' => $this->type === 'variable' ? count($this->variants) > 0 : trim($this->price) !== '' && trim($this->price) !== '0',
            'Category' => count($this->categoryIds) > 0,
            'Stock' => ! $this->trackStock || $this->type !== 'simple' || (int) $this->stock > 0 || $this->preorderMode !== 'off',
            'Tags' => self::tagList($this->tags) !== [],
        ];
        $done = count(array_filter($steps));

        return ['percent' => (int) round($done * 100 / count($steps)), 'missing' => array_keys(array_filter($steps, fn ($ok) => ! $ok))];
    }

    public function save(SaveProduct $saver, ImageProcessor $processor, AuditLogger $audit): void
    {
        $this->authorize($this->productId ? P::EditProducts->value : P::CreateProducts->value);
        $this->normaliseMoneyInputs();

        $this->withValidator(function (Validator $v) {
            $v->after(function (Validator $v) {
                if ($v->errors()->hasAny(['price', 'compareAtPrice'])) {
                    return;
                }
                // Featured on home page: no more than the home page shows (FeaturedProducts::limit()).
                $wasFeatured = $this->productId && Product::withTrashed()->whereKey($this->productId)->value('is_featured');
                if ($this->isFeatured && ! $wasFeatured && ! FeaturedProducts::hasRoom($this->productId)) {
                    $v->errors()->add('isFeatured', FeaturedProducts::fullMessage());
                }
                $price = $this->type !== 'variable' && $this->price !== '' ? Money::toPoisha($this->price) : null;
                if ($price !== null && $this->compareAtPrice !== '' && Money::toPoisha($this->compareAtPrice) <= $price) {
                    $v->errors()->add('compareAtPrice', 'The regular price must be higher than the selling price (or leave it empty).');
                }
            });
        })->validate();

        $existing = $this->productId ? Product::query()->findOrFail($this->productId) : null;
        $old = $existing?->only(['name', 'price', 'status', 'stock']) ?? [];

        try {
            $product = $saver->handle($existing, $this->payload());
        } catch (InvalidArgumentException $e) {
            $this->addError('general', $e->getMessage());

            return;
        } catch (InsufficientStock $e) {
            $name = $e->variant ? ' of “'.$e->variant->title.'”' : '';
            $this->addError('general', "The stock{$name} changed while this page was open: {$e->available} left now. Nothing was saved. Reload the page and enter the stock again.");

            return;
        }
        $this->rememberStock(); // a second click on Save must not apply the same change twice

        $this->syncImages($product, $processor);
        FrequentlyBoughtTogether::forget($product->id);
        // Pre-order opened or the product is back: tell the people waiting (only those not told yet).
        if (ProductAlert::query()->where('product_id', $product->id)->whereNull('notified_at')->exists()) {
            NotifyProductAlerts::dispatch($product->id);
        }

        $audit->log($existing ? 'product.updated' : 'product.created', $product, $old, $product->only(['name', 'price', 'status', 'stock']));
        session()->flash('status', 'Product saved.');
        $this->redirectRoute('admin.products.edit', ['product' => $product->slug], navigate: true);
    }

    /** Accept "1,250", "$ 1250", common currency symbols and Bangla digits ("১২৫০") in price fields. */
    private function normaliseMoneyInputs(): void
    {
        $clean = fn ($v) => (string) preg_replace('/[,\s]/', '', Money::stripCurrency(Money::normaliseDigits(trim((string) $v))));
        foreach (['price', 'compareAtPrice', 'costPrice', 'deliveryCharge'] as $field) {
            $this->{$field} = $clean($this->{$field});
        }
        foreach ($this->variants as $i => $variant) {
            $this->variants[$i]['price'] = $clean($variant['price'] ?? '');
            $this->variants[$i]['compareAtPrice'] = $clean($variant['compareAtPrice'] ?? '');
            $this->variants[$i]['costPrice'] = $clean($variant['costPrice'] ?? '');
        }
    }

    /** @return array<string, mixed> */
    private function payload(): array
    {
        $poisha = self::poisha(...);
        $keepCost = fn (int|string $key, string $typed): bool => array_key_exists($key, $this->shownCost) && $poisha($typed) === $this->shownCost[$key];

        // Stock: only staff with "Adjust stock" may set it from this form. For everyone
        // else the browser's stock values are ignored: the product keeps its stock, each
        // existing variation keeps its own, and new products/variations start at 0.
        $mayStock = $this->canAdjustStock();
        $change = fn (int|string $key, mixed $typed): int => $mayStock && isset($this->shownStock[$key])
            ? (int) $typed - $this->shownStock[$key]
            : 0;

        $payload = [
            'attributes' => [
                'type' => $this->type,
                'name' => trim($this->name),
                'brand' => trim($this->brand) ?: null,
                'slug' => $this->slug,
                'custom_path' => Str::lower(trim($this->customPath)) ?: null,
                'sku' => $this->sku,
                'short_description' => trim($this->shortDescription) ?: null,
                'description' => $this->description,
                'price' => $poisha($this->price) ?? 0,
                'compare_at_price' => $poisha($this->compareAtPrice),
                'cost_price' => $poisha($this->costPrice),
                'track_stock' => $this->trackStock,
                'low_stock_threshold' => (int) $this->lowStockThreshold,
                'allow_backorder' => $this->allowBackorder,
                'preorder_mode' => $this->preorderMode,
                'preorder_advance_percent' => (int) $this->preorderAdvancePercent,
                'preorder_note' => trim($this->preorderNote) ?: null,
                'bundle_stock_mode' => $this->bundleStockMode,
                'status' => $this->status,
                'is_featured' => $this->isFeatured,
                'weight_grams' => $this->weightGrams === '' ? null : (int) $this->weightGrams,
                'unit_label' => trim($this->unitLabel) ?: null,
                'vat_rate' => Vat::parse($this->vatRate),
                'warranty_months' => (int) $this->warrantyMonths ?: null,
                'has_serials' => $this->hasSerials,
                'video_url' => trim($this->videoUrl) ?: null,
                'delivery_charge_mode' => $this->deliveryChargeMode,
                'delivery_charge' => $this->deliveryChargeMode === Product::DELIVERY_FIXED ? $poisha($this->deliveryCharge) : null,
                'seo_title' => trim($this->seoTitle) ?: null,
                'seo_description' => trim($this->seoDescription) ?: null,
            ],
            'keep_cost' => $keepCost('own', $this->costPrice),
            'category_ids' => array_map('intval', $this->categoryIds),
            'tags' => self::tagList($this->tags),
            // Only what the form asked for: details of a category the product has left are dropped.
            'details' => array_intersect_key($this->details, $this->askedDetails()->keyBy('id')->all()),
            'options' => collect($this->options)
                ->filter(fn ($o) => trim((string) $o['name']) !== '')
                ->map(fn ($o) => ['name' => trim($o['name']), 'values' => self::valueList((string) $o['values']), 'colours' => (array) ($o['colours'] ?? [])])
                ->values()->all(),
            'variants' => array_map(fn ($v) => [
                'id' => $v['id'] ?? null,
                'title' => $v['title'],
                'values' => $v['values'] ?? [],
                'sku' => $v['sku'] ?? null,
                'price' => Money::toPoisha($v['price']),
                'compare_at_price' => $poisha((string) ($v['compareAtPrice'] ?? '')),
                'stock' => $mayStock ? (int) $v['stock'] : 0,
                'stock_change' => $change((int) ($v['id'] ?? 0), $v['stock'] ?? 0),
                'is_active' => (bool) ($v['isActive'] ?? true),
                'cost_price' => $poisha((string) ($v['costPrice'] ?? '')),
                'keep_cost' => $keepCost((int) ($v['id'] ?? 0), (string) ($v['costPrice'] ?? '')),
                'weight_grams' => ($v['weight'] ?? '') === '' ? null : (int) $v['weight'],
                'low_stock_threshold' => ($v['lowStock'] ?? '') === '' ? null : (int) $v['lowStock'],
                // A photo added just now has no id yet: linked in syncImages().
                'image_id' => ctype_digit((string) ($v['photo'] ?? '')) ? (int) $v['photo'] : null,
            ], $this->type === 'variable' ? $this->variants : []),
            'bundle_items' => array_map(fn ($b) => [
                'product_id' => (int) $b['productId'],
                'variant_id' => $b['variantId'] ? (int) $b['variantId'] : null,
                'quantity' => (int) $b['quantity'],
            ], $this->type === 'bundle' ? $this->bundleItems : []),
            'paired_product_ids' => array_values(array_unique(array_filter(array_map('intval', $this->pairedIds)))),
        ];

        // SaveProduct leaves the product's own stock alone when no "stock" is given.
        if ($mayStock) {
            $payload['stock'] = (int) $this->stock;
            $payload['stock_change'] = $change('own', $this->stock);
        }

        return $payload;
    }

    private function syncImages(Product $product, ImageProcessor $processor): void
    {
        // Only images that belong to this product can be removed or reordered.
        foreach (ProductImage::query()->where('product_id', $product->id)->whereIn('id', $this->removedImageIds)->get() as $image) {
            $processor->delete($image);
            $image->delete();
        }

        $position = 0;
        foreach ($this->images as $row) {
            ProductImage::query()->where('product_id', $product->id)->whereKey($row['id'])
                ->update(['position' => $position++, 'alt' => Str::limit(trim((string) $row['alt']), 200, '') ?: null]);
        }

        foreach ($this->uploads as $i => $upload) {
            $stored = $processor->store($upload, 'products');
            $image = $product->images()->create([...Arr::only($stored, ['path', 'sizes', 'width', 'height']), 'alt' => $product->name, 'position' => $position++]);
            $titles = collect($this->variants)->where('photo', 'n'.$i)->map(fn ($v) => trim((string) $v['title']))->all();
            if ($this->type === 'variable' && $titles) {
                ProductVariant::query()->where('product_id', $product->id)->whereIn('title', $titles)->update(['image_id' => $image->id]);
            }
        }

        $this->uploads = [];
        $this->removedImageIds = [];
    }

    public function render(): View
    {
        $components = Product::query()->where('type', '!=', 'bundle')->whereKeyNot($this->productId ?? 0)
            ->with('variants:id,product_id,title')->orderBy('name')->get(['id', 'name', 'type']);
        $categories = Category::query()->ordered()->get(['id', 'name', 'parent_id']);
        $saved = $this->productId ? Product::withTrashed()->find($this->productId) : null;

        return view('livewire.admin.products.form', [
            'categories' => $categories,
            'pick' => $this->categoryPick($categories),
            'detailFields' => $this->askedDetails(),
            'components' => $components,
            'pairable' => Product::query()->where('type', 'simple')->whereKeyNot($this->productId ?? 0)->orderBy('name')->get(['id', 'name']),
            'types' => ProductType::cases(),
            'statuses' => ProductStatus::cases(),
            'alerts' => $this->productId ? ProductAlert::query()->where('product_id', $this->productId)->whereNull('notified_at')->latest('id')->limit(50)->get() : collect(),
            'alertsWaiting' => $this->productId ? ProductAlert::query()->where('product_id', $this->productId)->whereNull('notified_at')->count() : 0,
            'canTakeAdvance' => app(PaymentManager::class)->hasAdvanceMethod(),
            'canSeePhone' => auth()->user()->can(P::ViewCustomerPhone->value),
            'canAdjustStock' => $this->canAdjustStock(),
            'completion' => $this->completion(),
            'zones' => DeliveryZone::query()->orderBy('position')->orderBy('id')->get(['id', 'name', 'charge']),
            'savedStatus' => $saved?->status->value,
            'savedUrl' => $saved?->url(),
            'savedSlug' => $saved?->slug,
        ])->title($this->productId ? 'Edit product' : 'Add product');
    }
}
