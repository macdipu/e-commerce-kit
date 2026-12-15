<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per store visitor per day, for the dashboard visitor cards: where they
 * came from (ads or organic), pages opened, clicks and seconds on the page.
 * "visitor" is a random id from a first-party cookie that lasts one day: no
 * name, phone, IP address or device details are stored. Rows older than 400
 * days are deleted by hellosquare:prune.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_visits', function (Blueprint $table) {
            $table->id();
            $table->date('day');
            $table->char('visitor', 32);
            $table->string('source', 8)->default('organic'); // organic | ads
            $table->unsignedInteger('pages')->default(0);
            $table->unsignedInteger('clicks')->default(0);
            $table->unsignedInteger('seconds')->default(0);
            $table->unique(['day', 'visitor']);
            $table->index(['day', 'source']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_visits');
    }
};
