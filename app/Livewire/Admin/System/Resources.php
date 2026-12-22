<?php

namespace App\Livewire\Admin\System;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Resources\UsageReport;
use App\Domain\Settings\SettingsRepository;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Admin → Resource usage: is the hosting big enough, what uses the most, and when was it busy. */
#[Layout('layouts::admin')]
#[Title('Resource usage')]
class Resources extends Component
{
    #[Url]
    public string $period = 'day';

    /** auto | shared | own */
    public string $hosting = 'auto';

    public string $diskLimit = '';

    public function mount(SettingsRepository $settings): void
    {
        $this->authorize(P::ViewResources->value);
        $this->hosting = (string) $settings->get('resources.hosting', 'auto');
        $this->diskLimit = (string) $settings->get('resources.disk_limit_gb', '');
    }

    public function save(SettingsRepository $settings, AuditLogger $audit): void
    {
        $this->authorize(P::ViewResources->value);
        $this->validate([
            'hosting' => [Rule::in(['auto', 'shared', 'own'])],
            'diskLimit' => ['nullable', 'numeric', 'min:0.1', 'max:100000'],
        ], attributes: ['diskLimit' => 'storage']);

        $settings->set('resources.hosting', $this->hosting);
        $settings->set('resources.disk_limit_gb', $this->diskLimit === '' ? null : (float) $this->diskLimit);
        $audit->log('settings.resources_updated', null, [], ['hosting' => $this->hosting, 'disk_limit_gb' => $this->diskLimit]);
        $this->dispatch('hs-toast', message: 'Hosting plan saved.');
    }

    public function render(UsageReport $report): View
    {
        $this->authorize(P::ViewResources->value);
        if (! isset(UsageReport::PERIODS[$this->period])) {
            $this->period = 'day';
        }

        return view('livewire.admin.system.resources', $report->build($this->period));
    }
}
