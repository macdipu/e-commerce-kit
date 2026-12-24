<?php

use App\Domain\Access\Role;
use App\Domain\Settings\AppMode;
use App\Domain\Settings\Models\Setting;
use App\Domain\Settings\SettingsRepository;
use App\Livewire\Admin\Settings\Business;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

function repo(): SettingsRepository
{
    return app(SettingsRepository::class);
}

it('falls back to config defaults', function () {
    expect(repo()->get('business.currency'))->toBe('BDT')
        ->and(repo()->get('business.missing', 'x'))->toBe('x');
});

it('saves and reads values of any type', function () {
    repo()->set('business.name', 'Shonar Dokan সোনার দোকান');
    repo()->set('delivery.zones', ['inside' => 7000, 'outside' => 13000]);

    // A fresh repository instance must read from the database/cache.
    $fresh = new SettingsRepository;
    expect($fresh->get('business.name'))->toBe('Shonar Dokan সোনার দোকান')
        ->and($fresh->get('delivery.zones'))->toBe(['inside' => 7000, 'outside' => 13000]);
});

it('encrypts secrets at rest', function () {
    repo()->set('payments.bkash_app_secret', 'super-secret-value', secret: true);

    $raw = Setting::query()->where('key', 'bkash_app_secret')->value('value');
    expect($raw)->not->toContain('super-secret-value')
        ->and(repo()->get('payments.bkash_app_secret'))->toBe('super-secret-value');
});

it('returns null instead of crashing when a secret cannot be decrypted', function () {
    Setting::query()->create(['group' => 'payments', 'key' => 'broken', 'value' => 'not-encrypted', 'is_secret' => true]);
    repo()->flush();

    expect(repo()->get('payments.broken'))->toBeNull();
});

it('lets environment overrides win over saved values', function () {
    repo()->set('business.name', 'From panel');
    config(['ecom.overrides' => ['business.name' => 'From env']]);

    expect(repo()->get('business.name'))->toBe('From env')
        ->and(repo()->isOverriddenByEnv('business.name'))->toBeTrue();
});

it('rejects malformed keys', function () {
    repo()->set('nodot', 'x');
})->throws(InvalidArgumentException::class);

it('saves business settings from the admin panel', function () {
    Livewire::actingAs(staff(Role::Admin))
        ->test(Business::class)
        ->set('form.name', 'Shapla Store')
        ->set('form.phone', '01812345678')
        ->set('form.primary_color', '#1d4ed8')
        ->call('save')
        ->assertHasNoErrors();

    expect(repo()->get('business.name'))->toBe('Shapla Store')
        ->and(repo()->get('business.primary_color'))->toBe('#1d4ed8');
    $this->assertDatabaseHas('audit_logs', ['action' => 'settings.business_updated']);
});

it('validates business settings', function () {
    Livewire::actingAs(staff(Role::Admin))
        ->test(Business::class)
        ->set('form.name', '')
        ->set('form.phone', 'abc')
        ->set('form.primary_color', 'red;}body{display:none')
        ->set('form.facebook_url', 'javascript:alert(1)')
        ->call('save')
        ->assertHasErrors(['form.name', 'form.phone', 'form.primary_color', 'form.facebook_url']);
});

it('stores an uploaded logo under a random name', function () {
    Storage::fake('public');

    Livewire::actingAs(staff(Role::Admin))
        ->test(Business::class)
        ->set('form.phone', '01711111111')
        ->set('logo', UploadedFile::fake()->image('../../evil.png', 400, 120))
        ->call('save')
        ->assertHasNoErrors();

    $path = repo()->get('business.logo_path');
    // Re-encoded to WebP under a random name (never the uploaded name or type).
    expect($path)->toStartWith('branding/')->toEndWith('-logo.webp')->not->toContain('evil');
    Storage::disk('public')->assertExists($path);
});

it('rejects svg and non-image uploads', function (UploadedFile $file) {
    Storage::fake('public');

    Livewire::actingAs(staff(Role::Admin))
        ->test(Business::class)
        ->set('logo', $file)
        ->assertHasErrors('logo') // refused as soon as it is chosen (only photos are ever accepted)
        ->call('save');

    expect(repo()->get('business.logo_path'))->toBeNull();
    expect(Storage::disk('public')->allFiles('branding'))->toBe([]);
})->with([
    'svg' => fn () => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
    'php' => fn () => UploadedFile::fake()->createWithContent('logo.php', '<?php echo 1;'),
]);

it('forbids business settings without permission', function () {
    Livewire::actingAs(staff(Role::Sales))->test(Business::class)->assertForbidden();
});

it('refuses demo data in production mode', function () {
    config(['ecom.mode' => 'production']);

    expect(AppMode::isProduction())->toBeTrue();
    (new DemoSeeder)->run();
})->throws(RuntimeException::class, 'only allowed in demo mode');

it('forgets settings remembered from before the database was rebuilt when seeding', function () {
    config(['ecom.mode' => 'demo']);
    repo()->set('business.tagline', 'Old tagline');
    expect(repo()->get('business.tagline'))->toBe('Old tagline'); // now remembered in memory
    Setting::query()->delete(); // what migrate:fresh does

    $this->seed(DatabaseSeeder::class);

    expect(repo()->get('business.tagline'))->toBe('Fresh, trusted products delivered across Bangladesh')
        ->and(repo()->get('business.phone'))->toBe('01700000000');
});

it('shows the licence credit and the source code link on the storefront', function () {
    $this->get('/')->assertOk()->assertSee('E-Commerce Kit')->assertSee('HelloSquare')->assertSee('Jahid Ibna Sinha')
        ->assertSee(config('ecom.attribution.source'));
});

it('supports multiple currencies and rejects unsupported currency codes', function () {
    settings()->set('business.currency', 'EUR');
    settings()->set('business.currency_symbol', '€');

    $page = Livewire::actingAs(staff(Role::SuperAdmin))->test(Business::class)
        ->assertSet('form.currency', 'EUR')->assertSet('form.currency_symbol', '€')->assertSee('US Dollar');
    $page->set('form.currency', 'XYZ')->set('form.phone', '+1 555 123 4567')->call('save')->assertHasErrors('form.currency');
    $page->set('form.phone', '02-48112233'); // the shop's own number may be a landline
    $page->set('form.currency', 'USD')->call('save')->assertHasNoErrors();

    expect(settings('business.currency'))->toBe('USD');
});
