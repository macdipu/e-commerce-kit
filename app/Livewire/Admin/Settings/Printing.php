<?php

namespace App\Livewire\Admin\Settings;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Printing\PrintDesigns;
use App\Domain\Printing\PrintSettings;
use App\Domain\Settings\SettingsRepository;
use App\Domain\Shipping\CourierManager;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Settings → Printing: which invoice and sticker design the shop prints,
 * an optional different design per courier, and the text printed on them
 * (shipping note, header line, SKU prefix). Shop name, logo, address, BIN
 * and the invoice footer stay on Settings → Business.
 */
#[Layout('layouts::admin')]
#[Title('Printing settings')]
class Printing extends Component
{
    public string $invoiceDesign = PrintDesigns::DEFAULT_INVOICE;

    public string $stickerDesign = PrintDesigns::DEFAULT_STICKER;

    /** @var array<string, array<string, string|null>> courier key => [invoice, sticker] design ('' = shop default); comes from the browser */
    public array $byCourier = [];

    public string $shippingNote = '';

    public string $headerText = '';

    public string $skuPrefix = '';

    public function mount(): void
    {
        $this->authorize(P::ManageSettings->value);
        $this->load();
    }

    public function save(SettingsRepository $settings, AuditLogger $audit): void
    {
        $this->authorize(P::ManageSettings->value);

        $this->shippingNote = trim($this->shippingNote);
        $this->headerText = trim($this->headerText);
        $this->skuPrefix = trim($this->skuPrefix);
        $couriers = array_keys($this->couriers());
        $this->validate([
            'invoiceDesign' => ['required', Rule::in(array_keys(PrintDesigns::ofKind('invoice')))],
            'stickerDesign' => ['required', Rule::in(array_keys(PrintDesigns::ofKind('sticker')))],
            'byCourier' => ['array'],
            'byCourier.*.invoice' => ['nullable', Rule::in(array_keys(PrintDesigns::ofKind('invoice')))],
            'byCourier.*.sticker' => ['nullable', Rule::in(array_keys(PrintDesigns::ofKind('sticker')))],
            'shippingNote' => ['nullable', 'string', 'max:350'],
            'headerText' => ['nullable', 'string', 'max:200'],
            'skuPrefix' => ['nullable', 'string', 'max:10', 'regex:/^[A-Za-z0-9\-_.]*$/'],
        ], ['skuPrefix.regex' => 'Use English letters, numbers, dash, dot or underscore only.']);

        // Keep only real couriers and real choices.
        $map = [];
        foreach ($this->byCourier as $courier => $pick) {
            if (! in_array($courier, $couriers, true)) {
                continue;
            }
            $row = array_filter([
                'invoice' => (string) ($pick['invoice'] ?? ''),
                'sticker' => (string) ($pick['sticker'] ?? ''),
            ]);
            if ($row !== []) {
                $map[$courier] = $row;
            }
        }

        $old = $this->current();
        $settings->set('print.invoice_design', $this->invoiceDesign);
        $settings->set('print.sticker_design', $this->stickerDesign);
        $settings->set('print.by_courier', $map);
        $settings->set('print.shipping_note', $this->shippingNote);
        $settings->set('print.header_text', $this->headerText);
        $settings->set('print.sku_prefix', $this->skuPrefix);
        $audit->log('settings.printing_updated', null, $old, $this->current());

        $this->load();
        $this->dispatch('hs-toast', message: 'Printing settings saved.');
    }

    public function render(): View
    {
        return view('livewire.admin.settings.printing', [
            'invoices' => PrintDesigns::ofKind('invoice'),
            'stickers' => PrintDesigns::ofKind('sticker'),
            'couriers' => $this->couriers(),
        ]);
    }

    private function load(): void
    {
        $this->invoiceDesign = PrintSettings::invoiceDesign();
        $this->stickerDesign = PrintSettings::stickerDesign();
        $saved = PrintSettings::byCourier();
        $this->byCourier = [];
        foreach (array_keys($this->couriers()) as $courier) {
            $this->byCourier[$courier] = [
                'invoice' => (string) ($saved[$courier]['invoice'] ?? ''),
                'sticker' => (string) ($saved[$courier]['sticker'] ?? ''),
            ];
        }
        $this->shippingNote = (string) settings('print.shipping_note', '');
        $this->headerText = (string) settings('print.header_text', '');
        $this->skuPrefix = PrintSettings::skuPrefix();
    }

    /** @return array<string, mixed> */
    private function current(): array
    {
        return [
            'invoice_design' => PrintSettings::invoiceDesign(),
            'sticker_design' => PrintSettings::stickerDesign(),
            'by_courier' => PrintSettings::byCourier(),
            'shipping_note' => (string) settings('print.shipping_note', ''),
            'header_text' => (string) settings('print.header_text', ''),
            'sku_prefix' => PrintSettings::skuPrefix(),
        ];
    }

    /** @return array<string, string> courier key => name */
    private function couriers(): array
    {
        $out = [];
        foreach (app(CourierManager::class)->drivers() as $key => $driver) {
            $out[$key] = $driver->label();
        }

        return $out;
    }
}
