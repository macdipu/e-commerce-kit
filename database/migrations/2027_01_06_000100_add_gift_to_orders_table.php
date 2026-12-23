<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Gift wrap: asked for at checkout, with the price it had that day and a message for the person who gets it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->boolean('is_gift')->default(false)->after('delivery_charge');
            $table->unsignedBigInteger('gift_charge')->default(0)->after('is_gift'); // poisha, part of total
            $table->string('gift_message', 300)->nullable()->after('gift_charge');
        });
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn(['is_gift', 'gift_charge', 'gift_message']));
    }
};
