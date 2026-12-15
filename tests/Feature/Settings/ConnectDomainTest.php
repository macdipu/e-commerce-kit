<?php

use App\Domain\Access\Role;
use App\Domain\Settings\ServerHelper;
use App\Livewire\Admin\Settings\Website;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;

beforeEach(function () {
    File::deleteDirectory(ServerHelper::dir());
});
afterEach(function () {
    File::deleteDirectory(ServerHelper::dir());
});

function helperBeat(int $ago = 10, string $ip = '203.0.113.7'): void
{
    File::ensureDirectoryExists(ServerHelper::dir());
    File::put(ServerHelper::dir().'/helper.json', json_encode(['version' => 1, 'seen_at' => time() - $ago, 'https' => 'letsencrypt', 'ip' => $ip]));
}

it('reads only plain domain names', function () {
    expect(ServerHelper::domainFrom('https://www.MyShop.com/path?x=1'))->toBe('www.myshop.com')
        ->and(ServerHelper::domainFrom('myshop.com.bd:443'))->toBe('myshop.com.bd')
        ->and(ServerHelper::domainFrom('bad domain.com'))->toBeNull()
        ->and(ServerHelper::domainFrom('x.com;rm -rf /'))->toBeNull()
        ->and(ServerHelper::domainFrom('-bad.com'))->toBeNull()
        ->and(ServerHelper::domainFrom('localhost'))->toBeNull();
});

it('knows when the root helper is alive', function () {
    expect(ServerHelper::available())->toBeFalse();
    helperBeat(500);
    expect(ServerHelper::available())->toBeFalse();
    helperBeat();
    expect(ServerHelper::available())->toBeTrue()->and(ServerHelper::ip())->toBe('203.0.113.7');
});

it('hides "Connect your own domain" without the helper', function () {
    Livewire::actingAs(staff(Role::Admin))->test(Website::class)->assertDontSee('Connect your own domain');
});

it('asks the helper to connect a domain and moves to it when ready', function () {
    helperBeat();
    $c = Livewire::actingAs(staff(Role::Admin))->test(Website::class)
        ->assertSee('Connect your own domain')->assertSee('203.0.113.7')
        ->set('newDomain', 'https://MyShop.com/')->call('connect')
        ->assertHasNoErrors()->assertSet('connecting', true)->assertSet('newDomain', 'myshop.com');

    expect(json_decode(File::get(ServerHelper::dir().'/domain-request.json'), true)['domain'])->toBe('myshop.com');

    $c->call('poll')->assertSet('connecting', true); // helper has not answered yet

    File::put(ServerHelper::dir().'/domain-result.json', json_encode(['status' => 'ok', 'message' => 'https://myshop.com', 'domain' => 'myshop.com', 'finished_at' => time()]));
    $c->call('poll')->assertRedirect('https://myshop.com/'.config('hellosquare.admin_path').'/settings/website');

    expect(settings('site.url'))->toBe('https://myshop.com')
        ->and(File::exists(ServerHelper::dir().'/domain-result.json'))->toBeFalse();
});

it('shows the helper\'s problem in plain words', function () {
    helperBeat();
    $c = Livewire::actingAs(staff(Role::Admin))->test(Website::class)->set('newDomain', 'myshop.com')->call('connect');
    File::delete(ServerHelper::dir().'/domain-request.json');
    File::put(ServerHelper::dir().'/domain-result.json', json_encode(['status' => 'error', 'message' => 'myshop.com does not point to this server yet.', 'domain' => 'myshop.com']));

    $c->call('poll')->assertSet('connecting', false)->assertSee('does not point to this server yet');
    expect(settings('site.url'))->toBeNull();
});

it('refuses bad input and a second change while one is running', function () {
    helperBeat();
    $c = Livewire::actingAs(staff(Role::Admin))->test(Website::class);
    $c->set('newDomain', 'not a domain')->call('connect')->assertHasErrors('newDomain');
    ServerHelper::request('first.com');
    $c->set('newDomain', 'second.com')->call('connect')->assertHasErrors('newDomain');
});

it('keeps connecting domains to staff who manage settings', function () {
    helperBeat();
    $this->actingAs(staff(Role::Sales))->get(adminUrl('settings/website'))->assertForbidden();
});
