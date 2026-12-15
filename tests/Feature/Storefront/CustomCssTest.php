<?php

// Custom CSS (Settings → Storefront): only with the settings permission, cannot break out of
// its <style> tag, can be switched off, and ?safe-mode=1 shows the shop without it.

use App\Domain\Access\Role;
use App\Domain\Content\CustomCss;
use App\Livewire\Admin\Settings\Storefront;
use Livewire\Livewire;

it('adds the owner’s CSS to every shop page', function () {
    Livewire::actingAs(staff(Role::Admin))->test(Storefront::class)
        ->set('customCss', ".hs-test { color: red; }\r\n")->call('saveCss')->assertHasNoErrors()->assertDispatched('hs-toast');

    $this->get('/')->assertOk()->assertSee('<style id="hs-custom-css">.hs-test { color: red; }</style>', false);
    $this->get('/shop')->assertOk()->assertSee('.hs-test { color: red; }', false);
    $this->assertDatabaseHas('audit_logs', ['action' => 'settings.custom_css_updated']);
});

it('never lets the CSS leave its style tag', function () {
    $attack = '.a{} </style><script>alert(1)</script><img src=x onerror=alert(2)>';
    Livewire::actingAs(staff(Role::Admin))->test(Storefront::class)->set('customCss', $attack)->call('saveCss');

    expect(settings('storefront.custom_css'))->not->toContain('<');
    $html = $this->get('/')->assertOk()->getContent();
    expect($html)->not->toContain('<script>alert(1)')->not->toContain('<img src=x');

    // Even a value put in the database another way is cleaned on output.
    settings()->set('storefront.custom_css', '.b{} </style><script>alert(3)</script>');
    expect($this->get('/')->getContent())->not->toContain('<script>alert(3)');
});

it('shows the shop without the CSS in safe mode or when switched off', function () {
    settings()->set('storefront.custom_css', '.hs-test { color: red; }');

    $this->get('/?safe-mode=1')->assertOk()->assertDontSee('hs-custom-css', false);

    settings()->set('storefront.custom_css_enabled', false);
    $this->get('/')->assertOk()->assertDontSee('hs-custom-css', false);
    expect(settings('storefront.custom_css'))->toBe('.hs-test { color: red; }'); // kept, only off
});

it('limits the size and ignores non-text values', function () {
    expect(mb_strlen(CustomCss::clean(str_repeat('a', CustomCss::MAX + 500))))->toBe(CustomCss::MAX);
    settings()->set('storefront.custom_css', ['not', 'css']);
    expect(CustomCss::forPage())->toBe('');
    $this->get('/')->assertOk()->assertDontSee('hs-custom-css', false);

    Livewire::actingAs(staff(Role::Admin))->test(Storefront::class)
        ->set('customCss', str_repeat('a', CustomCss::MAX + 1))->call('saveCss')->assertHasErrors(['customCss']);
});

it('lets only staff with the settings permission change the CSS', function () {
    // Moderators may edit the storefront (content) but not the CSS.
    Livewire::actingAs(staff(Role::Moderator))->test(Storefront::class)
        ->assertDontSee('Custom CSS')
        ->set('customCss', 'body{display:none}')->call('saveCss')->assertForbidden();
    expect(settings('storefront.custom_css'))->toBeNull();

    // The main Save never touches the CSS.
    Livewire::actingAs(staff(Role::Moderator))->test(Storefront::class)
        ->set('customCss', 'body{display:none}')->call('save')->assertHasNoErrors();
    expect(settings('storefront.custom_css'))->toBeNull();
});
