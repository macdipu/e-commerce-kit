<?php

use App\Domain\Access\AccessManager;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Staff discount and "edited by staff" on orders, so the orders list can tag them:
 *  - staff_discount: the part of discount_amount a staff member gave by hand (poisha),
 *  - edited_by / edited_at: the last staff member who changed the order after it was placed.
 * New permission "Give staff discounts": existing roles that can create or edit orders get it.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Safe to run again if an earlier run stopped half-way (MariaDB cannot undo column changes).
        if (! Schema::hasColumn('orders', 'staff_discount')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->unsignedBigInteger('staff_discount')->default(0)->after('discount_amount');
                $table->foreignId('staff_discount_by')->nullable()->after('staff_discount')->constrained('users')->nullOnDelete();
                $table->foreignId('edited_by')->nullable()->after('created_by')->constrained('users')->nullOnDelete();
                $table->timestamp('edited_at')->nullable()->after('edited_by');
            });
        }

        app(AccessManager::class)->syncCatalogue();
        Role::query()->whereHas('permissions', fn ($q) => $q->whereIn('name', ['orders.create', 'orders.edit']))->with('permissions')->get()
            ->each(fn (Role $role) => $role->givePermissionTo('orders.discount'));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('staff_discount_by');
            $table->dropConstrainedForeignId('edited_by');
            $table->dropColumn(['staff_discount', 'edited_at']);
        });
        // The permission stays; removing it is done in Roles & permissions.
    }
};
