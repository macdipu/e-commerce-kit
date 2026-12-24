<?php

namespace App\Livewire\Admin\Settings;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Catalog\Services\ImageProcessor;
use App\Domain\Finance\Vat;
use App\Domain\Media\UploadRules;
use App\Domain\Settings\SettingsRepository;
use App\Domain\Settings\SiteSettings;
use App\Domain\ShopTypes\Modules;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

#[Layout('layouts::admin')]
#[Title('Business settings')]
class Business extends Component
{
    use WithFileUploads;

    /** Currencies offered in the admin panel (code => label). */
    public const CURRENCIES = [
        'USD' => 'US Dollar ($)',
        'EUR' => 'Euro (€)',
        'GBP' => 'British Pound (£)',
        'BDT' => 'Bangladeshi Taka (৳)',
        'INR' => 'Indian Rupee (₹)',
        'PKR' => 'Pakistani Rupee (₨)',
        'NGN' => 'Nigerian Naira (₦)',
        'KES' => 'Kenyan Shilling (KSh)',
        'ZAR' => 'South African Rand (R)',
        'AED' => 'UAE Dirham (AED)',
        'SAR' => 'Saudi Riyal (SAR)',
        'CAD' => 'Canadian Dollar (C$)',
        'AUD' => 'Australian Dollar (A$)',
    ];

    /** Default symbol for each supported currency code. */
    public const CURRENCY_SYMBOLS = [
        'USD' => '$',
        'EUR' => '€',
        'GBP' => '£',
        'BDT' => '৳',
        'INR' => '₹',
        'PKR' => '₨',
        'NGN' => '₦',
        'KES' => 'KSh',
        'ZAR' => 'R',
        'AED' => 'AED',
        'SAR' => 'SAR',
        'CAD' => 'C$',
        'AUD' => 'A$',
    ];

    /** Text settings in the "business" group that this page edits. */
    private const FIELDS = [
        'name', 'site_name', 'tagline', 'phone', 'whatsapp', 'email', 'address',
        'currency', 'currency_symbol', 'primary_color', 'accent_color',
        'facebook_url', 'instagram_url', 'youtube_url', 'tiktok_url',
        'invoice_name', 'bin', 'invoice_footer',
    ];

    /** @var array<string, string|null> values arrive from the browser and may be null */
    public array $form = [];

    /** @var TemporaryUploadedFile|null */
    public $logo;

    /** @var TemporaryUploadedFile|null */
    public $favicon;

    /** Shop language (buttons and labels in the shop); stored as site.locale. */
    public string $locale = 'en';

    /** VAT rates in percent, only while VAT is switched on. */
    public string $vatRate = '';

    public string $vatCharges = '';

    #[Locked]
    public ?string $logoPath = null;

    #[Locked]
    public ?string $faviconPath = null;

    public function mount(SettingsRepository $settings): void
    {
        $this->authorize(P::ManageSettings->value);

        foreach (self::FIELDS as $field) {
            $this->form[$field] = (string) $settings->get('business.'.$field, '');
        }
        if (! isset(self::CURRENCIES[$this->form['currency'] ?? ''])) {
            $this->form['currency'] = 'USD';
            $this->form['currency_symbol'] = self::CURRENCY_SYMBOLS['USD'];
        }
        $this->vatRate = Vat::text((int) $settings->get('vat.rate', 0));
        $this->vatCharges = Vat::text((int) $settings->get('vat.charges_rate', 0));
        $this->locale = (string) config('app.locale');
        $this->logoPath = $settings->get('business.logo_path');
        $this->faviconPath = $settings->get('business.favicon_path');
    }

    /** Keep the symbol in step with the chosen currency in the admin form. */
    public function updatedFormCurrency(string $value): void
    {
        if (isset(self::CURRENCY_SYMBOLS[$value])) {
            $this->form['currency_symbol'] = self::CURRENCY_SYMBOLS[$value];
        }
    }

    protected function rules(): array
    {
        $url = ['nullable', 'url:https,http', 'max:255'];

        return [
            'form.name' => ['required', 'string', 'max:100'],
            'form.site_name' => ['required', 'string', 'max:100'],
            'form.tagline' => ['nullable', 'string', 'max:160'],
            'form.phone' => ['required', 'string', 'max:20', fn ($attr, $value, $fail) => \App\Domain\Support\Phone::isValid((string) $value) ? null : $fail('Enter a valid phone number.')],
            'form.whatsapp' => ['nullable', 'string', 'max:20', fn ($attr, $value, $fail) => filled($value) && ! \App\Domain\Support\Phone::isValid((string) $value) ? $fail('Enter a valid mobile number.') : null],
            'form.email' => ['nullable', 'email:rfc', 'max:190'],
            'form.address' => ['nullable', 'string', 'max:300'],
            'form.currency' => ['required', Rule::in(array_keys(self::CURRENCIES))],
            'form.currency_symbol' => ['required', 'string', 'max:4'],
            'form.primary_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'form.accent_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'form.facebook_url' => $url,
            'form.instagram_url' => $url,
            'form.youtube_url' => $url,
            'form.tiktok_url' => $url,
            // Printed on invoices (Orders → Invoice). Empty invoice name = the business name.
            'form.invoice_name' => ['nullable', 'string', 'max:100'],
            'form.bin' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9\/ -]+$/'],
            'form.invoice_footer' => ['nullable', 'string', 'max:300'],
            'vatRate' => Vat::RULE,
            'vatCharges' => Vat::RULE,
            'locale' => ['required', Rule::in(array_keys(SiteSettings::LOCALES))],
            // Raster images only: SVG can contain scripts.
            'logo' => UploadRules::photo(),
            'favicon' => UploadRules::photo(minPixels: 32),
        ];
    }

    protected function validationAttributes(): array
    {
        return collect(self::FIELDS)->mapWithKeys(fn ($f) => ['form.'.$f => str($f)->replace('_', ' ')->toString()])->all();
    }

    protected function messages(): array
    {
        return [
            'form.primary_color.regex' => 'Use a colour like #0d5652.',
            'form.accent_color.regex' => 'Use a colour like #f2852a.',
            'vatRate.*' => 'Enter a percentage like 15 or 7.5.',
            'vatCharges.*' => 'Enter a percentage like 15 or 7.5.',
            'form.bin.regex' => 'Use letters, numbers, dashes or slashes only.',
        ];
    }

    public function save(SettingsRepository $settings, AuditLogger $audit): void
    {
        $this->authorize(P::ManageSettings->value);
        $this->validate();

        $old = [];
        foreach (self::FIELDS as $field) {
            $old[$field] = $settings->get('business.'.$field);
        }

        // Only the fields this page owns are saved, whatever else the browser sends.
        $this->form = Arr::only($this->form, self::FIELDS);
        $settings->setMany('business', array_map(fn ($v) => is_string($v) ? trim($v) : $v, $this->form));
        $settings->set('site.locale', $this->locale);
        if (Modules::on('vat')) {
            $rates = ['rate' => Vat::parse($this->vatRate) ?? 0, 'charges_rate' => Vat::parse($this->vatCharges) ?? 0];
            $before = ['rate' => (int) $settings->get('vat.rate', 0), 'charges_rate' => (int) $settings->get('vat.charges_rate', 0)];
            if ($rates !== $before) {
                $settings->setMany('vat', $rates);
                $audit->log('settings.vat_updated', null, $before, $rates);
            }
        }

        if ($this->logo) {
            $this->logoPath = $this->storeImage($this->logo, 'logo', $this->logoPath);
            $settings->set('business.logo_path', $this->logoPath);
            $this->logo = null;
        }
        if ($this->favicon) {
            $this->faviconPath = $this->storeImage($this->favicon, 'favicon', $this->faviconPath);
            $settings->set('business.favicon_path', $this->faviconPath);
            $this->favicon = null;
        }

        $audit->log('settings.business_updated', null, $old + ['locale' => config('app.locale')], $this->form + ['locale' => $this->locale]);
        session()->flash('status', 'Business settings saved.');
        $this->redirectRoute('admin.settings.business', navigate: true);
    }

    public function removeLogo(SettingsRepository $settings): void
    {
        $this->authorize(P::ManageSettings->value);
        // The path comes from the saved setting, never from the browser.
        $saved = (string) $settings->get('business.logo_path');
        if (str_starts_with($saved, 'branding/')) {
            Storage::disk('public')->delete($saved);
        }
        $settings->forget('business.logo_path');
        $this->logoPath = null;
    }

    private function storeImage(TemporaryUploadedFile $file, string $prefix, ?string $previous): string
    {
        // Re-encoded (random name, no hidden data): the logo as a WebP up to 800 px wide (keeps a
        // transparent background), the favicon as a PNG up to 512 px (browsers and phones want PNG).
        $images = app(ImageProcessor::class);
        $path = $prefix === 'favicon'
            ? $images->storePng($file, 'branding', 512)
            : $images->store($file, 'branding', ['logo' => 800], 85, disk: 'public')['path'];

        if ($previous && str_starts_with($previous, 'branding/')) {
            Storage::disk('public')->delete($previous);
        }

        return $path;
    }

    public function render(): View
    {
        return view('livewire.admin.settings.business', [
            'locales' => SiteSettings::LOCALES,
            'currencies' => self::CURRENCIES,
        ]);
    }
}
