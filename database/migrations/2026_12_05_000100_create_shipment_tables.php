<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Courier shipments (consignments) and their tracking events. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('courier', 30);
            $table->string('consignment_id', 64)->nullable();
            $table->string('tracking_code', 64)->nullable();
            $table->string('status', 24)->default('pending');        // internal ShipmentStatus
            $table->string('raw_status', 64)->nullable();            // courier's own status text
            $table->unsignedBigInteger('cod_amount')->default(0);    // poisha
            $table->unsignedBigInteger('courier_fee')->nullable();   // poisha, if the courier returns it
            $table->boolean('is_active')->default(true);             // false after cancel / re-book
            $table->json('response')->nullable();                    // booking response (no secrets)
            $table->foreignId('booked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('booked_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();

            $table->unique(['courier', 'consignment_id']);
            $table->index(['is_active', 'status', 'last_synced_at']);
            $table->index('order_id');
        });

        Schema::create('shipment_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shipment_id')->constrained()->cascadeOnDelete();
            $table->string('status', 24);
            $table->string('raw_status', 64)->nullable();
            $table->string('message', 255)->nullable();
            $table->string('source', 12);                             // booking | webhook | poll | manual
            $table->string('fingerprint', 64);                        // replay/duplicate protection
            $table->timestamp('occurred_at');
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['shipment_id', 'fingerprint']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipment_events');
        Schema::dropIfExists('shipments');
    }
};
