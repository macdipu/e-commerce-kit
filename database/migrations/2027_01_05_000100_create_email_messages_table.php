<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Every automatic e-mail to a customer, so none is sent twice and the daily limits can be counted. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('event', 40);
            $table->string('dedupe_key', 120)->unique();
            $table->string('address_hash', 64)->index(); // the address itself stays on the order only
            $table->string('status', 20); // sending | sent | failed
            $table->string('error', 300)->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->index(['created_at', 'event']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_messages');
    }
};
