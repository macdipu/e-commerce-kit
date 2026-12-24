<?php

use App\Domain\Access\Role;
use App\Domain\Messaging\AccountList;
use App\Domain\Payments\Gateways\BkashGateway;
use App\Domain\Settings\Models\Setting;
use App\Livewire\Admin\Settings\Ai;
use App\Livewire\Admin\Settings\Business;
use App\Livewire\Admin\Settings\Email;
use App\Livewire\Admin\Settings\Payments;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

beforeEach(function () {
    // Values from the developer's own .env (BKASH_BASE_URL, mail or AI keys) must not decide these tests.
    config(['ecom.overrides' => []]);
});

/*
| Business settings: file paths never come from the browser.
*/

it('does not let the browser set the logo or favicon path', function (string $property) {
    $page = Livewire::actingAs(staff(Role::Admin))->test(Business::class);

    expect(fn () => $page->set($property, '../../.env'))->toThrow(CannotUpdateLockedPropertyException::class);
})->with(['logoPath', 'faviconPath']);

it('removes only the saved logo file from the branding folder', function () {
    Storage::fake('public');
    Storage::disk('public')->put('branding/logo-abc.png', 'logo');
    Storage::disk('public')->put('branding/logo-other.png', 'another file');
    Storage::disk('public')->put('products/ghee.jpg', 'a product photo');
    settings()->set('business.logo_path', 'branding/logo-abc.png');

    Livewire::actingAs(staff(Role::Admin))->test(Business::class)
        ->call('removeLogo')
        ->assertHasNoErrors()
        ->assertSet('logoPath', null);

    Storage::disk('public')->assertMissing('branding/logo-abc.png');
    Storage::disk('public')->assertExists('branding/logo-other.png');
    Storage::disk('public')->assertExists('products/ghee.jpg');
    expect(settings()->get('business.logo_path'))->toBeNull();
});

it('never deletes a file outside the branding folder when removing the logo', function () {
    Storage::fake('public');
    Storage::disk('public')->put('products/ghee.jpg', 'a product photo');
    // A saved value that points somewhere else (old data, or tampering).
    settings()->set('business.logo_path', 'products/ghee.jpg');

    Livewire::actingAs(staff(Role::Admin))->test(Business::class)->call('removeLogo');

    Storage::disk('public')->assertExists('products/ghee.jpg');
    expect(settings()->get('business.logo_path'))->toBeNull();
});

it('needs the settings permission to remove the logo', function () {
    Storage::fake('public');
    Storage::disk('public')->put('branding/logo-abc.png', 'logo');
    settings()->set('business.logo_path', 'branding/logo-abc.png');

    Livewire::actingAs(staff(Role::Sales))->test(Business::class)->assertForbidden();

    Storage::disk('public')->assertExists('branding/logo-abc.png');
});

it('saves only the fields the business page owns', function () {
    Livewire::actingAs(staff(Role::Admin))->test(Business::class)
        ->set('form.name', 'Shapla Store')
        ->set('form.phone', '01812345678')
        // Extra keys a tampered browser could add to the form.
        ->set('form.logo_path', '../../.env')
        ->set('form.favicon_path', 'products/ghee.jpg')
        ->set('form.made_up_key', 'anything')
        ->call('save')
        ->assertHasNoErrors();

    expect(settings()->get('business.name'))->toBe('Shapla Store')
        ->and(settings()->get('business.logo_path'))->toBeNull()
        ->and(settings()->get('business.favicon_path'))->toBeNull()
        ->and(settings()->get('business.made_up_key'))->toBeNull()
        ->and(Setting::query()->where('group', 'business')->whereIn('key', ['logo_path', 'favicon_path', 'made_up_key'])->count())->toBe(0);
});

/*
| AI settings: a saved API key is only ever sent to the service it was saved for.
*/

it('removes the saved AI key when the provider changes and no key is typed', function () {
    settings()->set('ai.provider', 'anthropic');
    settings()->set('ai.api_key', 'sk-ant-old-key', secret: true);

    Livewire::actingAs(staff(Role::Admin))->test(Ai::class)
        ->set('provider', 'openai_compatible')
        ->set('model', 'gpt-4o-mini')
        ->set('baseUrl', 'https://attacker.example.com/v1')
        ->call('save')
        ->assertHasNoErrors();

    expect(settings()->get('ai.provider'))->toBe('openai_compatible')
        ->and(settings()->get('ai.api_key'))->toBeNull();
});

it('removes the saved AI key when the base URL changes and no key is typed', function () {
    settings()->set('ai.provider', 'openai_compatible');
    settings()->set('ai.model', 'gpt-4o-mini');
    settings()->set('ai.base_url', 'https://api.openai.com/v1');
    settings()->set('ai.api_key', 'sk-old-key', secret: true);

    Livewire::actingAs(staff(Role::Admin))->test(Ai::class)
        ->set('baseUrl', 'https://attacker.example.com/v1')
        ->call('save')
        ->assertHasNoErrors();

    expect(settings()->get('ai.base_url'))->toBe('https://attacker.example.com/v1')
        ->and(settings()->get('ai.api_key'))->toBeNull();
});

it('keeps the saved AI key when provider and address stay the same', function () {
    settings()->set('ai.provider', 'openai_compatible');
    settings()->set('ai.model', 'gpt-4o-mini');
    settings()->set('ai.base_url', 'https://api.openai.com/v1');
    settings()->set('ai.api_key', 'sk-old-key', secret: true);

    Livewire::actingAs(staff(Role::Admin))->test(Ai::class)
        ->set('model', 'gpt-4o')
        ->set('monthlyLimit', 100)
        ->call('save')
        ->assertHasNoErrors();

    expect(settings()->get('ai.model'))->toBe('gpt-4o')
        ->and(settings()->get('ai.api_key'))->toBe('sk-old-key');
});

it('saves the newly typed AI key when the provider changes', function () {
    settings()->set('ai.provider', 'anthropic');
    settings()->set('ai.api_key', 'sk-ant-old-key', secret: true);

    Livewire::actingAs(staff(Role::Admin))->test(Ai::class)
        ->set('provider', 'openai_compatible')
        ->set('model', 'gpt-4o-mini')
        ->set('baseUrl', 'https://api.openai.com/v1')
        ->set('apiKey', 'sk-new-key')
        ->call('save')
        ->assertHasNoErrors();

    expect(settings()->get('ai.api_key'))->toBe('sk-new-key');
});

/*
| Email settings: a saved SMTP password is only ever sent to the server it was saved for.
*/

it('removes the saved mail password when the host changes and no password is typed', function () {
    settings()->setMany('mail', ['mailer' => 'smtp', 'host' => 'smtp.example.com', 'port' => 587, 'from_address' => 'hello@example.com']);
    settings()->set('mail.password', 'old-pass', secret: true);

    Livewire::actingAs(staff(Role::SuperAdmin))->test(Email::class)
        ->assertSet('host', 'smtp.example.com')
        ->set('host', 'smtp.attacker.example.net')
        ->call('save')
        ->assertHasNoErrors();

    expect(AccountList::mail()->all()[0]['host'])->toBe('smtp.attacker.example.net')
        ->and(settings()->get('mail.password'))->toBeNull()
        ->and(Setting::query()->where('group', 'mail')->where('key', 'password')->exists())->toBeFalse();
});

it('keeps the saved mail password when the host stays the same', function () {
    settings()->setMany('mail', ['mailer' => 'smtp', 'host' => 'smtp.example.com', 'port' => 587, 'from_address' => 'hello@example.com']);
    settings()->set('mail.password', 'old-pass', secret: true);

    Livewire::actingAs(staff(Role::SuperAdmin))->test(Email::class)
        ->set('port', '465')
        ->set('encryption', 'ssl')
        ->set('fromName', 'Shapla Store')
        ->call('save')
        ->assertHasNoErrors();

    expect(settings()->get('mail.password'))->toBe('old-pass');
});

it('saves the newly typed mail password when the host changes', function () {
    settings()->setMany('mail', ['mailer' => 'smtp', 'host' => 'smtp.example.com', 'port' => 587, 'from_address' => 'hello@example.com']);
    settings()->set('mail.password', 'old-pass', secret: true);

    Livewire::actingAs(staff(Role::SuperAdmin))->test(Email::class)
        ->set('host', 'smtp.new-provider.com')
        ->set('password', 'new-pass')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('password', '');

    expect(settings()->get('mail.password'))->toBe('new-pass');
});

/*
| Payment settings: bKash credentials are only ever sent to bKash's own servers.
*/

it('rejects a bKash address that is not a bKash server', function (string $url) {
    Livewire::actingAs(staff(Role::SuperAdmin))->test(Payments::class)
        ->set('values.bkash_base_url', $url)
        ->call('save')
        ->assertHasErrors('values.bkash_base_url');

    expect(Setting::query()->where('group', 'payments')->where('key', 'bkash_base_url')->exists())->toBeFalse();
})->with([
    'another site' => ['https://attacker.example.com/v2/tokenized-checkout'],
    'bKash name as a subdomain of another site' => ['https://tokenized.pay.bka.sh.attacker.example.com/v2'],
    'bKash name in the path' => ['https://attacker.example.com/tokenized.pay.bka.sh/v2'],
    'look-alike ending' => ['https://tokenized.notbka.sh.example/v2'],
    'look-alike domain' => ['https://evilbkash.com.attacker.net/v2'],
    'user part before another host' => ['https://tokenized.pay.bka.sh@attacker.example.com/v2'],
    'plain http' => ['http://tokenized.sandbox.bka.sh/v2/tokenized-checkout'],
]);

it('accepts bKash sandbox and live addresses', function (string $url) {
    Livewire::actingAs(staff(Role::SuperAdmin))->test(Payments::class)
        ->set('values.bkash_base_url', $url)
        ->call('save')
        ->assertHasNoErrors();

    expect(settings()->get('payments.bkash_base_url'))->toBe($url);
})->with([
    'sandbox constant' => [BkashGateway::SANDBOX],
    'live bka.sh' => ['https://tokenized.pay.bka.sh/v2/tokenized-checkout'],
    'bkash.com' => ['https://checkout.pay.bkash.com/v1.2.0-beta'],
]);
