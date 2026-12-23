<?php

use App\Domain\Access\AccessManager;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Buying stock (App\Domain\Purchasing): suppliers, purchases from them (ordered, then received in one go or in parts)
 * and money paid to them, so the shop sees what it owes. Receiving adds stock and updates the average cost price.
 * The new "Buy stock from suppliers" permission goes to every role that can already manage stock.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('phone', 20)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('note', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('name');
        });

        Schema::create('purchases', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();                        // PO-00001
            $table->foreignId('supplier_id')->constrained('suppliers');
            $table->string('status', 20)->default('ordered');              // ordered, partly_received, received, closed, cancelled
            $table->date('ordered_on');
            $table->date('expected_on')->nullable();
            $table->timestamp('received_at')->nullable();                  // last time goods came in
            $table->unsignedBigInteger('total')->default(0);               // poisha: everything ordered
            $table->unsignedBigInteger('received_value')->default(0);      // poisha: what came in, what is owed for
            $table->string('note', 255)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'ordered_on']);
        });

        Schema::create('purchase_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_id')->constrained('purchases')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->string('name', 255);                                   // kept when the product is removed later
            $table->string('variant_title', 255)->nullable();
            $table->string('sku', 100)->nullable();
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('received_quantity')->default(0);
            $table->unsignedBigInteger('unit_cost');                       // poisha per unit
            $table->timestamps();
        });

        Schema::create('supplier_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->constrained('suppliers');
            $table->foreignId('purchase_id')->nullable()->constrained('purchases')->nullOnDelete();
            $table->unsignedBigInteger('amount');                          // poisha
            $table->string('method', 20);                                  // cash, bank, bkash, nagad, other
            $table->date('paid_on');
            $table->string('reference', 100)->nullable();
            $table->string('note', 255)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['supplier_id', 'paid_on']);
        });

        app(AccessManager::class)->syncCatalogue();
        Role::query()->whereHas('permissions', fn ($q) => $q->where('name', 'inventory.manage'))->with('permissions')->get()
            ->each(fn (Role $role) => $role->givePermissionTo('purchases.manage'));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_payments');
        Schema::dropIfExists('purchase_items');
        Schema::dropIfExists('purchases');
        Schema::dropIfExists('suppliers');
    }
};
