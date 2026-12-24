<?php

use App\Domain\Access\Role;
use App\Domain\Settings\Models\Setting;
use App\Domain\Settings\SettingsRepository;
use App\Domain\Settings\SiteSettings;
use App\Livewire\Admin\Settings\Email;
use App\Livewire\Admin\Settings\Website;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

it('normalises shop addresses', function () {
    expect(SiteSettings::normaliseUrl('MyShop.com/'))->toBe('https://myshop.com')
        ->and(SiteSettings::normaliseUrl('http://1.2.3.4'))->toBe('http://1.2.3.4')
        ->and(SiteSettings::normaliseUrl('https://shop.com.bd/store'))->toBe('https://shop.com.bd/store')
        ->and(SiteSettings::normaliseUrl('not a domain'))->toBeNull()
        ->and(SiteSettings::normaliseUrl('https://x.com/?a=1'))->toBeNull();
});

it('answers the domain check with this installation id only', function () {
    $this->getJson('/.well-known/ecom')->assertOk()->assertExactJson(['app' => 'ecom', 'id' => SiteSettings::installationId()]);
});

it('refuses an address that does not reach this shop unless told to save anyway', function () {
    Http::fake(['https://myshop.com/*' => Http::response(['app' => 'ecom', 'id' => 'someone-else'])]);

    Livewire::actingAs(staff(Role::SuperAdmin))->test(Website::class)
        ->set('url', 'myshop.com')->call('save')->assertHasErrors('url')
        ->set('force', true)->call('save')->assertHasNoErrors();

    expect(app(SettingsRepository::class)->get('site.url'))->toBe('https://myshop.com');
});

it('saves an address that reaches this shop and applies it at startup', function () {
    Http::fake(['https://myshop.com/*' => Http::response(['app' => 'ecom', 'id' => SiteSettings::installationId()])]);

    Livewire::actingAs(staff(Role::SuperAdmin))->test(Website::class)
        ->set('url', 'https://myshop.com')->set('locale', 'bn')->call('save')->assertHasNoErrors();

    SiteSettings::apply(app());
    expect(config('app.url'))->toBe('https://myshop.com')->and(config('app.locale'))->toBe('bn');
});

it('moves the admin panel to a new address', function () {
    Livewire::actingAs(staff(Role::SuperAdmin))->test(Website::class)
        ->set('adminPath', 'office-77')->call('save')->assertHasNoErrors()->assertRedirect('/office-77/settings/website');

    SiteSettings::apply(app());
    expect(config('ecom.admin_path'))->toBe('office-77')->and(config('fortify.prefix'))->toBe('office-77');
});

it('rejects admin addresses the shop already uses', function (string $path) {
    Livewire::actingAs(staff(Role::SuperAdmin))->test(Website::class)
        ->set('adminPath', $path)->call('save')->assertHasErrors('adminPath');
})->with(['cart', 'products', 'ab', 'Has Space', '../x']);

it('needs the settings permission', function () {
    Livewire::actingAs(staff(Role::Sales))->test(Website::class)->assertForbidden();
    Livewire::actingAs(staff(Role::Sales))->test(Email::class)->assertForbidden();
});

it('saves SMTP settings with an encrypted password and uses them', function () {
    Livewire::actingAs(staff(Role::SuperAdmin))->test(Email::class)
        ->set('mailer', 'smtp')->set('host', 'smtp.example.com')->set('port', '465')->set('encryption', 'ssl')
        ->set('username', 'shop')->set('password', 'secret-pass')->set('fromAddress', 'hello@example.com')
        ->call('save')->assertHasNoErrors()->assertSet('password', '');

    $row = Setting::query()->where('group', 'mail')->where('key', 'like', 'accounts_%_password')->first();
    expect($row->is_secret)->toBeTrue()->and($row->value)->not->toContain('secret-pass');

    SiteSettings::apply(app());
    $mailer = 'mail.mailers.'.config('mail.default');
    expect(config('mail.default'))->toStartWith('account_')
        ->and(config($mailer.'.host'))->toBe('smtp.example.com')
        ->and(config($mailer.'.scheme'))->toBe('smtps')
        ->and(config($mailer.'.password'))->toBe('secret-pass')
        ->and(config('mail.from.address'))->toBe('hello@example.com');
});

it('keeps the saved SMTP password when the field is left empty', function () {
    settings()->set('mail.host', 'smtp.example.com');
    app(SettingsRepository::class)->set('mail.password', 'old-pass', secret: true);

    Livewire::actingAs(staff(Role::SuperAdmin))->test(Email::class)
        ->set('mailer', 'smtp')->set('host', 'smtp.example.com')->set('fromAddress', 'hello@example.com')
        ->call('save')->assertHasNoErrors();

    expect(app(SettingsRepository::class)->get('mail.password'))->toBe('old-pass');
});
