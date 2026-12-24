<?php

use App\Domain\Access\AccessManager;
use App\Domain\Access\Role;
use App\Domain\Messaging\AccountList;
use App\Models\User;
use App\Support\PublicHost;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(fn () => app(AccessManager::class)->syncCatalogue())
    ->in('Feature', '../addons/*', '../storage/app/addons/*');

/*
| Helpers
*/

/** Create an active staff user with the given built-in role (or no role). */
function staff(?Role $role = null, array $attributes = []): User
{
    $user = User::factory()->create($attributes);
    if ($role) {
        $user->assignRole($role->value);
    }

    return $user;
}

/** Admin URL helper for tests, e.g. adminUrl('employees'). */
function adminUrl(string $path = ''): string
{
    return admin_path($path);
}

/** Adds an SMS provider to the shop's list, like Settings → SMS does, and switches real sending on. Returns its id. */
function smsProvider(array $with = [], ?string $key = 'provider-key', ?string $secret = null): string
{
    $id = AccountList::sms()->put('', [
        'name' => 'Provider', 'url' => 'https://sms.example.com/send', 'method' => 'form', 'headers' => '', 'sender_id' => 'SHOP', 'success' => '"status":"success"',
        'fields' => "to = {phone88}\ntext = {message}\nkey = {api_key}\nfrom = {sender}", ...$with,
    ]);
    AccountList::sms()->setSecret($id, 'api_key', $key);
    AccountList::sms()->setSecret($id, 'api_secret', $secret);
    settings()->set('sms.driver', 'providers');
    // No real name lookups in tests.
    app()->instance(PublicHost::class, new class extends PublicHost
    {
        public function ip(string $host): ?string
        {
            return $host === 'internal.example.com' ? null : '93.184.215.14';
        }
    });

    return $id;
}
