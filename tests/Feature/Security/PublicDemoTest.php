<?php

use App\Domain\Access\Role;
use App\Domain\Settings\PublicDemo;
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

it('leaves pages that are safe to try working', function () {
    usePublicDemo();

    Livewire::actingAs(staff(Role::SuperAdmin))->test(OrderGeneral::class)
        ->set('orderPrefix', 'DM')
        ->call('save')
        ->assertHasNoErrors()
        ->assertNotDispatched('hs-toast', message: PublicDemo::MESSAGE, error: true);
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
