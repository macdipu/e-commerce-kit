<?php

use App\Domain\Access\AccessManager;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * New permission "Check a phone number's courier delivery record": existing shops give it to
 * every role that can already manage customers (new shops get it from the default roles).
 */
return new class extends Migration
{
    public function up(): void
    {
        app(AccessManager::class)->syncCatalogue();
        Role::query()->whereHas('permissions', fn ($q) => $q->where('name', 'customers.manage'))->with('permissions')->get()
            ->each(fn (Role $role) => $role->givePermissionTo('customers.courier-check'));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // The permission stays; removing it is done in Roles & permissions.
    }
};
