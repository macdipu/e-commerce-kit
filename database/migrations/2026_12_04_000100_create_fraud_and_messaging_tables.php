<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Fraud detection (risk, courier history, blocklist), OTP and the SMS log. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('otp_codes', function (Blueprint $table) {
            $table->id();
            $table->string('phone', 11);
            $table->string('purpose', 20);                       // checkout | tracking | login
            $table->string('code_hash');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['phone', 'purpose', 'created_at']);
        });

        Schema::create('risk_assessments', function (Blueprint $table) {
            $table->id();
            $table->string('phone', 11)->index();
            $table->foreignId('checkout_session_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('score');
            $table->string('decision', 30);
            $table->json('reasons');                              // human-readable list
            $table->json('signals');                              // raw signal data for staff
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('courier_histories', function (Blueprint $table) {
            $table->id();
            $table->string('phone', 11);
            $table->string('provider', 30);
            $table->unsignedInteger('total')->nullable();
            $table->unsignedInteger('delivered')->nullable();
            $table->unsignedInteger('cancelled')->nullable();
            $table->unsignedSmallInteger('success_ratio_bp')->nullable(); // 0..10000
            $table->unsignedInteger('fraud_reports')->nullable();
            $table->json('raw')->nullable();
            $table->timestamp('fetched_at');

            $table->unique(['phone', 'provider']);
        });

        Schema::create('blocklist_entries', function (Blueprint $table) {
            $table->id();
            $table->string('type', 10);                           // phone | ip
            $table->string('value', 45);
            $table->string('reason', 255);
            $table->timestamp('expires_at')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->unique(['type', 'value']);
        });

        Schema::create('sms_messages', function (Blueprint $table) {
            $table->id();
            $table->string('phone', 11)->index();
            $table->string('event', 40);                          // otp | order_placed | order_shipped …
            $table->text('body');
            $table->string('provider', 30);
            $table->string('status', 16)->default('queued');      // queued | sent | failed | skipped
            $table->string('dedupe_key', 120)->nullable()->unique();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->json('provider_response')->nullable();
            $table->string('error', 255)->nullable();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->string('risk_decision', 30)->nullable()->after('risk_score');
        });
        Schema::table('customers', function (Blueprint $table) {
            $table->index('phone_verified_at');
        });
    }

    public function down(): void
    {
        Schema::table('customers', fn (Blueprint $t) => $t->dropIndex(['phone_verified_at']));
        Schema::table('orders', fn (Blueprint $t) => $t->dropColumn('risk_decision'));
        foreach (['sms_messages', 'blocklist_entries', 'courier_histories', 'risk_assessments', 'otp_codes'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
