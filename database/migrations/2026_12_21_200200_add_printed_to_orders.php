<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * When an order's invoice or sticker was last printed, and how many times,
 * so the order list can show which parcels still need printing.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('printed_at')->nullable()->after('cancelled_at');
            $table->unsignedSmallInteger('print_count')->default(0)->after('printed_at');
        });
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn(['printed_at', 'print_count']));
    }
};
