<?php

use App\Domain\Content\Models\Page;

/*
| Information pages: shop details are filled into the body, and the result is
| cleaned again so a detail placed inside a link cannot become a script link.
*/

it('does not turn a shop detail inside a link into a script link', function () {
    settings()->set('business.address', 'javascript:alert(1)');
    $page = Page::query()->create(['title' => 'Contact', 'slug' => 'contact-us', 'body' => '<p>Find us:</p><a href="{address}">x</a>', 'is_published' => true]);

    $html = $page->renderedBody();

    expect($html)->not->toContain('javascript:')
        ->and($html)->not->toContain('alert(1)')
        ->and($html)->toContain('Find us:')
        ->and($html)->toContain('x</a>');
});

it('blocks script links from every shop detail placeholder', function (string $placeholder, string $setting) {
    settings()->set($setting, 'JaVaScRiPt:alert(document.cookie)');
    $page = Page::query()->create(['title' => 'About', 'slug' => 'about-us', 'body' => '<a href="'.$placeholder.'">open</a>', 'is_published' => true]);

    expect(strtolower($page->renderedBody()))->not->toContain('javascript:');
})->with([
    'shop name' => ['{shop_name}', 'business.name'],
    'phone' => ['{phone}', 'business.phone'],
    'email' => ['{email}', 'business.email'],
    'address' => ['{address}', 'business.address'],
]);

it('still fills in normal shop details', function () {
    settings()->set('business.name', 'Shapla Store');
    settings()->set('business.phone', '01712345678');
    settings()->set('business.email', 'hello@example.com');
    settings()->set('business.address', 'House 5, Road 2, Dhaka');
    $page = Page::query()->create([
        'title' => 'About', 'slug' => 'about-us', 'is_published' => true,
        'body' => '<h2>About {shop_name}</h2><p>Call {phone} or write to <a href="mailto:{email}">{email}</a>. Visit: {address}</p>',
    ]);

    $html = $page->renderedBody();

    expect($html)->toContain('About Shapla Store')
        ->and($html)->toContain('Call 01712345678')
        ->and($html)->toContain('href="mailto:hello') // the cleaner writes "@" as &#64;
        ->and($html)->toContain('Visit: House 5, Road 2, Dhaka')
        ->and($html)->not->toContain('{shop_name}');
});

it('keeps HTML typed into a shop detail as plain text', function () {
    settings()->set('business.name', '<script>alert(1)</script>Shapla');
    $page = Page::query()->create(['title' => 'About', 'slug' => 'about-us', 'body' => '<p>Welcome to {shop_name}</p>', 'is_published' => true]);

    expect($page->renderedBody())->not->toContain('<script')
        ->toContain('Shapla');
});

it('returns an empty text for a page without a body', function () {
    $page = Page::query()->create(['title' => 'Empty', 'slug' => 'empty', 'body' => null, 'is_published' => true]);

    expect($page->renderedBody())->toBe('');
});

/*
| HSTS: sent on HTTPS only (it means nothing over plain HTTP).
*/

it('sends Strict-Transport-Security on an HTTPS request', function () {
    $response = $this->get('https://localhost/');

    $response->assertOk();
    expect($response->headers->get('Strict-Transport-Security'))->toContain('max-age=31536000');
});

it('does not send Strict-Transport-Security on plain HTTP', function () {
    $this->get('http://localhost/')->assertOk()->assertHeaderMissing('Strict-Transport-Security');
});

it('sends Strict-Transport-Security on the admin login page over HTTPS', function () {
    $response = $this->get('https://localhost'.adminUrl('login'));

    $response->assertOk();
    expect($response->headers->get('Strict-Transport-Security'))->toContain('max-age=31536000');
});
