<?php

use App\Domain\Access\AccessManager;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Wholesale prices (App\Domain\Wholesale) and buying on account (App\Domain\Credit).
 * A customer buys on account only when they have a credit limit. What an order still owes is
 * total - owed_off - paid_amount; owed_off is what was taken off the bill, for goods that came back.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_groups', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            $table->unsignedInteger('discount_bp')->default(0); // off the normal price: 1000 = 10%
            $table->timestamps();
        });
        Schema::create('group_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('min_quantity')->default(1);
            $table->unsignedBigInteger('price');               // poisha
            $table->timestamps();

            $table->index(['customer_group_id', 'product_id']);
        });
        Schema::table('customers', function (Blueprint $table) {
            $table->foreignId('customer_group_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('credit_limit')->nullable(); // poisha; empty = may not buy on account
        });
        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedBigInteger('owed_off')->default(0);
            $table->index(['payment_method', 'customer_id']);
        });
        Schema::create('customer_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('amount');
            $table->string('method', 20);
            $table->string('reference', 100)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('undone_at')->nullable();
            $table->timestamps();
        });

        app(AccessManager::class)->syncCatalogue();
        Role::query()->where('name', 'admin')->first()?->givePermissionTo(['wholesale.manage', 'credit.manage']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_payments');
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['payment_method', 'customer_id']);
            $table->dropColumn('owed_off');
        });
        Schema::table('customers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('customer_group_id');
            $table->dropColumn('credit_limit');
        });
        Schema::dropIfExists('group_prices');
        Schema::dropIfExists('customer_groups');
    }
};
