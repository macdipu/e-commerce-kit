<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Payment attempts, raw gateway events (replay protection) and refunds.
 * See docs/research/payments.md §5.4 for the processing algorithm.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->string('gateway', 20);                           // bkash | sslcommerz | aamarpay | manual | mock
            $table->string('purpose', 20);                           // full | advance_delivery | partial
            $table->string('attempt_id', 32)->unique();              // OUR transaction id sent to the gateway (≤32 chars)
            $table->string('gateway_payment_id', 100)->nullable()->index(); // bKash paymentId, SSLCommerz sessionkey
            $table->string('gateway_trx_id', 100)->nullable();       // bank / wallet transaction id
            $table->unsignedBigInteger('amount');                    // poisha — what we asked for
            $table->string('currency', 3)->default('BDT');
            $table->string('status', 20)->default('initiated');      // initiated | pending | paid | failed | cancelled | expired | needs_review | refunded
            $table->boolean('risk_flag')->default(false);            // gateway says high risk → hold order
            $table->string('payer_account', 30)->nullable();         // wallet number (masked by gateway) / manual sender number
            $table->string('note', 255)->nullable();                 // why needs_review, etc.
            $table->json('raw')->nullable();                         // last verification response, secrets removed
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->unique(['gateway', 'gateway_trx_id']);
            $table->index(['status', 'created_at']);
        });

        Schema::create('payment_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->string('gateway', 20);
            $table->string('kind', 20);                              // return | ipn | reconcile | manual
            $table->string('payload_hash', 64);
            $table->json('payload')->nullable();                     // redacted
            $table->string('result', 40)->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['gateway', 'kind', 'payload_hash']);
        });

        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained()->cascadeOnDelete();
            $table->string('refund_ref', 40)->unique();              // our idempotency id
            $table->unsignedBigInteger('amount');
            $table->string('status', 20);                            // processing | refunded | failed | manual
            $table->string('gateway_refund_id', 100)->nullable();
            $table->string('reason', 255);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->json('raw')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('refunds');
        Schema::dropIfExists('payment_events');
        Schema::dropIfExists('payments');
    }
};
