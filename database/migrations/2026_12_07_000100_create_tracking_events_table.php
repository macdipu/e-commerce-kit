<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Outbox for server-side ad/analytics events (Meta CAPI, GA4 MP, TikTok Events API). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tracking_events', function (Blueprint $table) {
            $table->id();
            $table->string('platform', 20);                 // meta | ga4 | tiktok
            $table->string('event_name', 40);               // Purchase | Refund …
            $table->string('event_id', 80);                 // shared with the browser pixel for deduplication
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->json('payload');                        // exactly what is (or would be) sent
            $table->string('status', 16)->default('pending'); // pending | sent | failed | skipped
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->json('response')->nullable();
            $table->string('error', 255)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->unique(['platform', 'event_id']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tracking_events');
    }
};
