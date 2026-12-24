<?php

use App\Domain\Access\Role;
use App\Domain\Updates\Updater;
use App\Domain\Updates\UpdateState;
use App\Domain\Updates\Version;
use App\Livewire\Admin\System\Updates;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function () {
    $this->stateFile = sys_get_temp_dir().'/hs-state-'.uniqid().'.json';
    app()->instance(UpdateState::class, new UpdateState($this->stateFile));
});

afterEach(fn () => @unlink($this->stateFile));

it('shows the installed version, a newer release and why this copy cannot update itself', function () {
    // A folder with .git stands for a developer copy, also when these tests run from a copy without it.
    $root = sys_get_temp_dir().'/hs-git-'.uniqid();
    mkdir($root.'/.git', 0755, true);
    app()->when(Updater::class)->needs('$root')->give($root);

    Http::fake(['api.github.com/*' => Http::response([
        'tag_name' => 'v99.0.0', 'body' => "## New\n- Faster pages <script>alert(1)</script>", 'assets' => [
            ['name' => 'ecom-99.0.0.zip', 'browser_download_url' => 'https://dl/zip', 'url' => 'x'],
            ['name' => 'ecom-99.0.0.zip.sha256', 'browser_download_url' => 'https://dl/sum', 'url' => 'y'],
        ],
    ])]);

    Livewire::actingAs(staff(Role::SuperAdmin))->test(Updates::class)
        ->assertSee('E-Commerce Kit '.Version::current())
        ->call('checkNow')
        ->assertSee('Version 99.0.0 is available')
        ->assertSee('Faster pages')
        ->assertDontSee('<script>alert(1)</script>', false)
        ->assertSee('installed with git');

    rmdir($root.'/.git');
    rmdir($root);
});

it('turns automatic small updates off and on', function () {
    Livewire::actingAs(staff(Role::SuperAdmin))->test(Updates::class)->call('toggleAuto');
    expect(app(UpdateState::class)->get()['auto'])->toBeFalse();
});

it('is only for staff allowed to install updates', function () {
    Livewire::actingAs(staff(Role::Admin))->test(Updates::class)->assertForbidden();
});

it('reports update progress publicly with status words only', function () {
    app(UpdateState::class)->put(['status' => 'installing', 'message' => 'Installing new files…', 'log' => ['secret detail']]);

    // Only the status word and its fixed sentence: not the real message, the log or the version.
    $this->getJson('/.well-known/ecom/update')->assertOk()
        ->assertExactJson(['status' => 'installing', 'message' => UpdateState::PUBLIC_MESSAGES['installing']])
        ->assertDontSee('Installing new files')
        ->assertDontSee('secret detail')
        ->assertDontSee(Version::current());
});

it('never shows the public why an update failed', function () {
    app(UpdateState::class)->put([
        'status' => 'failed', 'failed_version' => '9.9.9',
        'message' => 'SQLSTATE[HY000] [1045] Access denied for user shop_user: could not write /home/owner/public_html/app/Thing.php',
    ]);

    $this->getJson('/.well-known/ecom/update')->assertOk()
        ->assertExactJson(['status' => 'failed', 'message' => UpdateState::PUBLIC_MESSAGES['failed']])
        ->assertDontSee('SQLSTATE')
        ->assertDontSee('public_html')
        ->assertDontSee('9.9.9');
});

it('never passes on an unknown status word from the state file', function () {
    app(UpdateState::class)->put(['status' => '<b>/etc/passwd</b>']);

    $this->getJson('/.well-known/ecom/update')->assertOk()
        ->assertExactJson(['status' => 'idle', 'message' => UpdateState::PUBLIC_MESSAGES['idle']]);
});

it('still shows signed-in staff the real reason an update failed', function () {
    app(UpdateState::class)->put(['status' => 'failed', 'message' => 'The downloaded file is damaged (checksum does not match). Nothing was changed.']);

    Livewire::actingAs(staff(Role::SuperAdmin))->test(Updates::class)
        ->assertSee('The last update did not finish')
        ->assertSee('checksum does not match');
});

it('saves automatic updates with the save button', function () {
    Livewire::actingAs(staff(Role::SuperAdmin))->test(Updates::class)
        ->assertSet('auto', true)->set('auto', false)->call('save')->assertHasNoErrors();

    expect(app(UpdateState::class)->get()['auto'])->toBeFalse();
});

it('keeps the updates save button for update managers only', function () {
    Livewire::actingAs(staff(Role::Sales))->test(Updates::class)->assertForbidden();
});
