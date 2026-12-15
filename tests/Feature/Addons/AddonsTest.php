<?php

use App\Addons\Addon;
use App\Addons\AddonManager;
use App\Addons\Hooks;
use App\Domain\Access\AccessManager;
use App\Domain\Access\Permissions;
use App\Domain\Access\Role;
use App\Domain\Landing\LandingTemplates;
use App\Domain\Printing\PrintDesigns;
use Illuminate\Support\Facades\Blade;
use Spatie\Permission\Models\Role as RoleModel;

/** Start the sample add-on in tests/Fixtures/addons/hello (one of each hook). */
function bootHelloAddon(array $disabled = []): AddonManager
{
    config(['hellosquare.addons.paths' => [base_path('tests/Fixtures/addons')], 'hellosquare.addons.disabled' => $disabled]);
    app()->forgetInstance(AddonManager::class);
    $manager = app(AddonManager::class);
    $manager->boot();
    app('router')->getRoutes()->refreshNameLookups();
    app(AccessManager::class)->syncCatalogue();

    return $manager;
}

it('finds an add-on and registers its permission, template and print design', function () {
    $manager = bootHelloAddon();

    expect($manager->has('hello'))->toBeTrue()
        ->and($manager->get('hello')->tier)->toBe('free')
        ->and(Permissions::values())->toContain('hello.view')
        ->and(LandingTemplates::exists('hello'))->toBeTrue()
        ->and(LandingTemplates::exists(LandingTemplates::DEFAULT))->toBeTrue()
        ->and(PrintDesigns::find('hello-sticker'))->toMatchArray(['kind' => 'sticker', 'view' => 'hello::sticker', 'size' => '50 × 75 mm'])
        ->and(PrintDesigns::find('invoice-5')['view'])->toBe('print.designs.invoice-5');
});

it('gives add-on permissions to Super Admin and the add-on\'s default roles, and guards its pages', function () {
    bootHelloAddon();

    expect(RoleModel::findByName(Role::SuperAdmin->value)->hasPermissionTo('hello.view'))->toBeTrue()
        ->and(RoleModel::findByName(Role::Manager->value)->hasPermissionTo('hello.view'))->toBeTrue()
        ->and(RoleModel::findByName(Role::Support->value)->hasPermissionTo('hello.view'))->toBeFalse();

    $this->actingAs(staff(Role::Manager))->get(adminUrl('hello'))->assertOk()->assertSee('Hello from an add-on');
    $this->actingAs(staff(Role::Support))->get(adminUrl('hello'))->assertForbidden();
});

it('shows the add-on\'s sidebar item only to staff with its permission', function () {
    bootHelloAddon();
    $link = 'href="'.route('admin.hello').'"';

    $this->actingAs(staff(Role::Manager))->get(adminUrl())->assertOk()->assertSee($link, false);
    $this->actingAs(staff(Role::Support))->get(adminUrl())->assertOk()->assertDontSee($link, false);
});

it('renders add-on views in core slots', function () {
    bootHelloAddon();

    expect(Blade::render("@addons('order.show.calls', ['order' => \$order])", ['order' => (object) ['order_number' => 'HS-77']]))
        ->toContain('Hello add-on slot for HS-77')
        ->and(app(Hooks::class)->render('no.such.slot'))->toBe('');
});

it('serves only the files in an add-on\'s public folder', function () {
    bootHelloAddon();

    $js = $this->get(route('addon-asset', ['slug' => 'hello', 'path' => 'hello.js']))->assertOk();
    expect($js->headers->get('Content-Type'))->toStartWith('text/javascript');
    expect(addon_asset('hello', 'hello.js'))->toContain('/addon-assets/hello/hello.js?v=');
    $this->get('/addon-assets/hello/addon-secret.txt')->assertNotFound();
    $this->get('/addon-assets/hello/../addon.json')->assertNotFound();
    $this->get('/addon-assets/hello/..%2Faddon.json')->assertNotFound();
    $this->get('/addon-assets/nope/hello.js')->assertNotFound();
});

it('skips switched-off add-ons and folders without a valid addon.json', function () {
    expect(bootHelloAddon(['hello'])->has('hello'))->toBeFalse()
        ->and(Permissions::values())->not->toContain('hello.view')
        ->and(Addon::fromFolder(base_path('tests/Fixtures')))->toBeNull()
        ->and(Addon::fromFolder(base_path('tests/Fixtures/addons/hello/src')))->toBeNull();
});
