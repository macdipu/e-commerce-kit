<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Goods brought back to the counter (App\Domain\Counter\CounterReturns): which items of a counter sale, how much
 * money was given back and how, in which cashier's drawer. Part of a sale may come back, in several visits.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('counter_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained();
            $table->foreignId('counter_drawer_id')->constrained('counter_drawers');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('refund_id')->nullable()->constrained('refunds')->nullOnDelete();
            $table->string('method', 12);                     // how the money went back: a key of SellAtCounter::METHODS
            $table->unsignedBigInteger('amount');             // poisha given back
            $table->string('reason', 255);
            $table->timestamps();

            $table->index(['counter_drawer_id', 'method']);
        });

        Schema::create('counter_return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('counter_return_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_item_id')->constrained();
            $table->unsignedInteger('quantity');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('counter_return_items');
        Schema::dropIfExists('counter_returns');
    }
};
