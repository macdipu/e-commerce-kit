<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Facts the owner defines once ("Age", "Material", "RAM") and fills in per product.
        Schema::create('product_details', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60);
            $table->string('slug', 80)->unique();              // used in filter links
            $table->string('kind', 10);                        // choice | number | yesno | text
            $table->string('unit', 20)->nullable();            // numbers only, e.g. "GB"
            $table->boolean('is_filter')->default(true);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('product_detail_choices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_detail_id')->constrained()->cascadeOnDelete();
            $table->string('label', 80);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();

            $table->unique(['product_detail_id', 'label']);
        });

        // No rows = the detail is asked for in every category.
        Schema::create('category_product_detail', function (Blueprint $table) {
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_detail_id')->constrained()->cascadeOnDelete();
            $table->primary(['category_id', 'product_detail_id']);
        });

        Schema::create('product_detail_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_detail_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_detail_choice_id')->nullable()->constrained()->cascadeOnDelete();
            $table->decimal('number_value', 12, 3)->nullable(); // numbers; 1 / 0 for yes / no
            $table->string('text_value', 255)->nullable();
            $table->timestamps();

            $table->unique(['product_id', 'product_detail_id', 'product_detail_choice_id'], 'product_detail_value_unique');
            $table->index(['product_detail_choice_id', 'product_id'], 'product_detail_value_choice');
            $table->index(['product_detail_id', 'number_value', 'product_id'], 'product_detail_value_number');
        });

        // What the item cost the shop when it was sold, so profit can be worked out later (null = not known).
        Schema::table('order_items', function (Blueprint $table) {
            $table->unsignedBigInteger('cost_price')->nullable()->after('unit_price');
        });
    }

    public function down(): void
    {
        Schema::table('order_items', fn (Blueprint $table) => $table->dropColumn('cost_price'));
        Schema::dropIfExists('product_detail_values');
        Schema::dropIfExists('category_product_detail');
        Schema::dropIfExists('product_detail_choices');
        Schema::dropIfExists('product_details');
    }
};
