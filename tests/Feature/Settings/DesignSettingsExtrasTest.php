<?php

use App\Domain\Access\Role;
use App\Domain\Recommendations\ShoppingAssistant;
use App\Domain\Shipping\CourierManager;
use App\Domain\Tracking\Tracking;
use App\Livewire\Admin\Settings\Ai;
use App\Livewire\Admin\Settings\Business;
use App\Livewire\Admin\Settings\Couriers;
use App\Livewire\Admin\Settings\Storefront;
use App\Livewire\Admin\Settings\TrackingSettings;
use Livewire\Livewire;

// Settings the rebuilt pages made real from the owner's design.

it('switches a courier off for booking without forgetting its keys', function () {
    settings()->set('couriers.steadfast_api_key', 'sf-key', secret: true);
    settings()->set('couriers.steadfast_secret_key', 'sf-secret', secret: true);
    expect(app(CourierManager::class)->available())->toHaveKey('steadfast');

    Livewire::actingAs(staff(Role::Admin))->test(Couriers::class)
        ->assertSet('enabled.steadfast', true)
        ->set('enabled.steadfast', false)->set('enabled.bogus', true)
        ->call('save')->assertHasNoErrors();

    expect(settings('couriers.steadfast_enabled'))->toBeFalse()
        ->and(settings('couriers.bogus_enabled'))->toBeNull()
        ->and(app(CourierManager::class)->available())->not->toHaveKey('steadfast')
        ->and(app(CourierManager::class)->driver('steadfast')->isConfigured())->toBeTrue();
});

it('saves the announcement switch and social links from the storefront page', function () {
    Livewire::actingAs(staff(Role::Admin))->test(Storefront::class)
        ->set('announcementOn', false)
        ->set('facebookUrl', 'facebook.com/myshop')
        ->set('instagramUrl', 'https://instagram.com/myshop')
        ->call('save')->assertHasNoErrors();

    expect(settings('storefront.announcement_enabled'))->toBeFalse()
        ->and(settings('business.facebook_url'))->toBe('https://facebook.com/myshop')
        ->and(settings('business.instagram_url'))->toBe('https://instagram.com/myshop');
});

it('rejects a social link that is not a web address', function () {
    Livewire::actingAs(staff(Role::Admin))->test(Storefront::class)
        ->set('facebookUrl', 'not a link at all')
        ->call('save')->assertHasErrors(['facebookUrl']);
});

it('only lets courier managers open the courier switches', function () {
    Livewire::actingAs(staff(Role::Sales))->test(Couriers::class)->assertForbidden();
});

it('keeps the business page language choice', function () {
    Livewire::actingAs(staff(Role::Admin))->test(Business::class)
        ->set('locale', 'xx')->call('save')->assertHasErrors(['locale']);
});

it('saves the shop language from the business page', function () {
    Livewire::actingAs(staff(Role::Admin))->test(Business::class)
        ->set('form.phone', '01812345678')->set('locale', 'bn')->call('save')->assertHasNoErrors();

    expect(settings('site.locale'))->toBe('bn');
});

it('turns the Meta Conversions API off without removing the token', function () {
    settings()->set('tracking.meta_pixel_id', '123456789012');
    settings()->set('tracking.meta_enabled', true);
    settings()->set('tracking.meta_capi_token', 'capi-token', secret: true);
    expect(Tracking::serverEnabled('meta'))->toBeTrue();

    Livewire::actingAs(staff(Role::Admin))->test(TrackingSettings::class)
        ->assertSet('metaCapi', true)
        ->set('metaCapi', false)->set('enabled.bogus', true)
        ->call('save')->assertHasNoErrors();

    expect(settings('tracking.meta_capi_enabled'))->toBeFalse()
        ->and(settings('tracking.bogus_enabled'))->toBeNull()
        ->and(filled(settings('tracking.meta_capi_token')))->toBeTrue()
        ->and(Tracking::serverEnabled('meta'))->toBeFalse()
        ->and(Tracking::enabled('meta'))->toBeTrue();
});

it('hides the AI assistant from the shop without losing its set-up', function () {
    settings()->set('ai.provider', 'mock');
    expect(app(ShoppingAssistant::class)->enabled())->toBeTrue();

    Livewire::actingAs(staff(Role::Admin))->test(Ai::class)
        ->set('showOnShop', false)->call('save')->assertHasNoErrors();

    expect(settings('ai.provider'))->toBe('mock')
        ->and(app(ShoppingAssistant::class)->ready())->toBeTrue()
        ->and(app(ShoppingAssistant::class)->enabled())->toBeFalse();
});
