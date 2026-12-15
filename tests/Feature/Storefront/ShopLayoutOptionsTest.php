<?php

// Footer & buttons (Settings → Storefront): footer columns, simple footer, floating buttons.
// The "Powered by HelloSquare" credit always stays (NOTICE, AGPL-3.0 section 7(b)).

use App\Domain\Access\Role;
use App\Domain\Content\ShopLayoutOptions;
use App\Livewire\Admin\Settings\Storefront;
use Livewire\Livewire;

it('shows the full footer and both floating buttons by default', function () {
    $this->get('/shop')->assertOk()
        ->assertSee('Shop By')->assertSee('Consumer Policy')->assertSee('Support')
        ->assertSee('fixed top-1/2 right-0', false)->assertSee(__('Back to top'))
        ->assertSee('Powered by HelloSquare');
});

it('leaves out the footer columns and buttons the owner switched off', function () {
    settings()->setMany('storefront', ['footer_shop_by' => false, 'footer_policies' => false, 'show_floating_cart' => false, 'show_back_to_top' => false]);

    $this->get('/shop')->assertOk()
        ->assertDontSee('Shop By')->assertDontSee('Consumer Policy')->assertSee('Order Tracking')
        ->assertDontSee('fixed top-1/2 right-0', false)->assertDontSee(__('Back to top'))
        ->assertSee('Powered by HelloSquare');
});

it('keeps the bottom line and the credit with the simple footer', function () {
    settings()->set('storefront.footer_full', false);

    expect(ShopLayoutOptions::anyColumn())->toBeFalse();
    $this->get('/shop')->assertOk()
        ->assertDontSee('Shop By')->assertDontSee('Order Tracking')->assertDontSee('Consumer Policy')
        ->assertSee('Copyright')->assertSee('Powered by HelloSquare');
});

it('saves the footer and button choices', function () {
    Livewire::actingAs(staff(Role::Admin))->test(Storefront::class)
        ->assertSet('footerFull', true)->assertSet('footerColumns.support', true)->assertSet('shopButtons.floating_cart', true)
        ->set('footerColumns.support', false)->set('shopButtons.back_to_top', false)
        ->call('save')->assertHasNoErrors();

    expect(ShopLayoutOptions::column('support'))->toBeFalse()
        ->and(ShopLayoutOptions::column('about'))->toBeTrue()
        ->and(ShopLayoutOptions::button('back_to_top'))->toBeFalse()
        ->and(ShopLayoutOptions::button('floating_cart'))->toBeTrue()
        ->and(ShopLayoutOptions::column('nope'))->toBeFalse();

    Livewire::actingAs(staff(Role::Admin))->test(Storefront::class)->set('footerFull', false)->call('save');
    expect(ShopLayoutOptions::fullFooter())->toBeFalse()->and(ShopLayoutOptions::column('about'))->toBeFalse();
});
