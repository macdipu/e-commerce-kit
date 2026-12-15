<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * When each staff member last read each "Needs your attention" item (top bar bell, sidebar badges).
 * Something newer than seen_at makes the item unread again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attention_reads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('key', 32);
            $table->timestamp('seen_at');
            $table->unique(['user_id', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attention_reads');
    }
};
