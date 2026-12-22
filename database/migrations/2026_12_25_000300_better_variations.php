<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('size_charts', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            $table->json('columns');           // ["Size", "Chest (in)"]
            $table->json('rows');              // [["M", "38"], ["L", "40"]]
            $table->string('note', 500)->nullable();
            $table->timestamps();
        });

        // A product's own chart wins; without one the chart of its category is shown.
        foreach (['products', 'categories'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->foreignId('size_chart_id')->nullable()->constrained('size_charts')->nullOnDelete());
        }

        // Empty = the product's own alert level is used.
        Schema::table('product_variants', fn (Blueprint $table) => $table->unsignedInteger('low_stock_threshold')->nullable()->after('stock'));
        // "#e02424"; empty = guessed from the name ("Red") or a plain button.
        Schema::table('product_option_values', fn (Blueprint $table) => $table->string('colour', 7)->nullable()->after('value'));

        // The stock history stays readable after a variation is removed (its rows used to be deleted with it).
        Schema::table('inventory_movements', function (Blueprint $table) {
            $table->string('variant_title')->nullable()->after('product_variant_id');
            $table->dropForeign(['product_variant_id']);
            $table->foreign('product_variant_id')->references('id')->on('product_variants')->nullOnDelete();
        });
        DB::statement('UPDATE inventory_movements SET variant_title = (SELECT title FROM product_variants WHERE product_variants.id = inventory_movements.product_variant_id) WHERE product_variant_id IS NOT NULL');
    }

    public function down(): void
    {
        Schema::table('inventory_movements', function (Blueprint $table) {
            $table->dropForeign(['product_variant_id']);
            $table->foreign('product_variant_id')->references('id')->on('product_variants')->cascadeOnDelete();
            $table->dropColumn('variant_title');
        });
        Schema::table('product_option_values', fn (Blueprint $table) => $table->dropColumn('colour'));
        Schema::table('product_variants', fn (Blueprint $table) => $table->dropColumn('low_stock_threshold'));
        foreach (['categories', 'products'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropConstrainedForeignId('size_chart_id'));
        }
        Schema::dropIfExists('size_charts');
    }
};
