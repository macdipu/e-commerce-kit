<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Store visitors per day, for the dashboard. One row per day; a visitor is
 * counted once a day (a first-party cookie, no personal data stored).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_visits', function (Blueprint $table) {
            $table->date('day')->primary();
            $table->unsignedInteger('visitors')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_visits');
    }
};
