<?php

use App\Domain\Access\Role;
use App\Domain\Access\SignedInDevices;
use App\Livewire\Admin\Profile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

function fakeSession(int $userId, string $id, string $ua, int $minutesAgo = 0): void
{
    DB::table('sessions')->insert([
        'id' => $id, 'user_id' => $userId, 'ip_address' => '103.12.4.'.random_int(1, 200),
        'user_agent' => $ua, 'payload' => base64_encode('x'), 'last_activity' => now()->subMinutes($minutesAgo)->timestamp,
    ]);
}

const UA_WINDOWS_CHROME = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36';
const UA_IPHONE_SAFARI = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1';

it('saves phone and language, and the admin uses the chosen language', function () {
    $user = staff(Role::Sales);

    Livewire::actingAs($user)->test(Profile::class)
        ->set('phone', '01811111111')
        ->set('locale', 'bn')
        ->call('saveProfile')
        ->assertHasNoErrors();

    expect($user->fresh()->phone)->toBe('01811111111')
        ->and($user->fresh()->locale)->toBe('bn');

    $this->actingAs($user->fresh())->get(adminUrl('profile'))->assertOk();
    expect(app()->getLocale())->toBe('bn');
});

it('refuses an unknown language', function () {
    Livewire::actingAs(staff(Role::Sales))->test(Profile::class)
        ->set('locale', 'xx')
        ->call('saveProfile')
        ->assertHasErrors('locale');
});

it('uploads and removes a profile photo', function () {
    Storage::fake('public');
    $user = staff(Role::Sales);

    Livewire::actingAs($user)->test(Profile::class)
        ->set('photo', UploadedFile::fake()->image('me.jpg', 300, 300))
        ->assertHasNoErrors();

    $path = $user->fresh()->avatar_path;
    expect($path)->toStartWith('avatars/');
    Storage::disk('public')->assertExists($path);
    expect($user->fresh()->avatar_url)->toContain($path);

    Livewire::actingAs($user->fresh())->test(Profile::class)->call('removePhoto');
    expect($user->fresh()->avatar_path)->toBeNull();
    Storage::disk('public')->assertMissing($path);
});

it('refuses a file that is not an image', function () {
    Storage::fake('public');
    $user = staff(Role::Sales);

    Livewire::actingAs($user)->test(Profile::class)
        ->set('photo', UploadedFile::fake()->create('evil.php', 10, 'application/x-php'))
        ->assertHasErrors('photo');

    expect($user->fresh()->avatar_path)->toBeNull();
});

it('names browsers from their user agent', function () {
    expect(SignedInDevices::deviceName(UA_WINDOWS_CHROME))->toBe('Chrome on Windows')
        ->and(SignedInDevices::deviceName(UA_IPHONE_SAFARI))->toBe('Safari on iPhone')
        ->and(SignedInDevices::deviceName(''))->toBe('Unknown browser');
});

it('lists signed-in devices without exposing session ids, and signs one out with the password', function () {
    config(['session.driver' => 'database']);
    $user = staff(Role::Sales);
    $other = staff(Role::Sales);
    fakeSession($user->id, 'session-of-the-iphone-aaaaaaaaaaaaaaaa', UA_IPHONE_SAFARI, 60 * 48);
    fakeSession($user->id, 'session-of-the-laptop-bbbbbbbbbbbbbbbb', UA_WINDOWS_CHROME, 10);
    fakeSession($other->id, 'someone-elses-session-cccccccccccccccc', UA_WINDOWS_CHROME);

    $c = Livewire::actingAs($user)->test(Profile::class)
        ->assertSee('Safari on iPhone')
        ->assertSee('Chrome on Windows')
        ->assertDontSee('session-of-the-iphone');

    $key = collect(app(SignedInDevices::class)->for($user, 'none'))->firstWhere('name', 'Safari on iPhone')['key'];
    $token = $user->fresh()->getRememberToken();

    $c->call('askSignOut', $key)->set('devicePassword', 'wrong')->call('signOutDevices')->assertHasErrors('devicePassword');
    expect(DB::table('sessions')->where('id', 'session-of-the-iphone-aaaaaaaaaaaaaaaa')->exists())->toBeTrue();

    $c->set('devicePassword', 'password')->call('signOutDevices')->assertHasNoErrors();
    expect(DB::table('sessions')->where('id', 'session-of-the-iphone-aaaaaaaaaaaaaaaa')->exists())->toBeFalse()
        ->and(DB::table('sessions')->where('id', 'session-of-the-laptop-bbbbbbbbbbbbbbbb')->exists())->toBeTrue()
        ->and($user->fresh()->getRememberToken())->not->toBe($token);
    $this->assertDatabaseHas('audit_logs', ['action' => 'profile.sessions_signed_out', 'user_id' => $user->id]);
});

it('cannot sign out another person\'s session', function () {
    config(['session.driver' => 'database']);
    $user = staff(Role::Sales);
    $other = staff(Role::Sales);
    fakeSession($other->id, 'someone-elses-session-cccccccccccccccc', UA_WINDOWS_CHROME);
    $key = app(SignedInDevices::class)->for($other, 'none')[0]['key'];

    Livewire::actingAs($user)->test(Profile::class)
        ->call('askSignOut', $key)->set('devicePassword', 'password')->call('signOutDevices');

    expect(DB::table('sessions')->where('id', 'someone-elses-session-cccccccccccccccc')->exists())->toBeTrue();
});

it('signs out every other device', function () {
    config(['session.driver' => 'database']);
    $user = staff(Role::Sales);
    fakeSession($user->id, 'session-one-dddddddddddddddddddddddddd', UA_IPHONE_SAFARI);
    fakeSession($user->id, 'session-two-eeeeeeeeeeeeeeeeeeeeeeeeee', UA_WINDOWS_CHROME);

    Livewire::actingAs($user)->test(Profile::class)
        ->call('askSignOut', 'others')->set('devicePassword', 'password')->call('signOutDevices')->assertHasNoErrors();

    expect(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0);
});
