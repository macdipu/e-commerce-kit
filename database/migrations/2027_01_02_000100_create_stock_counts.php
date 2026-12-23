<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Counting the stock by hand (App\Domain\Catalog\Services\StockCounting): a count sheet, what was found on the
 * shelf, and the differences that were put right. Uses the existing "Adjust stock" permission.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_counts', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();                        // SC-00001
            $table->string('scope', 160);                                  // "All products", a category's name, "Scanned products"
            $table->string('status', 20)->default('open');                 // open, applied, cancelled
            $table->string('note', 255)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->index('status');
        });

        Schema::create('stock_count_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_count_id')->constrained('stock_counts')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->unsignedBigInteger('product_variant_id')->nullable();  // no foreign key: a removed variation must not turn into its product
            $table->string('name', 255);                                   // kept when the product is removed later
            $table->string('variant_title', 255)->nullable();
            $table->string('sku', 100)->nullable();
            $table->unsignedInteger('counted')->nullable();                // null = not counted yet
            $table->integer('expected')->nullable();                       // stock in the system at the moment it was counted
            $table->unsignedBigInteger('movement_mark')->nullable();       // newest stock movement at that moment
            $table->unsignedBigInteger('unit_cost')->nullable();           // poisha, at that moment
            $table->integer('applied_change')->nullable();                 // what was added to or taken off the stock
            $table->foreignId('counted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('counted_at')->nullable();
            $table->timestamps();

            $table->index(['stock_count_id', 'product_id', 'product_variant_id'], 'stock_count_items_line_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_count_items');
        Schema::dropIfExists('stock_counts');
    }
};
