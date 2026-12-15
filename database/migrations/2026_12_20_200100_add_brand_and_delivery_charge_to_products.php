<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Product form redesign (2026-12-20):
 * - brand: optional brand name shown with the product.
 * - delivery_charge_mode: "default" (shop delivery areas), "free" (this product ships free)
 *   or "fixed" (same charge everywhere, in delivery_charge poisha). Applied on the server by
 *   DeliveryCalculator::chargeFor(), used by checkout, landing pages and admin orders.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('brand', 80)->nullable()->after('name');
            $table->string('delivery_charge_mode', 10)->default('default')->after('weight_grams');
            $table->unsignedBigInteger('delivery_charge')->nullable()->after('delivery_charge_mode');
        });
    }

    public function down(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn(['brand', 'delivery_charge_mode', 'delivery_charge']));
    }
};
