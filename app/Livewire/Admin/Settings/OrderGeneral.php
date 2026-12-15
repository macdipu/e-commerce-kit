<?php

namespace App\Livewire\Admin\Settings;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Settings\SettingsRepository;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * General order settings shown at the top of Settings → Order management
 * (the EcomDrive connection below it has its own permission and its own Save).
 */
class OrderGeneral extends Component
{
    public string $orderPrefix = 'HS';

    public function mount(SettingsRepository $settings): void
    {
        $this->authorize(P::ManageSettings->value);
        $this->orderPrefix = (string) $settings->get('orders.number_prefix', 'HS');
    }

    public function save(SettingsRepository $settings, AuditLogger $audit): void
    {
        $this->authorize(P::ManageSettings->value);
        $this->orderPrefix = strtoupper(trim($this->orderPrefix));
        $this->validate(
            ['orderPrefix' => ['required', 'alpha:ascii', 'min:1', 'max:4']],
            ['orderPrefix.alpha' => 'Use 1–4 English letters, e.g. HS.'],
        );

        $old = (string) $settings->get('orders.number_prefix', 'HS');
        $settings->set('orders.number_prefix', $this->orderPrefix);
        $audit->log('settings.orders_updated', null, ['number_prefix' => $old], ['number_prefix' => $this->orderPrefix]);
        $this->dispatch('hs-toast', message: 'Order settings saved.');
    }

    public function render(): View
    {
        return view('livewire.admin.settings.order-general');
    }
}
