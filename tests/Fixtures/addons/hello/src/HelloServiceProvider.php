<?php

namespace EcommerceKit\Addons\Hello;

use App\Addons\AddonServiceProvider;
use App\Domain\Access\AddonPermission;
use App\Domain\Access\Role;

/** A tiny add-on used by tests/Feature/Addons: one of each hook. */
final class HelloServiceProvider extends AddonServiceProvider
{
    protected string $slug = 'hello';

    public function boot(): void
    {
        $this->bootAddon();
        $hooks = $this->hooks();
        $hooks->permission(new AddonPermission('hello.view', 'See the hello page', 'Hello', [Role::Manager]));
        $hooks->menuItem(null, ['label' => 'Hello', 'icon' => 'star', 'route' => 'admin.hello', 'can' => 'hello.view'], after: 'Orders');
        $hooks->slot('order.show.calls', 'hello::slot', fn (array $data) => ['number' => $data['order']->order_number]);
        $hooks->landingTemplate('hello', ['label' => 'Hello page', 'tag' => 'Test', 'description' => 'Test template', 'colors' => ['#000000', '#ffffff'], 'settings' => [], 'sections' => [['type' => 'hero', 'data' => ['heading' => 'Hello']]]]);
        $hooks->printDesign(['hello-sticker', 'Hello sticker', 'Test design', 50, 75, null], 'hello::sticker');
    }
}
