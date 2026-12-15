<?php

use App\Domain\Access\AccessManager;
use App\Domain\Access\Role;
use App\Models\User;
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
