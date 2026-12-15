<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** "Frequently bought together" products the shop picks by hand for a product page. */
    public function up(): void
    {
        Schema::create('product_pairings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('paired_product_id')->constrained('products')->cascadeOnDelete();
            $table->unsignedTinyInteger('position')->default(0);
            $table->timestamps();

            $table->unique(['product_id', 'paired_product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_pairings');
    }
};
