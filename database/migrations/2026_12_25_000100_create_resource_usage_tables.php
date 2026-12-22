<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Admin → Resource usage: how much work the shop gives its hosting, per ten minutes and part of the shop. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('resource_usage', function (Blueprint $table) {
            $table->id();
            $table->dateTime('slot');                          // start of the ten minutes
            $table->string('area', 20);                        // App\Domain\Resources\Area
            $table->unsignedInteger('requests')->default(0);
            $table->unsignedInteger('visitors')->default(0);   // new faces in this slot
            $table->unsignedBigInteger('total_ms')->default(0);
            $table->unsignedBigInteger('cpu_ms')->default(0);
            $table->unsignedBigInteger('db_ms')->default(0);
            $table->unsignedBigInteger('queries')->default(0);
            $table->unsignedInteger('max_ms')->default(0);
            $table->unsignedInteger('max_memory_kb')->default(0);
            $table->unsignedInteger('slow')->default(0);
            $table->unsignedInteger('errors')->default(0);
            $table->unique(['slot', 'area']);
        });

        // Who was already counted in a slot (a one-way daily code, no address or name). Kept for a day.
        Schema::create('resource_visitors', function (Blueprint $table) {
            $table->dateTime('slot');
            $table->char('visitor', 16);
            $table->primary(['slot', 'visitor']);
        });

        Schema::create('resource_samples', function (Blueprint $table) {
            $table->id();
            $table->dateTime('taken_at')->index();
            $table->decimal('load', 8, 2)->nullable();
            $table->unsignedSmallInteger('cores')->nullable();
            $table->unsignedInteger('memory_used_mb')->nullable();
            $table->unsignedInteger('memory_total_mb')->nullable();
            $table->unsignedInteger('disk_used_mb')->nullable();
            $table->unsignedInteger('disk_total_mb')->nullable();
            $table->unsignedInteger('queue_waiting')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('resource_samples');
        Schema::dropIfExists('resource_visitors');
        Schema::dropIfExists('resource_usage');
    }
};
