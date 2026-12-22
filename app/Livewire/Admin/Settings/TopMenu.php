<?php

namespace App\Livewire\Admin\Settings;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permission as P;
use App\Domain\Catalog\Models\Category;
use App\Domain\Content\Models\Page;
use App\Domain\Content\ShopLink;
use App\Domain\Content\ShopMenu;
use App\Domain\Settings\SettingsRepository;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** The links at the top of the shop. Automatic (offers + main categories) until the owner makes their own. */
#[Layout('layouts::admin')]
#[Title('Top menu')]
class TopMenu extends Component
{
    public bool $own = false;

    /** @var array<int, mixed> [['kind' => …, 'ref' => …, 'label' => …]]; cleaned by ShopMenu::sanitize */
    public array $items = [];

    public string $kind = 'category';

    public string $ref = '';

    public string $label = '';

    public function mount(): void
    {
        $this->authorize(P::ManageContent->value);
        $this->items = ShopMenu::sanitize(settings(ShopMenu::KEY));
        $this->own = $this->items !== [];
    }

    /** Start from today's menu, so the owner only changes what they want. */
    public function start(): void
    {
        $this->authorize(P::ManageContent->value);
        $this->items = [['kind' => 'offers', 'ref' => null, 'label' => null]];
        foreach (Category::query()->active()->whereNull('parent_id')->ordered()->limit(ShopMenu::MAX - 1)->pluck('id') as $id) {
            $this->items[] = ['kind' => 'category', 'ref' => $id, 'label' => null];
        }
        $this->own = true;
    }

    public function updatedKind(): void
    {
        $this->reset('ref');
        $this->resetValidation();
    }

    public function add(): void
    {
        $this->authorize(P::ManageContent->value);
        $this->resetValidation();
        $this->validate(['kind' => ['required', 'in:'.implode(',', array_keys(ShopMenu::KINDS))], 'label' => ['nullable', 'string', 'max:'.ShopMenu::LABEL_MAX]]);
        if (count($this->items) >= ShopMenu::MAX) {
            $this->addError('kind', 'A menu can have up to '.ShopMenu::MAX.' links. Remove one first.');

            return;
        }
        if ($this->kind === 'link' && trim($this->label) === '') {
            $this->addError('label', 'Write the text customers see.');

            return;
        }
        $item = ShopMenu::sanitize([['kind' => $this->kind, 'ref' => $this->ref, 'label' => $this->label]]);
        if ($item === []) {
            $this->addError('ref', $this->kind === 'link' ? ShopLink::HELP : 'Choose one from the list.');

            return;
        }
        $this->items[] = $item[0];
        $this->reset('ref', 'label');
    }

    public function move(int $from, int $step): void
    {
        $this->authorize(P::ManageContent->value);
        $to = $from + ($step < 0 ? -1 : 1);
        $this->items = array_values($this->items);
        if (isset($this->items[$from], $this->items[$to])) {
            [$this->items[$from], $this->items[$to]] = [$this->items[$to], $this->items[$from]];
        }
    }

    public function remove(int $index): void
    {
        $this->authorize(P::ManageContent->value);
        unset($this->items[$index]);
        $this->items = array_values($this->items);
    }

    public function save(SettingsRepository $settings, AuditLogger $audit): void
    {
        $this->authorize(P::ManageContent->value);
        $this->resetValidation();
        foreach ($this->items as $i => $item) {
            if (is_array($item) && ($item['kind'] ?? null) === 'link' && trim((string) (is_string($item['label'] ?? null) ? $item['label'] : '')) === '') {
                $this->addError('items.'.$i, 'Write the text customers see.');

                return;
            }
        }
        $this->items = ShopMenu::sanitize($this->items);
        if ($this->items === []) {
            $this->addError('kind', 'Add at least one link, or go back to the automatic menu.');

            return;
        }
        $settings->set(ShopMenu::KEY, $this->items);
        ShopMenu::forget();
        $audit->log('settings.menu_updated', null, [], ['links' => count($this->items)]);
        $this->dispatch('hs-toast', message: 'Menu saved.');
    }

    public function automatic(SettingsRepository $settings, AuditLogger $audit): void
    {
        $this->authorize(P::ManageContent->value);
        $settings->set(ShopMenu::KEY, null);
        ShopMenu::forget();
        $audit->log('settings.menu_updated', null, [], ['links' => 'automatic']);
        $this->reset('own', 'items', 'ref', 'label');
        $this->resetValidation();
        $this->dispatch('hs-toast', message: 'The menu is automatic again.');
    }

    public function render(): View
    {
        $all = Category::query()->ordered()->get(['id', 'name', 'parent_id', 'is_active']);

        return view('livewire.admin.settings.top-menu', [
            'categories' => $all->whereNull('parent_id')->flatMap(fn (Category $c) => [$c, ...$all->where('parent_id', $c->id)])
                ->concat($all->whereNotNull('parent_id'))->unique('id')->values(),
            'categoryNames' => $all->keyBy('id'),
            'pages' => Page::query()->orderBy('title')->get(['id', 'title', 'is_published'])->keyBy('id'),
        ]);
    }
}
