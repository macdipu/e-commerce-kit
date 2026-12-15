<?php

namespace App\Livewire\Admin\System;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Updates\Manifest;
use App\Domain\Updates\Release;
use App\Domain\Updates\Updater;
use App\Domain\Updates\UpdateState;
use App\Domain\Updates\Version;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Throwable;

/** Admin → Updates: see the installed and newest version, install it with one click, turn automatic fixes on/off. */
#[Layout('layouts::admin')]
#[Title('Updates')]
class Updates extends Component
{
    public ?string $error = null;

    /** Install small fixes automatically (saved with the page's Save changes button). */
    public bool $auto = true;

    public function mount(UpdateState $state): void
    {
        $this->authorize(P::ManageUpdates->value);
        $this->auto = (bool) ($state->get()['auto'] ?? true);
    }

    public function save(UpdateState $state, AuditLogger $audit): void
    {
        $this->authorize(P::ManageUpdates->value);
        $this->validate(['auto' => ['boolean']]);
        if ($this->auto !== (bool) ($state->get()['auto'] ?? true)) {
            $state->put(['auto' => $this->auto]);
            $audit->log('system.auto_updates_'.($this->auto ? 'on' : 'off'));
        }
        $this->dispatch('hs-toast', message: 'Update settings saved.');
    }

    public function checkNow(Updater $updater): void
    {
        $this->authorize(P::ManageUpdates->value);
        $updater->check();
        Cache::forget('updates.modified');
    }

    public function install(Updater $updater, UpdateState $state, AuditLogger $audit): void
    {
        $this->authorize(P::ManageUpdates->value);
        $latest = $state->get()['latest'] ?? null;
        if (! $latest) {
            $this->error = 'Check for updates first.';

            return;
        }
        try {
            $updater->schedule(Release::fromArray($latest));
        } catch (Throwable $e) {
            $this->error = $e->getMessage();

            return;
        }
        $this->error = null;
        $audit->log('system.update_scheduled', null, ['version' => Version::current()], ['version' => $latest['version']]);
    }

    public function toggleAuto(UpdateState $state, AuditLogger $audit): void
    {
        $this->authorize(P::ManageUpdates->value);
        $on = ! ($state->get()['auto'] ?? true);
        $state->put(['auto' => $on]);
        $this->auto = $on;
        $audit->log('system.auto_updates_'.($on ? 'on' : 'off'));
    }

    public function render(UpdateState $state, Updater $updater): View
    {
        $s = $state->get();
        $current = Version::current();
        $latest = $s['latest'] ?? null;
        $heartbeat = $s['heartbeat'] ?? null;

        return view('livewire.admin.system.updates', [
            'state' => $s,
            'current' => $current,
            'latest' => $latest,
            'available' => $latest && Version::isNewer($latest['version'], $current),
            'patch' => $latest && Version::isPatch($latest['version'], $current),
            'notes' => $latest ? Str::markdown((string) $latest['notes'], ['html_input' => 'strip', 'allow_unsafe_links' => false]) : '',
            'blockers' => $updater->blockers(),
            'modified' => Cache::remember('updates.modified', 600, fn () => Manifest::modified(base_path())),
            'cronOk' => $heartbeat && now()->diffInMinutes($heartbeat, true) < 5,
            'busy' => $state->busy(),
        ]);
    }
}
