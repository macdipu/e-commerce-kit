<?php

namespace App\Livewire\Admin\Landing;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Catalog\Services\ImageProcessor;
use App\Domain\Catalog\Services\ProductAlerts;
use App\Domain\Landing\LandingDraft;
use App\Domain\Landing\Models\LandingPage;
use App\Domain\Landing\Models\LandingPageProduct;
use App\Domain\Landing\Models\LandingPageSection;
use App\Domain\Landing\SectionData;
use App\Domain\Landing\SectionTypes;
use App\Domain\Media\UploadRules;
use App\Domain\Support\Money;
use App\Domain\Support\Slugger;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Drag-and-drop landing page builder: blocks are dragged in from the palette (or tapped
 * on phones), dragged to reorder, edited (content + design) and shown in a live preview of
 * the real page, which follows every change before it is saved (LandingDraft). Also page
 * settings and the products sold (with landing-only prices). Field forms are generated from
 * App\Domain\Landing\SectionTypes; nothing the browser sends is trusted (SectionData).
 */
#[Layout('layouts::admin')]
class Edit extends Component
{
    use WithFileUploads;

    #[Locked]
    public int $pageId;

    public string $title = '';

    public string $slug = '';

    public string $status = 'draft';

    public string $seoTitle = '';

    public string $seoDescription = '';

    public bool $freeDelivery = false;

    public string $couponCode = '';

    public string $buttonText = '';

    /** shop = the shop's pixels; off = no pixels here and no Purchase event for its orders. */
    public string $tracking = 'shop';

    /** off | waitlist (coming soon: join a list) | preorder (order now, pay an advance) */
    public string $preorderMode = 'off';

    public int|string $preorderAdvancePercent = 50;

    public string $startsAt = '';

    public string $endsAt = '';

    /** Page look: background colour of the whole page and the colour of order buttons (#rrggbb or empty). */
    public string $pageBg = '';

    public string $buttonColor = '';

    /** Top bar with the logo and phone: its colour (#rrggbb, empty = the shop colour) and whether it shows. */
    public string $headerBg = '';

    public bool $showHeader = true;

    /** Which card the middle column shows: block | products | page */
    public string $tab = 'block';

    /** Which side of the chosen block: content | design */
    public string $panel = 'content';

    /** Changes when the preview has something new to show (the browser reloads the preview then). */
    #[Locked]
    public string $previewHash = '';

    /** @var array<int, array<string, mixed>> */
    public array $products = [];

    /** @var array<int, array{id: int|null, type: string, data: array<string, mixed>, is_visible: bool}> */
    public array $sections = [];

    public ?int $openSection = null;

    /** Pending image upload and where to put it, e.g. "sections.0.data.image". */
    public $upload;

    public string $uploadTarget = '';

    public function mount(LandingPage $landingPage): void
    {
        // A page drawn from the owner's own design has no blocks to edit: open on its products.
        if ($landingPage->usesOwnDesign()) {
            $this->tab = 'products';
        }
        $this->authorize(P::ManageLandingPages->value);
        $page = $landingPage->load(['sections', 'products']);

        $this->pageId = $page->id;
        $this->title = $page->title;
        $this->slug = $page->slug;
        $this->status = $page->status;
        $this->seoTitle = (string) $page->seo_title;
        $this->seoDescription = (string) $page->seo_description;
        $this->freeDelivery = (bool) $page->setting('free_delivery', false);
        $this->couponCode = (string) $page->setting('coupon_code', '');
        $this->buttonText = (string) $page->setting('button_text', '');
        $this->tracking = $page->trackingEnabled() ? 'shop' : 'off';
        $this->preorderMode = (string) $page->setting('preorder_mode', 'off');
        $this->preorderAdvancePercent = (int) $page->setting('preorder_advance_percent', 50);
        $this->startsAt = $page->starts_at?->format('Y-m-d\TH:i') ?? '';
        $this->endsAt = $page->ends_at?->format('Y-m-d\TH:i') ?? '';
        $this->pageBg = (string) $page->setting('page_bg', '');
        $this->buttonColor = (string) $page->setting('button_color', '');
        $this->headerBg = (string) $page->setting('header_bg', '');
        $this->showHeader = (bool) $page->setting('show_header', true);

        $this->products = $page->products->map(fn (LandingPageProduct $p) => [
            'product_id' => $p->product_id,
            'variant_id' => $p->product_variant_id,
            'label' => (string) $p->label,
            'offer_price' => Money::toInput($p->offer_price),
            'default_quantity' => $p->default_quantity,
            'is_preselected' => $p->is_preselected,
        ])->all();

        $this->sections = $page->sections->map(fn (LandingPageSection $s) => [
            'id' => $s->id,
            'type' => $s->type,
            'data' => self::withDefaults($s->type, (array) $s->data),
            'is_visible' => $s->is_visible,
        ])->all();
        $this->openSection = $this->sections === [] ? null : 0;
    }

    // ---- Sections ----------------------------------------------------------

    public function addSection(string $type): void
    {
        $this->insertSection($type, count($this->sections));
    }

    /** Put a new block at a place in the page (dragged from the palette, or tapped: after the chosen block). */
    public function insertSection(string $type, ?int $at = null): void
    {
        if (! SectionTypes::exists($type) || count($this->sections) >= 30) {
            return;
        }
        $at = $at === null ? ($this->openSection !== null ? $this->openSection + 1 : count($this->sections)) : max(0, min($at, count($this->sections)));
        array_splice($this->sections, $at, 0, [['id' => null, 'type' => $type, 'data' => SectionTypes::defaults($type), 'is_visible' => true]]);
        $this->openSection = $at;
        $this->tab = 'block';
        $this->panel = 'content';
    }

    /** Up / down buttons (also used by keyboard users). */
    public function moveSection(int $index, int $direction): void
    {
        $this->sortSection($index, $index + ($direction < 0 ? -1 : 1));
    }

    /** Drag to reorder: take the block at $from and put it at $to. */
    public function sortSection(int $from, int $to): void
    {
        if (! isset($this->sections[$from]) || $to < 0 || $to >= count($this->sections) || $from === $to) {
            return;
        }
        $moved = array_splice($this->sections, $from, 1);
        array_splice($this->sections, $to, 0, $moved);
        $this->openSection = $to;
    }

    public function duplicateSection(int $index): void
    {
        if (! isset($this->sections[$index]) || count($this->sections) >= 30) {
            return;
        }
        $copy = $this->sections[$index];
        $copy['id'] = null;
        array_splice($this->sections, $index + 1, 0, [$copy]);
        $this->openSection = $index + 1;
    }

    public function removeSection(int $index): void
    {
        unset($this->sections[$index]);
        $this->sections = array_values($this->sections);
        $this->openSection = null;
    }

    public function addListItem(int $index, string $field): void
    {
        $def = SectionTypes::all()[$this->sections[$index]['type'] ?? '']['fields'][$field] ?? null;
        if ($def && $def['type'] === 'list' && count($this->sections[$index]['data'][$field] ?? []) < ($def['max_items'] ?? 20)) {
            $this->sections[$index]['data'][$field][] = SectionTypes::emptyRow($def['fields']);
        }
    }

    public function removeListItem(int $index, string $field, int $item): void
    {
        unset($this->sections[$index]['data'][$field][$item]);
        $this->sections[$index]['data'][$field] = array_values($this->sections[$index]['data'][$field] ?? []);
    }

    /** Start an image upload for a section field (target is checked against the registry). */
    public function setUploadTarget(string $target): void
    {
        $this->uploadTarget = $this->isImageTarget($target) ? $target : '';
    }

    public function updatedUpload(ImageProcessor $images): void
    {
        $this->authorize(P::ManageLandingPages->value);
        $this->validate(['upload' => UploadRules::photo(required: true)], UploadRules::messages('upload'));

        if (! $this->isImageTarget($this->uploadTarget)) {
            $this->reset('upload');

            return;
        }
        $stored = $images->store($this->upload, 'landing', ['large' => 1600, 'card' => 800]);
        data_set($this->sections, substr($this->uploadTarget, strlen('sections.')), $stored['path']);
        $this->reset('upload', 'uploadTarget');
    }

    /** Only "sections.{i}.data.{imageField}", "sections.{i}.data.{listField}.{j}.{imageField}" or "sections.{i}.data.design.bg_image". */
    private function isImageTarget(string $target): bool
    {
        if (preg_match('/^sections\.(\d+)\.data\.design\.bg_image$/', $target, $m)) {
            return isset($this->sections[(int) $m[1]]);
        }
        if (! preg_match('/^sections\.(\d+)\.data\.([a-z_]+)(?:\.(\d+)\.([a-z_]+))?$/', $target, $m)) {
            return false;
        }
        $fields = SectionTypes::all()[$this->sections[(int) $m[1]]['type'] ?? '']['fields'] ?? [];
        $field = $fields[$m[2]] ?? null;
        if (isset($m[4])) {
            $field = ($field['type'] ?? null) === 'list' ? ($field['fields'][$m[4]] ?? null) : null;
        }

        return ($field['type'] ?? null) === 'image';
    }

    // ---- Products ----------------------------------------------------------

    public function addProduct(): void
    {
        if (count($this->products) < 20) {
            $this->products[] = ['product_id' => null, 'variant_id' => null, 'label' => '', 'offer_price' => '', 'default_quantity' => 1, 'is_preselected' => count($this->products) === 0];
        }
    }

    public function removeProduct(int $index): void
    {
        unset($this->products[$index]);
        $this->products = array_values($this->products);
    }

    // ---- Save --------------------------------------------------------------

    public function save(AuditLogger $audit): void
    {
        $this->authorize(P::ManageLandingPages->value);

        // Rows nobody filled in (an empty benefit, a photo slot never used) are not errors: drop them.
        foreach ($this->sections as $i => $section) {
            if (SectionTypes::exists($section['type'])) {
                $this->sections[$i]['data'] = SectionData::pruneEmptyRows($section['type'], $section['data']);
            }
        }

        $rules = [
            'title' => ['required', 'string', 'max:200'],
            'slug' => ['required', 'string', 'max:200', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('landing_pages', 'slug')->ignore($this->pageId)],
            'status' => ['required', Rule::in(['draft', 'active', 'archived'])],
            'seoTitle' => ['nullable', 'string', 'max:160'],
            'seoDescription' => ['nullable', 'string', 'max:320'],
            'couponCode' => ['nullable', 'string', 'max:40', Rule::exists('coupons', 'code')],
            'buttonText' => ['nullable', 'string', 'max:60'],
            'tracking' => ['required', Rule::in(['shop', 'off'])],
            'preorderMode' => ['required', Rule::in([Product::PREORDER_OFF, Product::PREORDER_WAITLIST, Product::PREORDER_OPEN])],
            'preorderAdvancePercent' => ['required', 'integer', Rule::in(Product::ADVANCE_CHOICES)],
            'startsAt' => ['nullable', 'date'],
            'endsAt' => ['nullable', 'date', 'after:startsAt'],
            'pageBg' => ['nullable', 'regex:'.SectionTypes::COLOR_PATTERN],
            'buttonColor' => ['nullable', 'regex:'.SectionTypes::COLOR_PATTERN],
            'headerBg' => ['nullable', 'regex:'.SectionTypes::COLOR_PATTERN],
            'showHeader' => ['boolean'],
            'products' => ['array', 'max:20'],
            'products.*.product_id' => ['required', 'integer', Rule::exists('products', 'id')->whereNull('deleted_at')],
            'products.*.variant_id' => ['nullable', 'integer', Rule::exists('product_variants', 'id')],
            'products.*.label' => ['nullable', 'string', 'max:120'],
            'products.*.offer_price' => ['nullable', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
            'products.*.default_quantity' => ['required', 'integer', 'min:0', 'max:50'],
            'products.*.is_preselected' => ['boolean'],
            'sections' => ['array', 'max:30'],
            'sections.*.type' => ['required', Rule::in(array_keys(SectionTypes::all()))],
            'sections.*.is_visible' => ['boolean'],
        ];
        foreach ($this->sections as $i => $section) {
            if (SectionTypes::exists($section['type'])) {
                $rules = array_merge($rules, SectionTypes::rules($section['type'], "sections.$i.data"));
            }
        }
        $this->couponCode = strtoupper(trim($this->couponCode));
        try {
            $this->validate($rules, [
                'products.*.product_id.required' => 'Choose a product.',
                'slug.regex' => 'Use only lowercase English letters, numbers and dashes.',
                'pageBg.regex' => 'Choose a colour.',
                'buttonColor.regex' => 'Choose a colour.',
                'headerBg.regex' => 'Choose a colour.',
                'sections.*.data.design.bg_image.required_if' => 'Add the background photo, or choose another background.',
            ]);
        } catch (ValidationException $e) {
            // Show where the problem is: a broken block first (on its Content or Design side),
            // then the products, then the page settings.
            $keys = array_keys($e->errors());
            $block = collect($keys)->first(fn ($k) => preg_match('/^sections\.\d+\./', $k));
            if ($block !== null && preg_match('/^sections\.(\d+)\.data\.(design\.)?/', $block, $m)) {
                $this->openSection = (int) $m[1];
                $this->tab = 'block';
                $this->panel = ($m[2] ?? '') !== '' ? 'design' : 'content';
            } elseif (collect($keys)->contains(fn ($k) => str_starts_with($k, 'products.'))) {
                $this->tab = 'products';
            } elseif (array_intersect($keys, ['title', 'slug', 'seoTitle', 'seoDescription', 'couponCode', 'buttonText', 'startsAt', 'endsAt', 'pageBg', 'buttonColor', 'headerBg']) !== []) {
                $this->tab = 'page';
            }
            throw $e;
        }

        // A variable product needs a variation; the variation must belong to the product.
        foreach ($this->products as $i => $row) {
            $product = Product::query()->find($row['product_id']);
            if ($product?->isVariable() && (! $row['variant_id'] || ! $product->variants()->whereKey($row['variant_id'])->exists())) {
                $this->addError("products.$i.variant_id", 'Choose a variation of '.$product->name.'.');
                $this->tab = 'products';

                return;
            }
        }

        DB::transaction(function () {
            $page = LandingPage::query()->findOrFail($this->pageId);
            $page->fill([
                'title' => trim($this->title),
                'slug' => Slugger::unique(LandingPage::class, $this->slug, $page->id),
                'status' => $this->status,
                'seo_title' => trim($this->seoTitle) ?: null,
                'seo_description' => trim($this->seoDescription) ?: null,
                'starts_at' => $this->startsAt ?: null,
                'ends_at' => $this->endsAt ?: null,
                'settings' => array_filter([
                    'free_delivery' => $this->freeDelivery,
                    'coupon_code' => $this->couponCode ?: null,
                    'button_text' => trim($this->buttonText) ?: null,
                    'tracking' => $this->tracking === 'off' ? 'off' : null,
                    'preorder_mode' => $this->preorderMode !== 'off' ? $this->preorderMode : null,
                    'preorder_advance_percent' => $this->preorderMode === 'preorder' ? (int) $this->preorderAdvancePercent : null,
                    'page_bg' => $this->pageBg !== '' ? strtolower($this->pageBg) : null,
                    'button_color' => $this->buttonColor !== '' ? strtolower($this->buttonColor) : null,
                    'header_bg' => $this->headerBg !== '' ? strtolower($this->headerBg) : null,
                    'show_header' => $this->showHeader ? null : false,
                ], fn ($v) => $v !== null),
            ])->save();

            // A product that stays on the page keeps its row: shoppers who have the page open hold
            // these row numbers in their order form, so a save must not change them.
            $rows = $page->products()->get();
            $keptRows = [];
            foreach (array_values($this->products) as $i => $row) {
                $productId = (int) $row['product_id'];
                $variantId = $row['variant_id'] ? (int) $row['variant_id'] : null;
                $model = $rows->first(fn (LandingPageProduct $p) => ! in_array($p->id, $keptRows, true) && $p->product_id === $productId && $p->product_variant_id === $variantId)
                    ?? new LandingPageProduct(['landing_page_id' => $page->id]);
                $model->fill([
                    'landing_page_id' => $page->id,
                    'product_id' => $productId,
                    'product_variant_id' => $variantId,
                    'label' => trim((string) $row['label']) ?: null,
                    'offer_price' => $row['offer_price'] !== '' && $row['offer_price'] !== null ? Money::toPoisha((string) $row['offer_price']) : null,
                    'default_quantity' => (int) $row['default_quantity'],
                    'is_preselected' => (bool) $row['is_preselected'],
                    'position' => $i,
                ])->save();
                $keptRows[] = $model->id;
            }
            $page->products()->whereNotIn('id', $keptRows)->delete();

            $keep = [];
            foreach (array_values($this->sections) as $i => $section) {
                $data = SectionData::clean($section['type'], (array) $section['data']);
                $model = $section['id'] ? LandingPageSection::query()->where('landing_page_id', $page->id)->find($section['id']) : null;
                $model ??= new LandingPageSection(['landing_page_id' => $page->id]);
                $model->fill(['landing_page_id' => $page->id, 'type' => $section['type'], 'data' => $data, 'position' => $i, 'is_visible' => (bool) $section['is_visible']])->save();
                $this->sections[$i]['id'] = $model->id;
                $keep[] = $model->id;
            }
            LandingPageSection::query()->where('landing_page_id', $page->id)->whereNotIn('id', $keep)->delete();
        });

        $page = LandingPage::query()->find($this->pageId);
        // Pre-order opened on this page: tell its waitlist (once).
        if ($page && $this->preorderMode === Product::PREORDER_OPEN) {
            app(ProductAlerts::class)->notifyLanding($page);
        }
        $audit->log('landing.updated', $page, [], ['title' => $this->title, 'status' => $this->status, 'preorder' => $this->preorderMode, 'tracking' => $this->tracking]);
        $this->dispatch('hs-toast', message: $page?->isLive() ? 'Saved. The page is live.' : 'Landing page saved.');
    }

    /** "Save and publish": same checks as save, with the status set to active. */
    public function publish(AuditLogger $audit): void
    {
        $this->authorize(P::ManageLandingPages->value);
        $before = $this->status;
        $this->status = 'active';
        try {
            $this->save($audit);
        } catch (ValidationException $e) {
            $this->status = $before;
            throw $e;
        }
        if ($this->getErrorBag()->isNotEmpty()) {
            $this->status = $before;
        }
    }

    public function selectSection(int $index): void
    {
        $this->openSection = isset($this->sections[$index]) ? $index : null;
        $this->tab = 'block';
        $this->panel = 'content';
        if ($this->openSection !== null) {
            $this->dispatch('lp-show', index: $this->openSection);
        }
    }

    /** Saved data over the block's defaults (older pages have no design yet). */
    private static function withDefaults(string $type, array $data): array
    {
        $defaults = SectionTypes::defaults($type);
        $merged = array_replace($defaults, $data);
        $merged['design'] = array_replace($defaults['design'], is_array($data['design'] ?? null) ? $data['design'] : []);

        return $merged;
    }

    /** What the live preview shows: the edits so far, saved or not. @return array<string, mixed> */
    private function draftState(): array
    {
        return [
            'title' => $this->title,
            'slug' => $this->slug,
            'settings' => ['button_text' => $this->buttonText, 'button_color' => $this->buttonColor, 'page_bg' => $this->pageBg, 'header_bg' => $this->headerBg, 'show_header' => $this->showHeader, 'free_delivery' => $this->freeDelivery, 'preorder_mode' => $this->preorderMode],
            'sections' => $this->sections,
            'products' => $this->products,
        ];
    }

    public function render(): View
    {
        // Keep the live preview in step: store the edits for this person and tell the browser.
        $state = $this->draftState();
        $hash = md5((string) json_encode($state));
        if ($hash !== $this->previewHash && auth()->id() !== null) {
            LandingDraft::remember((int) auth()->id(), $this->pageId, $state);
            $this->previewHash = $hash;
        }

        $productIds = array_filter(array_column($this->products, 'product_id'));

        return view('livewire.admin.landing.edit', [
            'types' => SectionTypes::all(),
            'groups' => SectionTypes::grouped(),
            'design' => SectionTypes::design(),
            'catalog' => Product::query()->whereIn('status', ['active', 'draft'])->orderBy('name')->get(['id', 'name', 'type', 'price']),
            'variants' => ProductVariant::query()->whereIn('product_id', $productIds)->get(['id', 'product_id', 'title', 'price'])->groupBy('product_id'),
            'page' => LandingPage::query()->find($this->pageId),
        ])->title('Edit: '.$this->title);
    }
}
