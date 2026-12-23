<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Branches and warehouses (App\Domain\Branches). The stock on a product or variation stays the main branch's stock,
 * which is what the website sells. Every other branch has its own numbers in branch_stock. In all other tables an
 * empty branch_id means the main branch; for a staff member it means "all branches".
 */
return new class extends Migration
{
    private const TABLES = ['orders', 'counter_drawers', 'stock_counts', 'inventory_movements', 'users'];

    public function up(): void
    {
        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            $table->string('address', 255)->nullable();
            $table->string('phone', 20)->nullable();
            $table->boolean('is_main')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        DB::table('branches')->insert(['name' => 'Main branch', 'is_main' => true, 'created_at' => now(), 'updated_at' => now()]);

        Schema::create('branch_stock', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained()->cascadeOnDelete();
            $table->integer('stock')->default(0);
            $table->timestamps();

            $table->index(['branch_id', 'product_id', 'product_variant_id']);
        });

        Schema::create('stock_transfers', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->unique();            // TR-00001
            $table->foreignId('from_branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('to_branch_id')->constrained('branches')->restrictOnDelete();
            $table->string('note', 255)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('stock_transfer_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_transfer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 400);                       // as it was then
            $table->unsignedInteger('quantity');
        });

        foreach (self::TABLES as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->foreignId('branch_id')->nullable()->constrained()->restrictOnDelete());
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropConstrainedForeignId('branch_id'));
        }
        Schema::dropIfExists('stock_transfer_items');
        Schema::dropIfExists('stock_transfers');
        Schema::dropIfExists('branch_stock');
        Schema::dropIfExists('branches');
    }
};
