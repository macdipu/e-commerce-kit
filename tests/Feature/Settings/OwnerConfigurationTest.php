<?php

/*
 * HelloSquare is shared with many shop owners: nothing business-specific may be
 * built in. Every owner enters their own details, keys and pixels (admin panel
 * or .env).
 */

use App\Domain\Access\Role;
use App\Domain\Tracking\Tracking;

it('ships without any business details, keys or pixel ids', function () {
    foreach (['business.tagline', 'business.phone', 'business.whatsapp', 'business.email', 'business.address',
        'storefront.announcement', 'storefront.hero_title'] as $key) {
        expect(config('hellosquare.'.$key))->toBe('', $key);
    }
    foreach (['meta_pixel_id', 'meta_capi_token', 'ga4_measurement_id', 'ga4_api_secret', 'gtm_id', 'gads_conversion_id', 'tiktok_pixel_id', 'tiktok_access_token', 'clarity_id'] as $key) {
        expect(settings('tracking.'.$key))->toBeNull($key);
    }
    expect(settings('ai.api_key'))->toBeNull()
        ->and(settings('payments.bkash_app_key'))->toBeNull()
        ->and(settings('sms.bulksmsbd_api_key'))->toBeNull()
        ->and(settings('couriers.steadfast_api_key'))->toBeNull();

    $this->get('/')->assertOk()->assertDontSee('01700000000');
});

it('reads pixel ids and tokens from .env when the owner prefers that', function () {
    config(['hellosquare.overrides' => ['tracking.meta_pixel_id' => '998877665544'] + config('hellosquare.overrides'), 'hellosquare.mode' => 'production']);
    settings()->set('tracking.meta_enabled', true);

    expect(Tracking::enabled('meta'))->toBeTrue();
    $this->get('/')->assertSee('998877665544', false);
});

it('never prints integration secrets on admin pages', function () {
    settings()->set('tracking.meta_capi_token', 'EAAB-super-secret', secret: true);
    settings()->set('payments.bkash_app_secret', 'bkash-super-secret', secret: true);

    $admin = staff(Role::SuperAdmin);
    foreach (['admin.settings.tracking', 'admin.settings.payments'] as $route) {
        $this->actingAs($admin)->get(route($route))->assertOk()->assertDontSee('super-secret');
    }
});
