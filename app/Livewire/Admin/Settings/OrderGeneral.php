<?php

namespace App\Livewire\Admin\Settings;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Orders\OrderWords;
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

    /** @var array<int, mixed> own order labels (OrderWords) */
    public array $labels = [];

    /** @var array<int, mixed> cancel reasons (OrderWords) */
    public array $reasons = [];

    public string $newLabel = '';

    public string $newReason = '';

    public function mount(SettingsRepository $settings): void
    {
        $this->authorize(P::ManageSettings->value);
        $this->orderPrefix = (string) $settings->get('orders.number_prefix', 'HS');
        $this->labels = OrderWords::labels();
        $this->reasons = OrderWords::reasons();
    }

    /** Put the typed label or reason in its list (saved with Save). */
    public function add(string $list): void
    {
        $this->authorize(P::ManageSettings->value);
        [$list, $typed] = $list === 'labels' ? ['labels', 'newLabel'] : ['reasons', 'newReason'];
        $this->validate([$typed => ['nullable', 'string', 'max:'.OrderWords::MAX_LENGTH]], [], [$typed => 'text']);
        if (trim($this->{$typed}) !== '' && count($this->{$list}) >= OrderWords::MAX) {
            $this->addError($typed, 'You can have up to '.OrderWords::MAX.'. Remove one first.');

            return;
        }
        $this->{$list} = OrderWords::clean([...$this->{$list}, $this->{$typed}]);
        $this->{$typed} = '';
    }

    public function remove(string $list, int $index): void
    {
        $this->authorize(P::ManageSettings->value);
        $list = $list === 'labels' ? 'labels' : 'reasons';
        unset($this->{$list}[$index]);
        $this->{$list} = array_values($this->{$list});
    }

    public function save(SettingsRepository $settings, AuditLogger $audit): void
    {
        $this->authorize(P::ManageSettings->value);
        $this->orderPrefix = strtoupper(trim($this->orderPrefix));
        $this->validate(
            ['orderPrefix' => ['required', 'alpha:ascii', 'min:1', 'max:4']],
            ['orderPrefix.alpha' => 'Use 1–4 English letters, e.g. HS.'],
        );

        // Text typed but not added yet counts too.
        $this->add('labels');
        $this->add('reasons');
        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }

        $old = ['number_prefix' => (string) $settings->get('orders.number_prefix', 'HS'), 'labels' => OrderWords::labels(), 'cancel_reasons' => OrderWords::reasons()];
        $new = ['number_prefix' => $this->orderPrefix, 'labels' => OrderWords::clean($this->labels), 'cancel_reasons' => OrderWords::clean($this->reasons)];
        $settings->set('orders.number_prefix', $new['number_prefix']);
        $settings->set(OrderWords::LABELS, $new['labels']);
        $settings->set(OrderWords::REASONS, $new['cancel_reasons']);
        $audit->log('settings.orders_updated', null, $old, $new);
        $this->dispatch('hs-toast', message: 'Order settings saved.');
    }

    public function render(): View
    {
        return view('livewire.admin.settings.order-general');
    }
}
