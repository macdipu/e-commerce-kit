<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Steadfast merchant accounts used for customer fraud checks (D-046). Each account has its own
 * daily check limit at Steadfast; when one is used up, the next account answers.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('steadfast_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('email', 190);
            $table->text('password');                                   // encrypted (APP_KEY)
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('daily_limit')->nullable();    // Steadfast's own number, from the last answer
            $table->unsignedSmallInteger('used_today')->nullable();
            $table->unsignedSmallInteger('remaining')->nullable();
            $table->timestamp('exhausted_until')->nullable();           // limit used up: skip until then
            $table->timestamp('last_checked_at')->nullable();
            $table->string('last_error', 255)->nullable();
            $table->timestamps();

            $table->unique('email');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('steadfast_accounts');
    }
};
