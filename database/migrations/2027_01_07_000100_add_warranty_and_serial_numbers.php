<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Warranty length per product (copied to the order line when sold) and the serial number of each unit sold. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->unsignedSmallInteger('warranty_months')->nullable();
            $table->boolean('has_serials')->default(false);
        });
        Schema::table('order_items', fn (Blueprint $table) => $table->unsignedSmallInteger('warranty_months')->nullable());
        Schema::create('serial_numbers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('serial', 80)->index();
            $table->timestamp('returned_at')->nullable(); // the unit came back; its number may be sold again
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['order_item_id', 'serial']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('serial_numbers');
        Schema::table('order_items', fn (Blueprint $table) => $table->dropColumn('warranty_months'));
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn(['warranty_months', 'has_serials']));
    }
};
