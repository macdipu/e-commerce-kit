<?php

namespace App\Livewire\Admin\Settings;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Catalog\Services\ImageProcessor;
use App\Domain\Content\CustomCss;
use App\Domain\Content\HomeBlocks;
use App\Domain\Content\HomeLayout;
use App\Domain\Content\ProductPageOptions;
use App\Domain\Content\ShopLayoutOptions;
use App\Domain\Content\StorefrontPreview;
use App\Domain\Media\UploadRules;
use App\Domain\Settings\SettingsRepository;
use App\Livewire\Admin\Settings\Concerns\EditsHomeBlocks;
use App\Livewire\Admin\Settings\Concerns\EditsShopWindow;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('layouts::admin')]
#[Title('Storefront')]
class Storefront extends Component
{
    use EditsHomeBlocks;
    use EditsShopWindow;
    use WithFileUploads;

    public string $announcement = '';

    public string $heroTitle = '';

    public string $heroSubtitle = '';

    public string $heroCta = '';

    public bool $showWhatsappButton = true;

    public bool $trackRequiresOtp = false;

    public bool $showSearch = true;

    /** Show the announcement bar above the shop header (same setting as Marketing → Banners). */
    public bool $announcementOn = true;

    /** Social links shown in the shop footer (also editable in Business settings). */
    public string $facebookUrl = '';

    public string $instagramUrl = '';

    /** @var array<string, bool> home sections on/off, by their setting key (home_slider…), see HomeLayout::SECTIONS */
    public array $sections = [];

    /** @var list<string> home sections in the owner's order (HomeLayout keys) */
    public array $order = [];

    /** @var array<string, string> own headings for sections that have one (empty = default) */
    public array $titles = [];

    /** @var array<string, int> "how many products" for sections that have a choice */
    public array $counts = [];

    /** Product page buy buttons: both, buy or cart (ProductPageOptions::BUTTONS). */
    public string $buyButtons = 'both';

    /** @var array<string, bool> product page blocks on/off (ProductPageOptions::PARTS) */
    public array $productParts = [];

    /** Full footer, or only its bottom line (copyright always stays). */
    public bool $footerFull = true;

    /** @var array<string, bool> footer columns on/off (ShopLayoutOptions::FOOTER_COLUMNS) */
    public array $footerColumns = [];

    /** @var array<string, bool> floating buttons on/off (ShopLayoutOptions::BUTTONS) */
    public array $shopButtons = [];

    /** The owner's own CSS for the shop; saved on its own (saveCss), only with the settings permission. */
    public string $customCss = '';

    public bool $customCssOn = true;

    public int $cardsPerRow = 4;

    public string $imageShape = 'square';

    public string $quickAdd = 'always';

    public bool $showDiscountBadge = true;

    public bool $showStockLeft = false;

    /** @var mixed */
    public $heroImage = null;

    public function mount(SettingsRepository $s): void
    {
        $this->authorize(P::ManageContent->value);
        // Opening (or Discard) starts from the saved settings: an old preview ends.
        StorefrontPreview::clear();
        $this->announcement = (string) $s->get('storefront.announcement', '');
        $this->heroTitle = (string) $s->get('storefront.hero_title', '');
        $this->heroSubtitle = (string) $s->get('storefront.hero_subtitle', '');
        $this->heroCta = (string) $s->get('storefront.hero_cta', '');
        $this->showWhatsappButton = (bool) $s->get('storefront.show_whatsapp_button', true);
        $this->trackRequiresOtp = (bool) $s->get('storefront.track_requires_otp', false);
        $this->showSearch = (bool) $s->get('storefront.show_search', true);
        $this->announcementOn = (bool) $s->get('storefront.announcement_enabled', true);
        $this->facebookUrl = (string) $s->get('business.facebook_url', '');
        $this->instagramUrl = (string) $s->get('business.instagram_url', '');
        foreach (HomeLayout::SECTIONS as $def) {
            $this->sections[$def['toggle']] = (bool) $s->get('storefront.'.$def['toggle'], true);
        }
        $this->loadWindow();
        $this->blocks = HomeBlocks::all();
        $this->order = HomeLayout::order();
        $saved = HomeLayout::titles();
        foreach (HomeLayout::SECTIONS as $key => $def) {
            if (isset($def['title'])) {
                $this->titles[$key] = $saved[$key] ?? '';
            }
        }
        $this->counts = HomeLayout::counts();
        $this->buyButtons = ProductPageOptions::buttons();
        foreach (array_keys(ProductPageOptions::PARTS) as $part) {
            $this->productParts[$part] = ProductPageOptions::shows($part);
        }
        $this->customCss = (string) (is_string($css = $s->get('storefront.custom_css')) ? $css : '');
        $this->customCssOn = (bool) $s->get('storefront.custom_css_enabled', true);
        $this->footerFull = ShopLayoutOptions::fullFooter();
        foreach (array_keys(ShopLayoutOptions::FOOTER_COLUMNS) as $key) {
            $this->footerColumns[$key] = (bool) $s->get('storefront.footer_'.$key, true);
        }
        foreach (array_keys(ShopLayoutOptions::BUTTONS) as $key) {
            $this->shopButtons[$key] = ShopLayoutOptions::button($key);
        }
        $this->cardsPerRow = (int) $s->get('storefront.cards_per_row', 4);
        $this->imageShape = (string) $s->get('storefront.image_shape', 'square');
        $this->quickAdd = (string) $s->get('storefront.quick_add', 'always');
        $this->showDiscountBadge = (bool) $s->get('storefront.show_discount_badge', true);
        $this->showStockLeft = (bool) $s->get('storefront.show_stock_left', false);
    }

    public function save(SettingsRepository $s, ImageProcessor $images, AuditLogger $audit): void
    {
        $this->authorize(P::ManageContent->value);
        $this->validateForm();

        $before = HomeBlocks::all();
        foreach ($this->values() as $key => $value) {
            $s->set($key, $value);
        }
        $this->deleteUnusedPhotos($before);
        StorefrontPreview::clear();

        if ($this->heroImage) {
            $this->deleteHeroImage($s);
            $stored = $images->store($this->heroImage, 'storefront', ['large' => 1200], 82);
            $s->set('storefront.hero_image_path', $stored['path']);
            $this->heroImage = null;
        }

        $audit->log('settings.storefront_updated');
        $this->dispatch('hs-toast', message: 'Storefront saved.');
    }

    /**
     * Show the unsaved choices on the shop to this staff member only (in the preview window
     * and their own browser), without saving anything. Same checks as Save. The unsaved
     * custom CSS is included for staff who may edit it. Returns false when a field is wrong.
     */
    public function preview(): bool
    {
        $this->authorize(P::ManageContent->value);
        $this->validateForm();

        $values = $this->values();
        if (auth()->user()?->can(P::ManageSettings->value)) {
            $values['storefront.custom_css'] = CustomCss::clean($this->customCss) ?: null;
            $values['storefront.custom_css_enabled'] = $this->customCssOn;
        }
        StorefrontPreview::put($values);

        return true;
    }

    /** End the preview (the shop shows the saved settings again). */
    public function endPreview(): void
    {
        StorefrontPreview::clear();
    }

    private function validateForm(): void
    {
        $this->facebookUrl = self::withScheme($this->facebookUrl);
        $this->instagramUrl = self::withScheme($this->instagramUrl);
        $this->validate([
            'announcementOn' => ['boolean'],
            'facebookUrl' => ['nullable', 'url:https,http', 'max:255'],
            'instagramUrl' => ['nullable', 'url:https,http', 'max:255'],
            'announcement' => ['nullable', 'string', 'max:200'],
            'heroTitle' => ['nullable', 'string', 'max:120'],
            'heroSubtitle' => ['nullable', 'string', 'max:300'],
            'heroCta' => ['nullable', 'string', 'max:40'],
            ...$this->windowRules(),
            'showWhatsappButton' => ['boolean'],
            'trackRequiresOtp' => ['boolean'],
            'showSearch' => ['boolean'],
            'sections' => ['array'],
            'sections.*' => ['boolean'],
            'order' => ['array'],
            'titles' => ['array'],
            'titles.*' => ['nullable', 'string', 'max:'.HomeLayout::TITLE_MAX],
            'counts' => ['array'],
            'buyButtons' => ['required', 'in:'.implode(',', array_keys(ProductPageOptions::BUTTONS))],
            'productParts' => ['array'],
            'productParts.*' => ['boolean'],
            'footerFull' => ['boolean'],
            'footerColumns' => ['array'],
            'footerColumns.*' => ['boolean'],
            'shopButtons' => ['array'],
            'shopButtons.*' => ['boolean'],
            ...collect(HomeLayout::SECTIONS)->filter(fn ($d) => isset($d['counts']))
                ->mapWithKeys(fn ($d, $key) => ['counts.'.$key => ['required', 'integer', 'in:'.implode(',', $d['counts'])]])->all(),
            'cardsPerRow' => ['required', 'integer', 'in:3,4,5'],
            'imageShape' => ['required', 'in:square,portrait'],
            'quickAdd' => ['required', 'in:always,hide'],
            'showDiscountBadge' => ['boolean'],
            'showStockLeft' => ['boolean'],
            'heroImage' => UploadRules::photo(),
        ], [], ['windowUnder' => 'price']);
    }

    /**
     * Every setting this page saves (except the hero picture and the custom CSS), cleaned:
     * only known sections and parts, whatever else the browser sends.
     *
     * @return array<string, mixed>
     */
    private function values(): array
    {
        $this->order = HomeLayout::sanitizeOrder($this->order, array_keys($this->blocks));
        $values = [
            HomeBlocks::KEY => $this->blocks ?: null,
            ...$this->windowValues(),
            'storefront.announcement' => trim($this->announcement) ?: null,
            'storefront.hero_title' => trim($this->heroTitle),
            'storefront.hero_subtitle' => trim($this->heroSubtitle),
            'storefront.hero_cta' => trim($this->heroCta) ?: null,
            'storefront.show_whatsapp_button' => $this->showWhatsappButton,
            'storefront.track_requires_otp' => $this->trackRequiresOtp,
            'business.facebook_url' => $this->facebookUrl,
            'business.instagram_url' => $this->instagramUrl,
            'storefront.announcement_enabled' => $this->announcementOn,
            'storefront.show_search' => $this->showSearch,
            'storefront.cards_per_row' => $this->cardsPerRow,
            'storefront.image_shape' => $this->imageShape,
            'storefront.quick_add' => $this->quickAdd,
            'storefront.show_discount_badge' => $this->showDiscountBadge,
            'storefront.show_stock_left' => $this->showStockLeft,
            'storefront.home_order' => $this->order,
            'storefront.home_titles' => HomeLayout::sanitizeTitles($this->titles) ?: null,
            'storefront.home_counts' => HomeLayout::sanitizeCounts($this->counts),
            'storefront.buy_buttons' => $this->buyButtons,
            'storefront.footer_full' => $this->footerFull,
        ];
        foreach (HomeLayout::SECTIONS as $def) {
            $values['storefront.'.$def['toggle']] = (bool) ($this->sections[$def['toggle']] ?? true);
        }
        foreach (array_keys(ProductPageOptions::PARTS) as $part) {
            $values['storefront.product_'.$part] = (bool) ($this->productParts[$part] ?? true);
        }
        foreach (array_keys(ShopLayoutOptions::FOOTER_COLUMNS) as $key) {
            $values['storefront.footer_'.$key] = (bool) ($this->footerColumns[$key] ?? true);
        }
        foreach (array_keys(ShopLayoutOptions::BUTTONS) as $key) {
            $values['storefront.show_'.$key] = (bool) ($this->shopButtons[$key] ?? true);
        }

        return $values;
    }

    /**
     * Move a home section from one place in the list to another (drag and drop, or the up/down
     * buttons). Takes effect on the shop when saved.
     */
    public function moveSection(mixed $from, mixed $to): void
    {
        $this->authorize(P::ManageContent->value);
        $this->order = HomeLayout::sanitizeOrder($this->order, array_keys($this->blocks));
        $last = count($this->order) - 1;
        if (! is_numeric($from) || ! is_numeric($to)) {
            return;
        }
        $from = (int) $from;
        $to = max(0, min($last, (int) $to));
        if ($from < 0 || $from > $last || $from === $to) {
            return;
        }
        $key = array_splice($this->order, $from, 1)[0];
        array_splice($this->order, $to, 0, [$key]);
    }

    /**
     * Save the custom CSS. Separate from the rest and needs the settings permission: CSS can
     * change how the whole shop looks. Cleaned on the server (CustomCss::clean) and logged.
     */
    public function saveCss(SettingsRepository $s, AuditLogger $audit): void
    {
        $this->authorize(P::ManageSettings->value);
        $this->validate([
            'customCss' => ['nullable', 'string', 'max:'.CustomCss::MAX],
            'customCssOn' => ['boolean'],
        ]);
        $this->customCss = CustomCss::clean($this->customCss);
        $s->set('storefront.custom_css', $this->customCss !== '' ? $this->customCss : null);
        $s->set('storefront.custom_css_enabled', $this->customCssOn);
        $audit->log('settings.custom_css_updated', null, [], ['length' => mb_strlen($this->customCss), 'enabled' => $this->customCssOn]);
        $this->dispatch('hs-toast', message: 'Custom CSS saved.');
    }

    /** Back to the original section order (takes effect when saved). */
    public function resetOrder(): void
    {
        $this->authorize(P::ManageContent->value);
        $this->order = HomeLayout::sanitizeOrder(null, array_keys($this->blocks));
    }

    /** "facebook.com/myshop" becomes "https://facebook.com/myshop"; empty stays empty. */
    private static function withScheme(string $url): string
    {
        $url = trim($url);

        return $url === '' || preg_match('#^https?://#i', $url) ? $url : 'https://'.$url;
    }

    public function removeHeroImage(SettingsRepository $s): void
    {
        $this->authorize(P::ManageContent->value);
        $this->deleteHeroImage($s);
        $s->set('storefront.hero_image_path', null);
    }

    private function deleteHeroImage(SettingsRepository $s): void
    {
        if ($old = $s->get('storefront.hero_image_path')) {
            Storage::disk(config('ecom.media_disk'))->delete($old);
        }
    }

    public function render(SettingsRepository $s): View
    {
        $path = $s->get('storefront.hero_image_path');

        return view('livewire.admin.settings.storefront', [
            'heroUrl' => $path ? Storage::disk(config('ecom.media_disk'))->url($path) : null,
            'homeSections' => HomeLayout::SECTIONS,
            'buttonChoices' => ProductPageOptions::BUTTONS,
            'productPartLabels' => ProductPageOptions::PARTS,
            'footerColumnLabels' => ShopLayoutOptions::FOOTER_COLUMNS,
            'shopButtonLabels' => ShopLayoutOptions::BUTTONS,
            'canEditCss' => auth()->user()?->can(P::ManageSettings->value) ?? false,
            'orderList' => HomeLayout::sanitizeOrder($this->order, array_keys($this->blocks)),
            ...$this->blockWindow(),
            ...$this->windowLists(),
            'whatsappSet' => filled($s->get('business.whatsapp')),
        ]);
    }
}
