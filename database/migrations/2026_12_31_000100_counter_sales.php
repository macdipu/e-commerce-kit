<?php

use App\Domain\Access\AccessManager;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Counter sales (App\Domain\Counter): a walk-in buyer need not give a phone number, so an order may have
     * no customer. The new permission "Sell at the counter" goes to every role that can already create orders
     * (it shows only once the owner switches counter sales on).
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedBigInteger('customer_id')->nullable()->change();
        });

        app(AccessManager::class)->syncCatalogue();
        Role::query()->whereHas('permissions', fn ($q) => $q->where('name', 'orders.create'))->with('permissions')->get()
            ->each(fn (Role $role) => $role->givePermissionTo('counter.sell'));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Only possible while no counter sale without a customer exists.
        if (DB::table('orders')->whereNull('customer_id')->exists()) {
            throw new RuntimeException('Counter sales without a customer exist: they would need one before going back.');
        }
        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedBigInteger('customer_id')->nullable(false)->change();
        });
    }
};
