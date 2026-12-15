<?php

use App\Domain\Access\Role;

it('sends security headers on storefront and admin pages', function () {
    $r = $this->get('/');
    $r->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    expect($r->headers->get('Content-Security-Policy'))
        ->toContain("base-uri 'self'")->toContain("object-src 'none'")->toContain("frame-ancestors 'self'");

    $admin = $this->actingAs(staff(Role::Admin))->get('/admin');
    $admin->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    expect($admin->headers->get('Cache-Control'))->toContain('no-store');
});

it('does not reveal framework details', function () {
    $this->get('/')->assertHeaderMissing('X-Powered-By');
    $this->get('/definitely-not-a-page')->assertNotFound()->assertDontSee('Symfony')->assertDontSee('vendor/laravel');
});

it('keeps guests out of every admin page', function () {
    foreach (['admin.dashboard', 'admin.orders.index', 'admin.settings.payments', 'admin.settings.tracking', 'admin.settings.ai', 'admin.reviews.index', 'admin.content.pages'] as $name) {
        $this->get(route($name))->assertRedirect();
    }
});
