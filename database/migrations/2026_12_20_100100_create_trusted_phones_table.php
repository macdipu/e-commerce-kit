<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Numbers staff marked as trusted on the Fraud check page. The checkout risk
 * check lets them through (a blocklisted number still wins).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trusted_phones', function (Blueprint $table) {
            $table->id();
            $table->string('phone', 11)->unique();
            $table->string('note', 255)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trusted_phones');
    }
};
