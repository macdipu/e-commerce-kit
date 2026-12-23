<?php

use App\Domain\Access\AccessManager;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * The kitchen screen and the shop's own delivery staff (App\Domain\Riders). rider_cash is a list of what each
 * person took from customers and handed in; what they hold is the difference. Rows are never changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('rider_id')->nullable()->constrained('users')->nullOnDelete();
        });
        Schema::create('rider_cash', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rider_id')->constrained('users')->restrictOnDelete();
            $table->string('kind', 10);                        // RiderCash::TAKEN | HANDED_IN
            $table->unsignedBigInteger('amount');              // poisha
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete(); // who recorded it
            $table->timestamps();

            $table->index(['rider_id', 'kind']);
        });

        app(AccessManager::class)->syncCatalogue();
        foreach (['admin' => ['kitchen.use', 'riders.manage'], 'manager' => ['kitchen.use', 'riders.manage'], 'sales' => ['kitchen.use']] as $name => $permissions) {
            Role::query()->where('name', $name)->first()?->givePermissionTo($permissions);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('rider_cash');
        Schema::table('orders', fn (Blueprint $table) => $table->dropConstrainedForeignId('rider_id'));
    }
};
