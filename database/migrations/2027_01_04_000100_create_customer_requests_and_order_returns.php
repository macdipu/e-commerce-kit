<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a customer asks for after ordering (cancel, return, exchange), and the goods of a sent order that came back,
 * item by item (App\Domain\Returns). Goods brought back to the counter stay in counter_returns.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('type', 12);                       // cancel | return | exchange
            $table->string('status', 12)->default('waiting'); // waiting | approved | refused | done | withdrawn
            $table->string('reason', 60);                     // one of CustomerRequests::REASONS
            $table->string('details', 1000)->nullable();
            $table->json('photos')->nullable();               // [{thumb, large}]
            $table->string('reply', 500)->nullable();         // the shop's answer, shown to the customer
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });

        Schema::create('customer_request_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_item_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('quantity');
        });

        Schema::create('order_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_request_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('refund_id')->nullable()->constrained('refunds')->nullOnDelete();
            $table->boolean('is_exchange')->default(false);   // the customer gets other goods: the sale stays
            $table->unsignedBigInteger('amount')->default(0); // poisha given back by hand; refund_id null = no payment record to take it from
            $table->string('note', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('order_return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_return_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_item_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('quantity');              // all units that came back
            $table->unsignedInteger('damaged')->default(0);   // of those, not put back into stock
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_return_items');
        Schema::dropIfExists('order_returns');
        Schema::dropIfExists('customer_request_items');
        Schema::dropIfExists('customer_requests');
    }
};
