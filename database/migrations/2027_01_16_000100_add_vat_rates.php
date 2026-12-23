<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** VAT inside the prices (App\Domain\Finance\Vat), in hundredths of a percent, copied to each order. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->unsignedSmallInteger('vat_rate')->nullable()); // null: the shop's rate
        Schema::table('order_items', fn (Blueprint $table) => $table->unsignedSmallInteger('vat_rate')->nullable());
        Schema::table('orders', fn (Blueprint $table) => $table->unsignedSmallInteger('charges_vat_rate')->nullable());
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('charges_vat_rate'));
        Schema::table('order_items', fn (Blueprint $table) => $table->dropColumn('vat_rate'));
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('vat_rate'));
    }
};
