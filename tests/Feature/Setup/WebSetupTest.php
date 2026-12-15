<?php

use App\Domain\Setup\EnvFile;
use App\Domain\Setup\WebInstaller;
use App\Livewire\Setup\Wizard;
use Livewire\Livewire;
use Mockery\MockInterface;

beforeEach(function () {
    @unlink(storage_path('app/setup-key.txt'));
    @unlink(storage_path('app/setup-owner.json'));
});
afterEach(function () {
    @unlink(storage_path('app/setup-key.txt'));
    @unlink(storage_path('app/setup-owner.json'));
});

function setupKey(string $key = 'ABCDE12345'): string
{
    file_put_contents(storage_path('app/setup-key.txt'), $key."\n");

    return $key;
}

function fakeInstaller(bool $ready = true, ?string $dbProblem = null): MockInterface
{
    $m = Mockery::mock(WebInstaller::class);
    $m->shouldReceive('requirements')->andReturn([['label' => 'PHP 8.3 or newer', 'ok' => $ready, 'help' => 'Pick 8.3']]);
    $m->shouldReceive('requirementsMet')->andReturn($ready);
    $m->shouldReceive('testConnection')->andReturn($dbProblem);
    app()->instance(WebInstaller::class, $m);

    return $m;
}

it('writes .env values that Laravel reads back exactly', function () {
    $path = tempnam(sys_get_temp_dir(), 'env');
    file_put_contents($path, "APP_NAME=Shop\nDB_PASSWORD=old\n");
    $env = new EnvFile($path);
    $env->set(['DB_PASSWORD' => 'it\'s $"q\\', 'DB_USERNAME' => 'pa ss', 'APP_NAME' => null, 'QUEUE_VIA_CRON' => true]);

    $parsed = Dotenv\Dotenv::parse(file_get_contents($path));
    expect($parsed['DB_PASSWORD'])->toBe('it\'s $"q\\')
        ->and($parsed['DB_USERNAME'])->toBe('pa ss')
        ->and($parsed['QUEUE_VIA_CRON'])->toBe('true')
        ->and($parsed)->not->toHaveKey('APP_NAME')
        ->and($env->get('DB_PASSWORD'))->toBe('it\'s $"q\\');

    expect(fn () => $env->set(['bad key' => 'x']))->toThrow(RuntimeException::class);
    @unlink($path);
});

it('sends every page to the setup while setup mode is on', function () {
    config(['hellosquare.setup' => true]);
    fakeInstaller();

    $this->get('/')->assertRedirect('/setup');
    $this->get(adminUrl())->assertRedirect('/setup');
    $this->post('/cart/quick-add')->assertStatus(503);
    $this->get('/setup')->assertOk()->assertSee('Is this hosting ready?')->assertSee('Powered by HelloSquare');
    $this->get('/setup')->assertSee('class="hs"', false)->assertSee('Switch light or dark theme')->assertSee("localStorage.getItem('hs-theme')", false);
});

it('hides the setup once the shop is installed', function () {
    $this->get('/setup')->assertNotFound();
    $this->get('/')->assertOk();
});

it('walks the owner from hosting check to install', function () {
    config(['hellosquare.setup' => true]);
    $m = fakeInstaller();
    $m->shouldReceive('install')->once()->withArgs(function (array $db, array $owner) {
        return $db['database'] === 'cp_shop' && $db['username'] === 'cp_user' && $owner['shop'] === 'Rupa Store'
            && $owner['email'] === 'owner@example.com' && $owner['password'] === 'Strongpass123';
    })->andReturn(['admin_url' => 'https://shop.test/office-abc', 'cron' => '* * * * * cd /x && php artisan schedule:run', 'storage_linked' => true]);

    Livewire::test(Wizard::class)->set('setupKey', setupKey())
        ->call('next')->assertSet('step', 'database')
        ->set('db.database', 'cp_shop')->set('db.username', 'cp_user')->set('db.password', 'secret')
        ->call('checkDatabase')->assertHasNoErrors()->assertSet('step', 'shop')
        ->set('url', 'https://shop.test')->set('shop', 'Rupa Store')->set('name', 'Rupa')
        ->set('email', 'owner@example.com')->set('password', 'Strongpass123')->set('password_confirmation', 'Strongpass123')
        ->call('install')->assertHasNoErrors()->assertSet('step', 'done')
        ->assertSee('https://shop.test/office-abc')->assertSee('schedule:run')
        ->assertSet('password', '')->assertSet('db.password', '');
});

it('stays on the hosting check until it passes', function () {
    config(['hellosquare.setup' => true]);
    fakeInstaller(ready: false);

    Livewire::test(Wizard::class)->set('setupKey', setupKey())
        ->assertSee('Pick 8.3')->assertSee('Check again')
        ->call('next')->assertSet('step', 'requirements');
});

it('explains database problems in plain words', function () {
    config(['hellosquare.setup' => true]);
    fakeInstaller(dbProblem: 'The database user name or password is not correct.');

    Livewire::test(Wizard::class)->set('setupKey', setupKey())->call('next')
        ->set('db.database', 'x')->set('db.username', 'y')
        ->call('checkDatabase')->assertHasErrors('db.host')->assertSet('step', 'database')
        ->assertSee('password is not correct');
});

it('refuses a weak owner password', function () {
    config(['hellosquare.setup' => true]);
    $m = fakeInstaller();
    $m->shouldNotReceive('install');

    Livewire::test(Wizard::class)->set('setupKey', setupKey())->call('next')
        ->set('db.database', 'x')->set('db.username', 'y')->call('checkDatabase')
        ->set('shop', 'S')->set('name', 'N')->set('email', 'a@b.co')
        ->set('password', 'short')->set('password_confirmation', 'short')
        ->call('install')->assertHasErrors('password')->assertSet('step', 'shop');
});

it('needs the setup key in a second browser', function () {
    config(['hellosquare.setup' => true]);
    fakeInstaller();
    setupKey();
    // Someone else opened the setup first.
    file_put_contents(storage_path('app/setup-owner.json'), json_encode(['token' => hash('sha256', 'other'), 'until' => time() + 3600]));

    $c = Livewire::test(Wizard::class)->assertSee('Setup key needed');
    $c->call('next')->assertForbidden();

    Livewire::test(Wizard::class)->set('setupKey', 'abcde12345')->call('next')->assertSet('step', 'database');
});

it('lets the first browser in without a key', function () {
    config(['hellosquare.setup' => true]);
    fakeInstaller();
    setupKey();

    Livewire::test(Wizard::class)->assertDontSee('Setup key needed');
    $owner = json_decode(file_get_contents(storage_path('app/setup-owner.json')), true);
    expect($owner['until'])->toBeGreaterThan(time());
});

it('needs the setup key for a database on another server', function () {
    config(['hellosquare.setup' => true]);
    fakeInstaller();

    setupKey();
    file_put_contents(storage_path('app/setup-owner.json'), json_encode(['token' => hash('sha256', 'mine'), 'until' => time() + 3600]));

    $c = Livewire::withCookie(Wizard::OWNER_COOKIE, 'mine')->test(Wizard::class)->assertDontSee('Setup key needed')
        ->call('next')->assertSet('step', 'database')
        ->set('db.host', 'db.example.com')->set('db.database', 'x')->set('db.username', 'y')
        ->call('checkDatabase')->assertHasErrors('setupKey')->assertSet('step', 'database');

    $c->set('setupKey', 'ABCDE12345')->call('checkDatabase')->assertHasNoErrors()->assertSet('step', 'shop');
});

it('blocks setup actions after setup is finished', function () {
    config(['hellosquare.setup' => true]);
    fakeInstaller();
    $c = Livewire::test(Wizard::class)->set('setupKey', setupKey());
    config(['hellosquare.setup' => false]);
    $c->call('next')->assertNotFound();
});

it('gives the owner a cron line for this folder', function () {
    expect(WebInstaller::cronLine())->toContain('cd '.base_path())->toContain('artisan schedule:run')->toStartWith('* * * * *')
        ->and(WebInstaller::isLocalHost('LOCALHOST'))->toBeTrue()
        ->and(WebInstaller::isLocalHost('db.example.com'))->toBeFalse();
});

// ---- database details can never redirect the connection (";" starts a new setting in a connection string) ----

it('refuses database details that could point the shop at another server', function (string $field, string $value) {
    config(['hellosquare.setup' => true]);
    fakeInstaller();

    Livewire::test(Wizard::class)->set('setupKey', setupKey())->call('next')
        ->set('db.database', 'cp_shop')->set('db.username', 'cp_user')
        ->set($field, $value)
        ->call('checkDatabase')->assertHasErrors($field)->assertSet('step', 'database');
})->with([
    'another host hidden in the database name' => ['db.database', 'x;host=203.0.113.9;port=3307'],
    'a space in the database name' => ['db.database', 'shop name'],
    'another host hidden in the user name' => ['db.username', 'user;host=203.0.113.9'],
    'a port that is too high' => ['db.port', '70000'],
    'a port that is not a number' => ['db.port', '3306;host=203.0.113.9'],
    'a host with a semicolon' => ['db.host', 'localhost;dbname=other'],
]);

it('checks the database details again when installing', function () {
    config(['hellosquare.setup' => true]);
    $m = fakeInstaller();
    $m->shouldNotReceive('install');

    Livewire::test(Wizard::class)->set('setupKey', setupKey())->call('next')
        ->set('db.database', 'cp_shop')->set('db.username', 'cp_user')
        ->call('checkDatabase')->assertHasNoErrors()->assertSet('step', 'shop')
        // The browser changes the database name after it was checked.
        ->set('db.database', 'x;host=203.0.113.9;port=3307')
        ->set('url', 'https://shop.test')->set('shop', 'Rupa Store')->set('name', 'Rupa')
        ->set('email', 'owner@example.com')->set('password', 'Strongpass123')->set('password_confirmation', 'Strongpass123')
        ->call('install')->assertHasErrors('db.database')->assertSet('step', 'database');
});

it('needs the setup key when the database server is changed to another server before installing', function () {
    config(['hellosquare.setup' => true]);
    $m = fakeInstaller();
    $m->shouldNotReceive('install');
    setupKey();
    file_put_contents(storage_path('app/setup-owner.json'), json_encode(['token' => hash('sha256', 'mine'), 'until' => time() + 3600]));

    Livewire::withCookie(Wizard::OWNER_COOKIE, 'mine')->test(Wizard::class)
        ->call('next')
        ->set('db.database', 'cp_shop')->set('db.username', 'cp_user')
        ->call('checkDatabase')->assertHasNoErrors()->assertSet('step', 'shop')
        // Local database passed the check; now the browser swaps in a database on another server.
        ->set('db.host', 'db.example.com')
        ->set('url', 'https://shop.test')->set('shop', 'Rupa Store')->set('name', 'Rupa')
        ->set('email', 'owner@example.com')->set('password', 'Strongpass123')->set('password_confirmation', 'Strongpass123')
        ->call('install')->assertHasErrors('setupKey')->assertSet('step', 'database');
});

it('never connects or writes .env with unsafe database details, whoever calls the installer', function () {
    $path = tempnam(sys_get_temp_dir(), 'env');
    file_put_contents($path, "APP_NAME=Shop\n");
    $installer = new WebInstaller(new EnvFile($path));
    $good = ['host' => 'localhost', 'port' => '3306', 'database' => 'cp_shop-1$', 'username' => 'cp.user@host-1_$', 'password' => 'secret'];
    $bad = ['database' => 'x;host=203.0.113.9;port=3307'] + $good;
    $owner = ['url' => 'https://shop.test', 'shop' => 'Rupa Store', 'name' => 'Rupa', 'email' => 'owner@example.com', 'password' => 'Strongpass123'];

    expect(WebInstaller::unsafeDetail($good))->toBeNull()
        ->and(WebInstaller::unsafeDetail($bad))->toContain('database name')
        ->and(WebInstaller::unsafeDetail(['username' => 'u;host=203.0.113.9'] + $good))->toContain('user name')
        ->and(WebInstaller::unsafeDetail(['port' => '0'] + $good))->toContain('port')
        ->and(WebInstaller::unsafeDetail(['host' => 'db.example.com;dbname=x'] + $good))->toContain('server name')
        ->and(WebInstaller::unsafeDetail(['database' => "cp_shop\n"] + $good))->toContain('database name')
        ->and($installer->testConnection($bad))->toContain('database name');

    expect(fn () => $installer->install($bad, $owner))->toThrow(RuntimeException::class);
    expect(file_get_contents($path))->toBe("APP_NAME=Shop\n");
    @unlink($path);
});
