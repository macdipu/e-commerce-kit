<?php

use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Category;
use App\Domain\Settings\PublicDemo;
use App\Livewire\Admin\Categories\Index as CategoriesIndex;
use App\Livewire\Admin\Landing\Design;
use App\Livewire\Admin\Landing\Index as LandingIndex;
use App\Livewire\Admin\Settings\Email;
use App\Livewire\Admin\Settings\OrderGeneral;
use App\Livewire\Admin\System\Updates;
use Livewire\Livewire;

beforeEach(function () {
    config(['hellosquare.overrides' => []]);
});

function usePublicDemo(bool $public = true, string $mode = 'demo'): void
{
    config(['hellosquare.mode' => $mode, 'hellosquare.public_demo' => $public]);
}

it('is on only in demo mode with the public demo switch', function () {
    usePublicDemo(true, 'production');
    expect(PublicDemo::enabled())->toBeFalse();

    usePublicDemo(false);
    expect(PublicDemo::enabled())->toBeFalse();

    usePublicDemo();
    expect(PublicDemo::enabled())->toBeTrue();
});

it('refuses actions on locked pages but still opens them', function () {
    usePublicDemo();

    Livewire::actingAs(staff(Role::SuperAdmin))->test(Email::class)
        ->assertOk()
        ->set('mailer', 'smtp')
        ->set('host', 'smtp.example.com')
        ->set('fromAddress', 'shop@example.com')
        ->call('save')
        ->assertDispatched('hs-toast', message: PublicDemo::MESSAGE, error: true);

    expect(settings()->get('mail.mailer'))->not->toBe('smtp');
});

it('refuses installing updates in the public demo', function () {
    usePublicDemo();

    Livewire::actingAs(staff(Role::SuperAdmin))->test(Updates::class)
        ->call('install')
        ->assertDispatched('hs-toast', message: PublicDemo::MESSAGE, error: true);
});

it('makes the whole admin view-only: saving any page is refused', function () {
    usePublicDemo();
    $before = settings()->get('orders.number_prefix');

    Livewire::actingAs(staff(Role::SuperAdmin))->test(OrderGeneral::class)
        ->set('orderPrefix', 'DM')
        ->call('save')
        ->assertDispatched('hs-toast', message: PublicDemo::MESSAGE, error: true);

    expect(settings()->get('orders.number_prefix'))->toBe($before);
});

it('refuses adding and deleting catalog items but still opens the forms', function () {
    usePublicDemo();
    $category = Category::query()->create(['name' => 'Tea', 'slug' => 'tea']);

    Livewire::actingAs(staff(Role::SuperAdmin))->test(CategoriesIndex::class)
        ->call('create')
        ->assertSet('editing', true)
        ->assertNotDispatched('hs-toast', message: PublicDemo::MESSAGE, error: true)
        ->set('name', 'Coffee')
        ->call('save')
        ->assertDispatched('hs-toast', message: PublicDemo::MESSAGE, error: true)
        ->call('edit', $category->id)
        ->assertSet('name', 'Tea')
        ->call('delete', $category->id);

    expect(Category::query()->where('name', 'Coffee')->exists())->toBeFalse()
        ->and($category->fresh())->not->toBeNull();
});

it('allows view-only actions and refuses everything else, new buttons included', function () {
    usePublicDemo();
    $page = new CategoriesIndex;

    expect(PublicDemo::blocksCall($page, 'gotoPage'))->toBeFalse()
        ->and(PublicDemo::blocksCall($page, 'create'))->toBeFalse()
        ->and(PublicDemo::blocksCall($page, '$refresh'))->toBeFalse()
        ->and(PublicDemo::blocksCall($page, 'save'))->toBeTrue()
        ->and(PublicDemo::blocksCall($page, 'someNewButton'))->toBeTrue()
        ->and(PublicDemo::blocksCall($page, '_finishUpload'))->toBeTrue()
        // "create" saves straight away on the landing page list, so it is refused there.
        ->and(PublicDemo::blocksCall(new LandingIndex, 'create'))->toBeTrue();

    // The "own AI design" screen: every step can be looked at, nothing can be checked, saved or published.
    $design = new Design;
    expect(PublicDemo::blocksCall($design, 'go'))->toBeFalse();
    foreach (['saveAnswers', 'check', 'useProductPhoto', 'startPhotos', 'removePhoto', 'saveVideo', 'publish', 'removeDesign'] as $action) {
        expect(PublicDemo::blocksCall($design, $action))->toBeTrue($action);
    }
});

it('refuses admin form posts but keeps the notification bell working', function () {
    usePublicDemo();

    expect(PublicDemo::blocksRequest('admin.orders.printed', 'POST'))->toBeTrue()
        ->and(PublicDemo::blocksRequest('admin.landing.video', 'POST'))->toBeTrue()
        ->and(PublicDemo::blocksRequest('admin.orders.invoices', 'GET'))->toBeFalse()
        ->and(PublicDemo::blocksRequest('admin.attention.read-all', 'POST'))->toBeFalse()
        // The shop keeps working for visitors.
        ->and(PublicDemo::blocksRequest('cart.quick-add', 'POST'))->toBeFalse();

    $this->actingAs(staff(Role::SuperAdmin))
        ->postJson(route('admin.orders.printed'), ['ids' => [1]])
        ->assertForbidden()
        ->assertJson(['message' => PublicDemo::MESSAGE]);
});

it('shows a view-only notice in the admin on the public demo only', function () {
    usePublicDemo();
    $this->actingAs(staff(Role::SuperAdmin))->get(route('admin.dashboard'))->assertOk()->assertSee('Demo admin: view only.');

    usePublicDemo(false);
    $this->get(route('admin.dashboard'))->assertOk()->assertDontSee('Demo admin: view only.');
});

it('does not lock anything on a normal demo or live shop', function () {
    usePublicDemo(false);

    Livewire::actingAs(staff(Role::SuperAdmin))->test(Email::class)
        ->call('save')
        ->assertNotDispatched('hs-toast', message: PublicDemo::MESSAGE, error: true);
});

it('refuses password changes for the shared demo login', function () {
    usePublicDemo();
    $user = staff(Role::SuperAdmin);

    $this->actingAs($user)
        ->putJson(route('user-password.update'), [
            'current_password' => 'password',
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])
        ->assertForbidden();
});

it('shows the demo login on the sign-in page and a notice on the shop', function () {
    usePublicDemo();

    $this->get(route('login'))->assertOk()->assertSee('Admin demo: for demo purposes')->assertSee('<code>admin</code>', false);
    $this->get('/')->assertOk()->assertSee('Demo shop: sample products', false);
});

it('hides the demo login on a normal shop', function () {
    usePublicDemo(false);

    $this->get(route('login'))->assertOk()->assertDontSee('Admin demo: for demo purposes');
});

it('signs in with admin / admin on the public demo only', function () {
    usePublicDemo();
    $admin = staff(Role::SuperAdmin, ['email' => PublicDemo::LOGIN, 'password' => PublicDemo::PASSWORD]);

    $this->post(route('login'), ['email' => 'admin', 'password' => 'admin'])->assertRedirect(route('admin.dashboard'));
    $this->post(route('logout'));

    // The same account is blocked if the shop is switched to live mode.
    config(['hellosquare.mode' => 'production']);
    expect($admin->fresh()->isDemoAccount())->toBeTrue()
        ->and($admin->fresh()->maySignIn())->toBeFalse();
});
