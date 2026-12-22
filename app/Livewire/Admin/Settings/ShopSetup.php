<?php

namespace App\Livewire\Admin\Settings;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\ProductDetail;
use App\Domain\Catalog\Models\SizeChart;
use App\Domain\Checkout\Models\OrderQuestion;
use App\Domain\Settings\SettingsRepository;
use App\Domain\ShopTypes\Modules;
use App\Domain\ShopTypes\ShopTypes;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** A guide to setting up the catalogue, examples to copy from (ShopTypes), and the parts the shop uses. */
#[Layout('layouts::admin')]
#[Title('Shop setup')]
class ShopSetup extends Component
{
    /** Kind of shop whose examples are open. */
    public ?string $chosen = null;

    /** @var array<string, array<int, string>> ticked names per part; nothing is ticked beforehand */
    public array $picked = ['categories' => [], 'details' => [], 'size_charts' => []];

    /** @var array<string, bool> module => on */
    public array $modules = [];

    public function mount(): void
    {
        $this->authorize(P::ManageSettings->value);
        $this->readModules();
    }

    public function choose(string $key): void
    {
        $this->authorize(P::ManageSettings->value);
        abort_unless(in_array($key, ShopTypes::KEYS, true), 422);
        $this->reset('picked');
        $this->resetValidation();
        $this->chosen = $key;
    }

    public function pickAll(ShopTypes $types): void
    {
        $this->authorize(P::ManageSettings->value);
        if ($this->chosen !== null && in_array($this->chosen, ShopTypes::KEYS, true)) {
            $this->picked = $types->preview($this->chosen);
        }
    }

    public function cancel(): void
    {
        $this->chosen = null;
    }

    public function apply(ShopTypes $types, AuditLogger $audit): void
    {
        $this->authorize(P::ManageSettings->value);
        $this->authorize(P::ManageCategories->value);
        $key = (string) $this->chosen;
        abort_unless(in_array($key, ShopTypes::KEYS, true), 422);

        $this->resetErrorBag('picked');
        // Only names from the example list are copied, whatever else the browser sends.
        $only = [];
        foreach ($types->preview($key) as $part => $names) {
            $only[$part] = array_values(array_intersect($names, array_filter((array) ($this->picked[$part] ?? []), 'is_string')));
        }
        if (array_filter($only) === []) {
            $this->addError('picked', 'Tick at least one example.');

            return;
        }

        $added = $types->apply($key, $only);
        $audit->log('shop_examples.copied', null, [], ['type' => $key] + $only);
        $this->chosen = null;
        $this->readModules();
        $total = array_sum($added);
        $this->dispatch('hs-toast', message: 'Added '.$total.' '.($total === 1 ? 'item' : 'items').' to your shop.');
    }

    public function save(SettingsRepository $settings, AuditLogger $audit): void
    {
        $this->authorize(P::ManageSettings->value);
        foreach (array_keys(Modules::LIST) as $key) {
            $old = Modules::on($key);
            $new = (bool) ($this->modules[$key] ?? false);
            if ($old !== $new) {
                $settings->set('modules.'.$key, $new);
                $audit->log('module.switched', null, [$key => $old], [$key => $new]);
            }
        }
        // The whole page again: the sidebar changes with the switches.
        session()->flash('status', 'Settings saved.');
        $this->redirectRoute('admin.settings.shop-setup', navigate: true);
    }

    private function readModules(): void
    {
        $this->modules = array_map(fn (string $key) => Modules::on($key), array_combine(array_keys(Modules::LIST), array_keys(Modules::LIST)));
    }

    public function render(ShopTypes $types): View
    {
        return view('livewire.admin.settings.shop-setup', [
            'types' => ShopTypes::options(),
            'counts' => ['categories' => Category::query()->count(), 'details' => ProductDetail::query()->count(), 'questions' => OrderQuestion::query()->count(), 'size_charts' => SizeChart::query()->count()],
            'preview' => $this->chosen !== null && in_array($this->chosen, ShopTypes::KEYS, true) ? $types->preview($this->chosen) : null,
            'canApply' => auth()->user()->can(P::ManageCategories->value),
            'moduleList' => Modules::LIST,
        ]);
    }
}
