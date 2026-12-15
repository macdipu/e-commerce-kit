<?php

use App\Domain\Access\AccessManager;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * New "Export (CSV)" permissions: existing shops give them to every role that
 * can already manage business settings (owners/admins). Other roles get them
 * from Roles & permissions when the owner decides; exports contain phone numbers.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(AccessManager::class)->syncCatalogue();
        Role::query()->whereHas('permissions', fn ($q) => $q->where('name', 'settings.manage'))->with('permissions')->get()
            ->each(fn (Role $role) => $role->givePermissionTo(['orders.export', 'products.export', 'customers.export', 'marketing.export', 'audit-log.export']));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // The permissions stay; removing them is done in Roles & permissions.
    }
};
