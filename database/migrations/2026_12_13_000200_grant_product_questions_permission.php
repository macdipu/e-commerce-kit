<?php

use App\Domain\Access\AccessManager;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * New permission "Answer product questions": existing shops give it to every role that can
 * already manage reviews (new shops get it from the default roles).
 */
return new class extends Migration
{
    public function up(): void
    {
        app(AccessManager::class)->syncCatalogue();
        Role::query()->whereHas('permissions', fn ($q) => $q->where('name', 'reviews.manage'))->with('permissions')->get()
            ->each(fn (Role $role) => $role->givePermissionTo('questions.manage'));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // The permission stays; removing it is done in Roles & permissions.
    }
};
