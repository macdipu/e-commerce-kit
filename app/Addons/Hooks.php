<?php

namespace App\Addons;

use App\Domain\Access\AddonPermission;
use BackedEnum;
use Closure;
use Illuminate\Support\Facades\View;

/**
 * The places where add-ons plug into the core. Add-ons call these from their service provider's boot().
 *
 *  - permission(): extra permissions (roles editor, Super Admin, default roles)
 *  - menuItem():   sidebar items, in any sidebar group (e.g. null for the top group, or "Settings")
 *  - slot():       a view rendered at a named place in core pages with @addons('slot.name', [...])
 *  - landingTemplate(), printDesign(): more landing-page templates and invoice/sticker designs
 *
 * Slots in the core: admin.body.end (admin layout), order.show.calls (order page, $order).
 */
final class Hooks
{
    /** @var array<string, AddonPermission> */
    private array $permissions = [];

    /** @var list<array{group: ?string, item: array<string, mixed>, after: ?string}> */
    private array $menu = [];

    /** @var array<string, list<array{view: string, data: ?Closure}>> */
    private array $slots = [];

    /** @var array<string, array<string, mixed>> */
    private array $landingTemplates = [];

    /** @var list<array{row: array<int, mixed>, view: string}> */
    private array $printDesigns = [];

    public function permission(AddonPermission $permission): void
    {
        $this->permissions[$permission->value] = $permission;
    }

    /** @return array<string, AddonPermission> */
    public function permissions(): array
    {
        return $this->permissions;
    }

    /**
     * @param  array{label: string, route: string, icon?: string, match?: string|list<string>, can?: string|BackedEnum, show?: Closure}  $item
     * @param  ?string  $after  label of the item to place it after (appended to the group when not found)
     */
    public function menuItem(?string $group, array $item, ?string $after = null): void
    {
        $this->menu[] = ['group' => $group, 'item' => $item, 'after' => $after];
    }

    /**
     * Add the registered menu items to the core sidebar groups.
     *
     * @param  list<array<string, mixed>>  $groups
     * @return list<array<string, mixed>>
     */
    public function applyMenu(array $groups): array
    {
        foreach ($this->menu as $entry) {
            $item = $entry['item'];
            if (isset($item['show']) && $item['show'] instanceof Closure) {
                $item['show'] = (bool) ($item['show'])();
            }
            // The old long top group is now split up, so an item placed "after Products" goes where Products is.
            $target = $entry['group'];
            if ($target === null && $entry['after'] !== null) {
                foreach ($groups as $group) {
                    if (in_array($entry['after'], array_column($group['items'], 'label'), true)) {
                        $target = $group['label'] ?? null;
                        break;
                    }
                }
            }
            foreach (array_keys($groups) as $g) {
                if (($groups[$g]['label'] ?? null) !== $target) {
                    continue;
                }
                $at = $entry['after'] === null ? false : array_search($entry['after'], array_column($groups[$g]['items'], 'label'), true);
                if ($at === false) {
                    $groups[$g]['items'][] = $item;
                } else {
                    array_splice($groups[$g]['items'], $at + 1, 0, [$item]);
                }
                break;
            }
        }

        return $groups;
    }

    /** @param  ?Closure(array<string, mixed>): array<string, mixed>  $data  extra view data, given the slot's data */
    public function slot(string $name, string $view, ?Closure $data = null): void
    {
        $this->slots[$name][] = ['view' => $view, 'data' => $data];
    }

    /** @param  array<string, mixed>  $data */
    public function render(string $name, array $data = []): string
    {
        $html = '';
        foreach ($this->slots[$name] ?? [] as $slot) {
            $html .= View::make($slot['view'], $slot['data'] ? [...$data, ...($slot['data'])($data)] : $data)->render();
        }

        return $html;
    }

    /** @param  array<string, mixed>  $template  same format as LandingTemplates::all() entries */
    public function landingTemplate(string $key, array $template): void
    {
        $this->landingTemplates[$key] = $template;
    }

    /** @return array<string, array<string, mixed>> */
    public function landingTemplates(): array
    {
        return $this->landingTemplates;
    }

    /**
     * @param  array<int, mixed>  $row  same format as a PrintDesigns row: [key, name, about, w mm, h mm|null, rows|null, perUnit?]
     * @param  string  $view  the Blade view that draws one sheet
     */
    public function printDesign(array $row, string $view): void
    {
        $this->printDesigns[] = ['row' => $row, 'view' => $view];
    }

    /** @return list<array{row: array<int, mixed>, view: string}> */
    public function printDesigns(): array
    {
        return $this->printDesigns;
    }
}
