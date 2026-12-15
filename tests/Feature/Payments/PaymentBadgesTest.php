<?php

use App\Domain\Access\Role;
use App\Domain\Payments\PaymentBadges;
use App\Domain\Settings\SettingsRepository;
use App\Livewire\Admin\Settings\Payments;
use Livewire\Livewire;

it('shows only cash on delivery for a cash-only shop until the owner picks marks', function () {
    $s = app(SettingsRepository::class);
    $s->set('payments.cod_enabled', true);
    $s->set('payments.mock_enabled', false);

    expect(app(PaymentBadges::class)->shown())->toBe(['cod']);
    $this->get('/')->assertOk()->assertSee('Pay With')->assertDontSee('Mastercard');
});

it('follows card gateways that are switched on', function () {
    app(SettingsRepository::class)->set('payments.sslcommerz_enabled', true);

    expect(app(PaymentBadges::class)->shown())->toBe(['cod', 'bkash', 'nagad', 'rocket', 'visa', 'mastercard']);
});

it('lets the owner tick exactly the marks to show, in a fixed order', function () {
    Livewire::actingAs(staff(Role::SuperAdmin))->test(Payments::class)
        ->set('badges', ['nagad', 'cod', 'bkash'])
        ->call('save')->assertHasNoErrors();

    expect(app(PaymentBadges::class)->shown())->toBe(['cod', 'bkash', 'nagad']);
    $this->get('/')->assertOk()->assertSee('Nagad')->assertDontSee('Rocket');
});

it('hides the row when nothing is ticked and refuses unknown marks', function () {
    Livewire::actingAs(staff(Role::SuperAdmin))->test(Payments::class)
        ->set('badges', ['paypal'])->call('save')->assertHasErrors('badges.0')
        ->set('badges', [])->call('save')->assertHasNoErrors();

    $this->get('/')->assertOk()->assertDontSee('Pay With');
});
