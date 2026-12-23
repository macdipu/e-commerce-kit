<?php

use App\Domain\Access\AccessManager;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * What the shop spends besides goods and couriers (App\Domain\Finance), for the Profit page. The two new
 * permissions go to the admin roles only: profit is the owner's business until they decide otherwise.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20);                        // Expense::KINDS
            $table->unsignedBigInteger('amount');              // poisha
            $table->date('spent_on');
            $table->string('note', 255)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['spent_on', 'kind']);
        });

        app(AccessManager::class)->syncCatalogue();
        Role::query()->whereIn('name', ['super-admin', 'admin'])->with('permissions')->get()
            ->each(fn (Role $role) => $role->givePermissionTo('profit.view', 'expenses.manage'));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('expenses');
    }
};
